<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class LabSeeder extends Seeder
{
    public function run()
    {
        $labs = [
            [
                'judul'         => 'Lab 1 - Konfigurasi Dasar Router, DHCP Server, NAT & Limit Bandwidth',
                'deskripsi'     => 'Ubah System Identity router, pasang IP Address pada ether1 (WAN) dan ether2 (LAN: 192.168.10.1/24), buat IP Pool & DHCP Server aktif pada ether2, tambahkan Default Route (0.0.0.0/0), aktifkan Firewall NAT Masquerade (out-interface=ether1), dan batasi bandwidth LAN menggunakan Simple Queue (10M/10M).',
                'topologi_json' => json_encode([
                    'nodes' => [
                        ['id' => 'isp', 'label' => 'Cloud / NAT ISP', 'ip' => '192.168.100.1/24'],
                        ['id' => 'r1', 'label' => 'Router MikroTik', 'ether1' => '192.168.100.2/24', 'ether2' => '192.168.10.1/24'],
                        ['id' => 'pc1', 'label' => 'PC Client 1', 'ip' => 'DHCP Client (ether2)'],
                    ],
                    'links' => [
                        ['from' => 'isp', 'to' => 'r1', 'interface' => 'ether1'],
                        ['from' => 'r1', 'to' => 'pc1', 'interface' => 'ether2'],
                    ],
                ], JSON_UNESCAPED_SLASHES),
                'status_aktif'  => 1,
            ],
            [
                'judul'         => 'Lab 2: DHCP Server & Manajemen Bandwidth (Simple Queue)',
                'deskripsi'     => 'Buat IP Pool (192.168.20.10-192.168.20.50) dan aktifkan DHCP Server pada interface ether2-LAN (192.168.20.1/24). Tambahkan aturan Simple Queue untuk membatasi bandwidth jaringan LAN sebesar 10M/10M.',
                'topologi_json' => json_encode([
                    'nodes' => [
                        ['id' => 'isp', 'label' => 'ISP Gateway', 'ip' => '10.10.10.1/30'],
                        ['id' => 'r1', 'label' => 'MikroTik Router Lab', 'ether1' => '10.10.10.2/30', 'ether2' => '192.168.20.1/24'],
                        ['id' => 'sw', 'label' => 'Switch Lab TJKT', 'clients' => 'DHCP 192.168.20.10-50'],
                    ],
                    'links' => [
                        ['from' => 'isp', 'to' => 'r1', 'interface' => 'ether1-WAN'],
                        ['from' => 'r1', 'to' => 'sw', 'interface' => 'ether2-LAN'],
                    ],
                ], JSON_UNESCAPED_SLASHES),
                'status_aktif'  => 1,
            ],
        ];

        $builder = $this->db->table('labs');

        foreach ($labs as $lab) {
            $exists = $builder->where('judul', $lab['judul'])->countAllResults();
            if ($exists === 0) {
                $builder->insert($lab);
            }
        }
    }
}
