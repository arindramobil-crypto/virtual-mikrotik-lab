<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $users = [
            [
                'nama'       => 'Guru AIJ SMKN 1 Kemlagi',
                'nis_nip'    => '198501012010011001',
                'username'   => 'guru',
                'password'   => password_hash('password123', PASSWORD_DEFAULT),
                'role'       => 'admin',
                'kelas'      => null,
                'created_at' => $now,
            ],
            [
                'nama'       => 'Siswa Demo 1',
                'nis_nip'    => '2401001',
                'username'   => 'siswa1',
                'password'   => password_hash('password123', PASSWORD_DEFAULT),
                'role'       => 'siswa',
                'kelas'      => 'XI TJKT 1',
                'created_at' => $now,
            ],
        ];

        $builder = $this->db->table('users');

        foreach ($users as $user) {
            $exists = $builder->where('username', $user['username'])->countAllResults();
            if ($exists === 0) {
                $builder->insert($user);
            }
        }
    }
}
