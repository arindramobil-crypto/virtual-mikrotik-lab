<?php

namespace App\Libraries;

class AutoGrader
{
    /**
     * Evaluasi otomatis konfigurasi router siswa berdasarkan rubrik wajib AIJ (Total 100 poin):
     * 1. Identity diubah                        (+10)
     * 2. IP ether2 valid                        (+20)
     * 3. IP Pool & DHCP Server aktif            (+25)
     * 4. Default Route (0.0.0.0/0) aktif        (+15)
     * 5. NAT Masquerade out-interface=ether1    (+20)
     * 6. Simple Queue aktif                     (+10)
     *
     * @param array<string, mixed> $config Row dari tabel router_configs
     * @param string               $username Username siswa (untuk cek identity default)
     *
     * @return array{skor: int, max_skor: int, items: list<array<string, mixed>>, summary: string}
     */
    public static function evaluate(?array $config, string $username = '', ?array $rubrikKeys = null): array
    {
        if (! $config) {
            return [
                'skor'     => 0,
                'max_skor' => 100,
                'items'    => [],
                'summary'  => 'Belum ada konfigurasi router yang tersimpan.',
            ];
        }

        $identity    = trim((string) ($config['identity'] ?? ''));
        $interfaces  = self::decode($config['interfaces_json'] ?? '[]', []);
        $ipAddresses = self::decode($config['ip_addresses_json'] ?? '[]', []);
        $routes      = self::decode($config['routes_json'] ?? '[]', []);
        $dhcpPools   = self::decode($config['dhcp_pools_json'] ?? '[]', []);
        $rawDhcp     = self::decode($config['dhcp_servers_json'] ?? '{}', []);
        $dhcpServers = is_array($rawDhcp) && array_is_list($rawDhcp) ? $rawDhcp : ($rawDhcp['servers'] ?? []);
        $rawFw       = self::decode($config['firewall_nat_json'] ?? '{}', []);
        $firewallNat = is_array($rawFw) && array_is_list($rawFw) ? $rawFw : ($rawFw['nat'] ?? []);
        $queues      = self::decode($config['queues_json'] ?? '[]', []);

        // 1. Identity diubah (+10)
        $defaultIdentities = array_filter([
            'mikrotik',
            $username !== '' ? strtolower('MikroTik-' . $username) : '',
        ]);
        $identityOk = $identity !== '' && ! in_array(strtolower($identity), $defaultIdentities, true);

        // Helper nama interface ether1 & ether2 (mendukung rename seperti ether1-WAN / ether2-LAN)
        $ether1Names = self::matchingInterfaceNames($interfaces, 'ether1');
        $ether2Names = self::matchingInterfaceNames($interfaces, 'ether2');

        // 2. IP ether2 valid (+20)
        $ipEther2Ok = false;
        $ipEther2Detail = 'Belum ada IP valid pada ether2';
        foreach ($ipAddresses as $ip) {
            if (! is_array($ip) || ! empty($ip['disabled'])) {
                continue;
            }
            $iface = (string) ($ip['interface'] ?? '');
            $cidr  = (string) ($ip['address'] ?? '');
            if (in_array($iface, $ether2Names, true) && RouterConfigValidator::calculateNetwork($cidr) !== null) {
                $ipEther2Ok     = true;
                $ipEther2Detail = "{$cidr} pada {$iface}";
                break;
            }
        }

        // 3. IP Pool & DHCP Server aktif (+25)
        $validPoolNames = [];
        foreach ($dhcpPools as $pool) {
            if (! is_array($pool) || ! empty($pool['disabled'])) {
                continue;
            }
            $pName  = trim((string) ($pool['name'] ?? ''));
            $ranges = trim((string) ($pool['ranges'] ?? ($pool['addresses'] ?? '')));
            if ($pName !== '' && RouterConfigValidator::isValidIpRange($ranges)) {
                $validPoolNames[] = $pName;
            }
        }

        $dhcpOk     = false;
        $dhcpDetail = 'IP Pool atau DHCP Server aktif belum lengkap';
        foreach ($dhcpServers as $srv) {
            if (! is_array($srv) || ! empty($srv['disabled'])) {
                continue;
            }
            $sPool  = trim((string) ($srv['address_pool'] ?? ''));
            $sIface = trim((string) ($srv['interface'] ?? ''));
            if (in_array($sPool, $validPoolNames, true) && $sIface !== '') {
                $dhcpOk     = true;
                $dhcpDetail = "Server '{$srv['name']}' pada {$sIface} (Pool: {$sPool})";
                break;
            }
        }

        // 4. Default Route aktif (+15)
        $routeOk     = false;
        $routeDetail = 'Default Route 0.0.0.0/0 belum aktif';
        foreach ($routes as $r) {
            if (! is_array($r) || ! empty($r['disabled'])) {
                continue;
            }
            $dst = trim((string) ($r['dst_address'] ?? ''));
            $gw  = trim((string) ($r['gateway'] ?? ''));
            if ($dst === '0.0.0.0/0' && filter_var($gw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $routeOk     = true;
                $routeDetail = "dst=0.0.0.0/0 gateway={$gw}";
                break;
            }
        }

        // 5. NAT Masquerade ether1 aktif (+20)
        $natOk     = false;
        $natDetail = 'Rule NAT srcnat out-interface=ether1 action=masquerade belum aktif';
        foreach ($firewallNat as $nat) {
            if (! is_array($nat) || ! empty($nat['disabled'])) {
                continue;
            }
            $chain  = strtolower(trim((string) ($nat['chain'] ?? '')));
            $action = strtolower(trim((string) ($nat['action'] ?? '')));
            $outIf  = trim((string) ($nat['out_interface'] ?? ''));
            if ($chain === 'srcnat' && $action === 'masquerade' && in_array($outIf, $ether1Names, true)) {
                $natOk     = true;
                $natDetail = "chain=srcnat out-interface={$outIf} action=masquerade";
                break;
            }
        }

        // 6. Simple Queue aktif (+10)
        $queueOk     = false;
        $queueDetail = 'Belum ada Simple Queue aktif';
        foreach ($queues as $q) {
            if (! is_array($q) || ! empty($q['disabled'])) {
                continue;
            }
            $qName   = trim((string) ($q['name'] ?? ''));
            $qTarget = trim((string) ($q['target'] ?? ''));
            $qLimit  = trim((string) ($q['max_limit'] ?? ''));
            if ($qName !== '' && $qTarget !== '' && RouterConfigValidator::isValidMaxLimit($qLimit)) {
                $queueOk     = true;
                $queueDetail = "{$qName} ({$qTarget} -> {$qLimit})";
                break;
            }
        }

        $allItems = [
            'identity' => [
                'key'    => 'identity',
                'label'  => 'System Identity diubah',
                'bobot'  => 10,
                'passed' => $identityOk,
                'skor'   => $identityOk ? 10 : 0,
                'detail' => $identityOk ? "Identity: {$identity}" : 'Masih menggunakan identity default',
            ],
            'ip_ether2' => [
                'key'    => 'ip_ether2',
                'label'  => 'IP Address ether2 valid (CIDR)',
                'bobot'  => 20,
                'passed' => $ipEther2Ok,
                'skor'   => $ipEther2Ok ? 20 : 0,
                'detail' => $ipEther2Detail,
            ],
            'dhcp_active' => [
                'key'    => 'dhcp_active',
                'label'  => 'IP Pool & DHCP Server aktif',
                'bobot'  => 25,
                'passed' => $dhcpOk,
                'skor'   => $dhcpOk ? 25 : 0,
                'detail' => $dhcpDetail,
            ],
            'default_route' => [
                'key'    => 'default_route',
                'label'  => 'Default Route (0.0.0.0/0) aktif',
                'bobot'  => 15,
                'passed' => $routeOk,
                'skor'   => $routeOk ? 15 : 0,
                'detail' => $routeDetail,
            ],
            'nat_masquerade' => [
                'key'    => 'nat_masquerade',
                'label'  => 'Firewall NAT Masquerade (ether1)',
                'bobot'  => 20,
                'passed' => $natOk,
                'skor'   => $natOk ? 20 : 0,
                'detail' => $natDetail,
            ],
            'simple_queue' => [
                'key'    => 'simple_queue',
                'label'  => 'Simple Queue Limit Bandwidth aktif',
                'bobot'  => 10,
                'passed' => $queueOk,
                'skor'   => $queueOk ? 10 : 0,
                'detail' => $queueDetail,
            ],
            'ping_google' => [
                'key'    => 'ping_google',
                'label'  => 'Konektivitas Internet (Ping 8.8.8.8)',
                'bobot'  => 15,
                'passed' => $routeOk && $natOk && $ipEther2Ok,
                'skor'   => ($routeOk && $natOk && $ipEther2Ok) ? 15 : 0,
                'detail' => ($routeOk && $natOk && $ipEther2Ok) ? 'IP LAN + Default Route + NAT Masquerade siap untuk Ping 8.8.8.8' : 'Perlu IP ether2 + Default Route + NAT Masquerade aktif',
            ],
        ];

        $selectedKeys = (! empty($rubrikKeys) && is_array($rubrikKeys))
            ? array_values(array_intersect($rubrikKeys, array_keys($allItems)))
            : ['identity', 'ip_ether2', 'dhcp_active', 'default_route', 'nat_masquerade', 'simple_queue'];

        if (empty($selectedKeys)) {
            $selectedKeys = ['identity', 'ip_ether2', 'dhcp_active', 'default_route', 'nat_masquerade', 'simple_queue'];
        }

        $items     = array_values(array_map(static fn ($k) => $allItems[$k], $selectedKeys));
        $maxBobot  = max(1, array_sum(array_column($items, 'bobot')));
        $rawSkor   = array_sum(array_column($items, 'skor'));
        $totalSkor = (int) round(($rawSkor / $maxBobot) * 100);
        $passedCnt = count(array_filter($items, static fn ($x) => $x['passed']));
        $totalCnt  = count($items);
        $missing   = array_map(static fn ($x) => $x['label'], array_filter($items, static fn ($x) => ! $x['passed']));

        $summary = "[Auto-Check: {$totalSkor}/100 ({$passedCnt}/{$totalCnt} kriteria terpenuhi)]";
        if (! empty($missing)) {
            $summary .= ' Belum terpenuhi: ' . implode(', ', $missing) . '.';
        } else {
            $summary .= ' Semua konfigurasi wajib sudah lengkap & valid.';
        }

        return [
            'skor'     => $totalSkor,
            'max_skor' => 100,
            'items'    => $items,
            'summary'  => $summary,
        ];
    }

    private static function decode(mixed $raw, mixed $fallback): mixed
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $fallback;
    }

    /**
     * @return list<string>
     */
    private static function matchingInterfaceNames(array $interfaces, string $prefix): array
    {
        $names = [$prefix];
        foreach ($interfaces as $i) {
            if (! is_array($i)) {
                continue;
            }
            $n = trim((string) ($i['name'] ?? ''));
            if ($n !== '' && str_starts_with(strtolower($n), strtolower($prefix))) {
                $names[] = $n;
            }
        }

        return array_values(array_unique($names));
    }
}
