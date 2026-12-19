<?php

namespace App\Libraries;

class RouterConfigValidator
{
    /**
     * Default MikroTik router configuration for a fresh lab.
     */
    public static function defaultConfig(string $username = 'MikroTik', ?array $lab = null): array
    {
        return [
            'identity'          => 'MikroTik-' . $username,
            'interfaces_json'   => [
                ['id' => 1, 'name' => 'ether1', 'type' => 'ether', 'mtu' => 1500, 'wan_mode' => 'static', 'comment' => 'WAN / ISP', 'running' => true, 'disabled' => false],
                ['id' => 2, 'name' => 'ether2', 'type' => 'ether', 'mtu' => 1500, 'comment' => 'LAN Client', 'running' => true, 'disabled' => false],
                ['id' => 3, 'name' => 'ether3', 'type' => 'ether', 'mtu' => 1500, 'comment' => 'LAN 2', 'running' => false, 'disabled' => false],
                ['id' => 4, 'name' => 'wlan1', 'type' => 'wlan', 'mtu' => 1500, 'comment' => 'Wireless AP', 'running' => false, 'disabled' => true],
            ],
            'ip_addresses_json' => [],
            'routes_json'       => [],
            'dhcp_pools_json'   => [],
            'dhcp_servers_json' => [
                'servers'  => [],
                'networks' => [],
                'leases'   => [],
            ],
            'firewall_nat_json' => [
                'nat'    => [],
                'filter' => [],
            ],
            'queues_json'       => [],
            'topologi_json'     => self::buildTopologyFromLab($lab),
        ];
    }

    public static function buildTopologyFromLab(?array $lab = null): array
    {
        $mode = (string) ($lab['mode_topologi'] ?? 'terhubung');
        $raw  = null;

        if (! empty($lab['topologi_template_json'])) {
            $decoded = json_decode((string) $lab['topologi_template_json'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && ! empty($decoded['nodes'])) {
                $raw = $decoded;
            }
        }

        if ($raw === null) {
            $raw = [
                'nodes' => [
                    ['id' => 'isp-1', 'type' => 'isp', 'label' => 'Cloud / NAT ISP', 'x' => 24, 'y' => 115],
                    ['id' => 'router-1', 'type' => 'router', 'label' => 'Router MikroTik', 'x' => 260, 'y' => 105],
                    ['id' => 'pc-1', 'type' => 'pc', 'label' => 'PC Client 1', 'x' => 520, 'y' => 30],
                    ['id' => 'pc-2', 'type' => 'pc', 'label' => 'PC Client 2', 'x' => 520, 'y' => 195],
                ],
                'links' => [
                    ['id' => 'link-1', 'from' => 'isp-1', 'fromPort' => 'wan', 'to' => 'router-1', 'toPort' => 'ether1', 'connected' => true],
                    ['id' => 'link-2', 'from' => 'router-1', 'fromPort' => 'ether2', 'to' => 'pc-1', 'toPort' => 'eth0', 'connected' => true],
                    ['id' => 'link-3', 'from' => 'router-1', 'fromPort' => 'ether3', 'to' => 'pc-2', 'toPort' => 'eth0', 'connected' => true],
                ],
            ];
        }

        $nodes  = [];
        $pcs    = [];
        $pcIdx  = 0;
        foreach ($raw['nodes'] as $i => $n) {
            $id   = (string) ($n['id'] ?? ('node-' . ($i + 1)));
            $type = (string) ($n['type'] ?? 'pc');
            $node = [
                'id'    => $id,
                'type'  => $type,
                'label' => (string) ($n['label'] ?? ('Node ' . ($i + 1))),
                'x'     => (int) ($n['x'] ?? (40 + ($i * 150) % 520)),
                'y'     => (int) ($n['y'] ?? (40 + ($i * 75) % 220)),
            ];
            $nodes[] = $node;

            if ($type === 'pc') {
                $pcIdx++;
                $pcs[$id] = [
                    'name'    => $node['label'],
                    'mode'    => $pcIdx === 1 ? 'dhcp' : 'static',
                    'ip'      => '',
                    'mask'    => $pcIdx === 1 ? '' : '255.255.255.0',
                    'gateway' => '',
                    'dns'     => $pcIdx === 1 ? '' : '8.8.8.8',
                    'mac'     => sprintf('08:00:27:AA:10:%02X', $pcIdx),
                ];
            }
        }

        $links = [];
        foreach (($raw['links'] ?? []) as $i => $l) {
            $links[] = [
                'id'        => (string) ($l['id'] ?? ('link-' . ($i + 1))),
                'from'      => (string) ($l['from'] ?? ''),
                'fromPort'  => (string) ($l['fromPort'] ?? 'eth0'),
                'to'        => (string) ($l['to'] ?? ''),
                'toPort'    => (string) ($l['toPort'] ?? 'eth0'),
                'connected' => $mode === 'rakit_sendiri' ? false : (isset($l['connected']) ? (bool) $l['connected'] : true),
            ];
        }

        return [
            'mode'  => $mode,
            'nodes' => $nodes,
            'links' => $links,
            'pcs'   => $pcs,
        ];
    }

    /**
     * Validate and normalize full router config payload.
     *
     * @return array{valid: bool, errors: list<string>, normalized: array<string, mixed>}
     */
    public function validateAndNormalize(array $payload): array
    {
        $errors = [];

        // 1. Identity
        $identity = trim((string) ($payload['identity'] ?? 'MikroTik'));
        if ($identity === '') {
            $identity = 'MikroTik';
        }
        if (mb_strlen($identity) > 100) {
            $errors[] = 'System Identity maksimal 100 karakter.';
        }

        // 2. Interfaces
        $rawInterfaces = $this->decodeField($payload['interfaces_json'] ?? [], $errors, 'interfaces_json');
        $interfaces    = [];
        $ifaceNames    = [];

        if (! is_array($rawInterfaces)) {
            $errors[] = 'interfaces_json harus berupa array.';
        } else {
            foreach ($rawInterfaces as $idx => $item) {
                if (! is_array($item)) {
                    $errors[] = "Interface index #{$idx} tidak valid.";
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    $errors[] = "Nama interface pada baris #{$idx} tidak boleh kosong.";
                    continue;
                }
                $type = (string) ($item['type'] ?? 'ether');
                if (! in_array($type, ['ether', 'bridge', 'wlan', 'vlan'], true)) {
                    $errors[] = "Tipe interface '{$type}' pada '{$name}' tidak valid.";
                }
                $wanMode = (string) ($item['wan_mode'] ?? 'static');
                if (! in_array($wanMode, ['static', 'dhcp-client'], true)) {
                    $wanMode = 'static';
                }

                $ifaceNames[] = $name;
                $interfaces[] = [
                    'id'       => (int) ($item['id'] ?? ($idx + 1)),
                    'name'     => $name,
                    'type'     => $type,
                    'mtu'      => max(68, min(9000, (int) ($item['mtu'] ?? 1500))),
                    'wan_mode' => $wanMode,
                    'comment'  => trim((string) ($item['comment'] ?? '')),
                    'running'  => isset($item['running']) ? (bool) $item['running'] : true,
                    'disabled' => (bool) ($item['disabled'] ?? false),
                ];
            }
        }

        // 3. IP Addresses (CIDR validation + auto network calculation)
        $rawIps      = $this->decodeField($payload['ip_addresses_json'] ?? [], $errors, 'ip_addresses_json');
        $ipAddresses = [];

        if (! is_array($rawIps)) {
            $errors[] = 'ip_addresses_json harus berupa array.';
        } else {
            foreach ($rawIps as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $cidr  = trim((string) ($item['address'] ?? ''));
                $iface = trim((string) ($item['interface'] ?? ''));

                $network = self::calculateNetwork($cidr);
                if ($network === null) {
                    $errors[] = "IP Address '{$cidr}' tidak valid. Gunakan format CIDR seperti 192.168.10.1/24.";
                    continue;
                }
                if ($iface === '' || (! empty($ifaceNames) && ! in_array($iface, $ifaceNames, true))) {
                    $errors[] = "Interface '{$iface}' pada IP Address '{$cidr}' tidak ditemukan di daftar Interfaces.";
                    continue;
                }

                $ipAddresses[] = [
                    'id'        => (int) ($item['id'] ?? ($idx + 1)),
                    'address'   => $cidr,
                    'network'   => $network,
                    'interface' => $iface,
                    'comment'   => trim((string) ($item['comment'] ?? '')),
                    'disabled'  => (bool) ($item['disabled'] ?? false),
                ];
            }
        }

        // 4. IP Pools (range validation start-end)
        $rawPools  = $this->decodeField($payload['dhcp_pools_json'] ?? [], $errors, 'dhcp_pools_json');
        $dhcpPools = [];
        $poolNames = [];

        if (! is_array($rawPools)) {
            $errors[] = 'dhcp_pools_json harus berupa array.';
        } else {
            foreach ($rawPools as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $name   = trim((string) ($item['name'] ?? ''));
                $ranges = trim((string) ($item['ranges'] ?? ($item['addresses'] ?? '')));

                if ($name === '') {
                    $errors[] = "Nama IP Pool pada baris #{$idx} tidak boleh kosong.";
                    continue;
                }
                if (! self::isValidIpRange($ranges)) {
                    $errors[] = "Range IP Pool '{$ranges}' pada '{$name}' tidak valid. Contoh: 192.168.10.10-192.168.10.50.";
                    continue;
                }

                $poolNames[] = $name;
                $dhcpPools[] = [
                    'id'        => (int) ($item['id'] ?? ($idx + 1)),
                    'name'      => $name,
                    'ranges'    => $ranges,
                    'next_pool' => trim((string) ($item['next_pool'] ?? 'none')) ?: 'none',
                    'disabled'  => (bool) ($item['disabled'] ?? false),
                ];
            }
        }

        // 5. DHCP Servers (must reference existing Interface and Pool)
        $rawDhcp     = $this->decodeField($payload['dhcp_servers_json'] ?? ['servers' => [], 'networks' => [], 'leases' => []], $errors, 'dhcp_servers_json');
        $rawServers  = is_array($rawDhcp) && array_is_list($rawDhcp) ? $rawDhcp : ($rawDhcp['servers'] ?? []);
        $rawNetworks = is_array($rawDhcp) && ! array_is_list($rawDhcp) ? ($rawDhcp['networks'] ?? []) : [];
        $rawLeases   = is_array($rawDhcp) && ! array_is_list($rawDhcp) ? ($rawDhcp['leases'] ?? []) : [];

        $dhcpServers = [];
        foreach ($rawServers as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $name  = trim((string) ($item['name'] ?? ''));
            $iface = trim((string) ($item['interface'] ?? ''));
            $pool  = trim((string) ($item['address_pool'] ?? ''));

            if ($name === '') {
                $errors[] = "Nama DHCP Server pada baris #{$idx} tidak boleh kosong.";
                continue;
            }
            if ($iface === '' || (! empty($ifaceNames) && ! in_array($iface, $ifaceNames, true))) {
                $errors[] = "DHCP Server '{$name}' merujuk interface '{$iface}' yang belum dibuat.";
                continue;
            }
            if ($pool !== 'static-only' && ($pool === '' || ! in_array($pool, $poolNames, true))) {
                $errors[] = "DHCP Server '{$name}' harus terhubung ke Address Pool yang sudah dibuat (atau static-only). Pool '{$pool}' tidak ditemukan.";
                continue;
            }

            $dhcpServers[] = [
                'id'           => (int) ($item['id'] ?? ($idx + 1)),
                'name'         => $name,
                'interface'    => $iface,
                'lease_time'   => trim((string) ($item['lease_time'] ?? '10m')) ?: '10m',
                'address_pool' => $pool,
                'disabled'     => (bool) ($item['disabled'] ?? false),
            ];
        }

        $dhcpNetworks = [];
        foreach ($rawNetworks as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $addr = trim((string) ($item['address'] ?? ''));
            $gw   = trim((string) ($item['gateway'] ?? ''));
            if ($addr !== '' && self::calculateNetwork($addr) === null) {
                $errors[] = "DHCP Network address '{$addr}' harus dalam format CIDR valid.";
                continue;
            }
            if ($gw !== '' && ! filter_var($gw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $errors[] = "DHCP Network gateway '{$gw}' bukan IPv4 valid.";
                continue;
            }
            $dhcpNetworks[] = [
                'id'         => (int) ($item['id'] ?? ($idx + 1)),
                'address'    => $addr,
                'gateway'    => $gw,
                'dns_server' => trim((string) ($item['dns_server'] ?? '8.8.8.8')),
                'comment'    => trim((string) ($item['comment'] ?? '')),
                'disabled'   => (bool) ($item['disabled'] ?? false),
            ];
        }

        // 6. Routes
        $rawRoutes = $this->decodeField($payload['routes_json'] ?? [], $errors, 'routes_json');
        $routes    = [];
        if (is_array($rawRoutes)) {
            foreach ($rawRoutes as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $dst = trim((string) ($item['dst_address'] ?? '0.0.0.0/0'));
                $gw  = trim((string) ($item['gateway'] ?? ''));
                if (self::calculateNetwork($dst) === null) {
                    $errors[] = "Dst. Address route '{$dst}' tidak valid (gunakan CIDR seperti 0.0.0.0/0).";
                    continue;
                }
                if ($gw === '' || (! filter_var($gw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! in_array($gw, $ifaceNames, true))) {
                    $errors[] = "Gateway route '{$gw}' harus berupa IPv4 valid atau nama interface.";
                    continue;
                }
                $routes[] = [
                    'id'            => (int) ($item['id'] ?? ($idx + 1)),
                    'dst_address'   => $dst,
                    'gateway'       => $gw,
                    'distance'      => max(1, min(255, (int) ($item['distance'] ?? 1))),
                    'routing_table' => trim((string) ($item['routing_table'] ?? 'main')) ?: 'main',
                    'comment'       => trim((string) ($item['comment'] ?? '')),
                    'disabled'      => (bool) ($item['disabled'] ?? false),
                ];
            }
        }

        // 7. Firewall (NAT & Filter Rules)
        $rawFw     = $this->decodeField($payload['firewall_nat_json'] ?? ['nat' => [], 'filter' => []], $errors, 'firewall_nat_json');
        $rawNat    = is_array($rawFw) && array_is_list($rawFw) ? $rawFw : ($rawFw['nat'] ?? []);
        $rawFilter = is_array($rawFw) && ! array_is_list($rawFw) ? ($rawFw['filter'] ?? []) : [];

        $firewallNat = [];
        foreach ($rawNat as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $chain  = trim((string) ($item['chain'] ?? 'srcnat'));
            $action = trim((string) ($item['action'] ?? 'masquerade'));
            $outIf  = trim((string) ($item['out_interface'] ?? ''));

            if (! in_array($chain, ['srcnat', 'dstnat'], true)) {
                $errors[] = "Firewall NAT chain '{$chain}' tidak valid (harus srcnat atau dstnat).";
                continue;
            }
            if (! in_array($action, ['masquerade', 'src-nat', 'dst-nat', 'redirect'], true)) {
                $errors[] = "Firewall NAT action '{$action}' tidak valid.";
                continue;
            }
            if ($outIf !== '' && ! empty($ifaceNames) && ! in_array($outIf, $ifaceNames, true)) {
                $errors[] = "Firewall NAT out-interface '{$outIf}' tidak ditemukan di daftar Interfaces.";
                continue;
            }

            $firewallNat[] = [
                'id'            => (int) ($item['id'] ?? ($idx + 1)),
                'chain'         => $chain,
                'src_address'   => trim((string) ($item['src_address'] ?? '')),
                'out_interface' => $outIf,
                'action'        => $action,
                'to_addresses'  => trim((string) ($item['to_addresses'] ?? '')),
                'comment'       => trim((string) ($item['comment'] ?? '')),
                'disabled'      => (bool) ($item['disabled'] ?? false),
            ];
        }

        $firewallFilter = [];
        foreach ($rawFilter as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $chain  = trim((string) ($item['chain'] ?? 'forward'));
            $action = trim((string) ($item['action'] ?? 'accept'));
            if (! in_array($chain, ['input', 'forward', 'output'], true)) {
                $errors[] = "Firewall Filter chain '{$chain}' tidak valid.";
                continue;
            }
            if (! in_array($action, ['accept', 'drop', 'reject', 'log'], true)) {
                $errors[] = "Firewall Filter action '{$action}' tidak valid.";
                continue;
            }
            $firewallFilter[] = [
                'id'          => (int) ($item['id'] ?? ($idx + 1)),
                'chain'       => $chain,
                'src_address' => trim((string) ($item['src_address'] ?? '')),
                'dst_address' => trim((string) ($item['dst_address'] ?? '')),
                'protocol'    => trim((string) ($item['protocol'] ?? '')),
                'dst_port'    => trim((string) ($item['dst_port'] ?? '')),
                'action'      => $action,
                'comment'     => trim((string) ($item['comment'] ?? '')),
                'disabled'    => (bool) ($item['disabled'] ?? false),
            ];
        }

        // 8. Simple Queues (name, target, max-limit upload/download)
        $rawQueues = $this->decodeField($payload['queues_json'] ?? [], $errors, 'queues_json');
        $queues    = [];
        if (! is_array($rawQueues)) {
            $errors[] = 'queues_json harus berupa array.';
        } else {
            foreach ($rawQueues as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $name     = trim((string) ($item['name'] ?? ''));
                $target   = trim((string) ($item['target'] ?? ''));
                $maxLimit = trim((string) ($item['max_limit'] ?? ''));

                if ($name === '') {
                    $errors[] = "Nama Simple Queue pada baris #{$idx} tidak boleh kosong.";
                    continue;
                }
                if ($target === '') {
                    $errors[] = "Target Simple Queue '{$name}' tidak boleh kosong.";
                    continue;
                }
                if (! self::isValidQueueTarget($target, $ifaceNames)) {
                    $errors[] = "Target Simple Queue '{$target}' pada '{$name}' harus berupa IP, CIDR, atau nama interface yang valid.";
                    continue;
                }
                if (! self::isValidMaxLimit($maxLimit)) {
                    $errors[] = "Max-Limit '{$maxLimit}' pada Queue '{$name}' tidak valid. Contoh: 10M/10M atau 512k/2M.";
                    continue;
                }

                $queues[] = [
                    'id'        => (int) ($item['id'] ?? ($idx + 1)),
                    'name'      => $name,
                    'target'    => $target,
                    'max_limit' => $maxLimit,
                    'priority'  => trim((string) ($item['priority'] ?? '8/8')) ?: '8/8',
                    'comment'   => trim((string) ($item['comment'] ?? '')),
                    'disabled'  => (bool) ($item['disabled'] ?? false),
                ];
            }
        }

        // 9. Topology
        $topology = $this->decodeField($payload['topologi_json'] ?? null, $errors, 'topologi_json');

        return [
            'valid'      => empty($errors),
            'errors'     => $errors,
            'normalized' => [
                'identity'          => $identity,
                'interfaces_json'   => $interfaces,
                'ip_addresses_json' => $ipAddresses,
                'routes_json'       => $routes,
                'dhcp_pools_json'   => $dhcpPools,
                'dhcp_servers_json' => [
                    'servers'  => $dhcpServers,
                    'networks' => $dhcpNetworks,
                    'leases'   => is_array($rawLeases) ? $rawLeases : [],
                ],
                'firewall_nat_json' => [
                    'nat'    => $firewallNat,
                    'filter' => $firewallFilter,
                ],
                'queues_json'       => $queues,
                'topologi_json'     => is_array($topology) ? $topology : null,
            ],
        ];
    }

    public static function calculateNetwork(string $cidr): ?string
    {
        if (! str_contains($cidr, '/')) {
            return null;
        }
        [$ip, $prefixStr] = explode('/', $cidr, 2);
        if (! ctype_digit($prefixStr)) {
            return null;
        }
        $prefix = (int) $prefixStr;
        if ($prefix < 0 || $prefix > 32) {
            return null;
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }

        $ipLong = ip2long($ip);
        if ($ipLong === false) {
            return null;
        }
        $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix));

        return long2ip($ipLong & $mask);
    }

    public static function isValidIpRange(string $range): bool
    {
        if (! str_contains($range, '-')) {
            return false;
        }
        [$start, $end] = array_map('trim', explode('-', $range, 2));
        if (! filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || ! filter_var($end, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $startLong = sprintf('%u', ip2long($start));
        $endLong   = sprintf('%u', ip2long($end));

        return (float) $startLong <= (float) $endLong;
    }

    public static function isValidMaxLimit(string $limit): bool
    {
        return (bool) preg_match('/^\d+[kKmMgG]?\/\d+[kKmMgG]?$/', $limit);
    }

    public static function isValidQueueTarget(string $target, array $ifaceNames): bool
    {
        if (filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }
        if (self::calculateNetwork($target) !== null) {
            return true;
        }

        return in_array($target, $ifaceNames, true);
    }

    private function decodeField(mixed $value, array &$errors, string $fieldName): mixed
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors[] = "Format JSON tidak valid pada {$fieldName}.";

                return [];
            }

            return $decoded;
        }

        return $value;
    }
}
