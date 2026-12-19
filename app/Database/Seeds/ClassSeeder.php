<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class ClassSeeder extends Seeder
{
    public function run()
    {
        $now     = date('Y-m-d H:i:s');
        $classes = [
            ['nama_kelas' => 'XI TJKT 1', 'jurusan' => 'TJKT', 'tahun_ajaran' => '2026/2027', 'created_at' => $now],
            ['nama_kelas' => 'XI TJKT 2', 'jurusan' => 'TJKT', 'tahun_ajaran' => '2026/2027', 'created_at' => $now],
            ['nama_kelas' => 'XII TJKT 1', 'jurusan' => 'TJKT', 'tahun_ajaran' => '2026/2027', 'created_at' => $now],
        ];

        $classBuilder = $this->db->table('classes');
        foreach ($classes as $cls) {
            if ($classBuilder->where('nama_kelas', $cls['nama_kelas'])->countAllResults() === 0) {
                $classBuilder->insert($cls);
            }
        }

        // Hubungkan siswa existing ke class_id & backfill kolom nis dari nis_nip
        $allClasses = $this->db->table('classes')->get()->getResultArray();
        $classMap   = [];
        foreach ($allClasses as $c) {
            $classMap[strtoupper(trim($c['nama_kelas']))] = (int) $c['id'];
        }

        $siswaList = $this->db->table('users')->where('role', 'siswa')->get()->getResultArray();
        foreach ($siswaList as $s) {
            $update = [];
            if (empty($s['nis']) && ! empty($s['nis_nip'])) {
                $update['nis'] = $s['nis_nip'];
            }
            if (empty($s['class_id']) && ! empty($s['kelas'])) {
                $kKey = strtoupper(trim($s['kelas']));
                if (isset($classMap[$kKey])) {
                    $update['class_id'] = $classMap[$kKey];
                }
            }
            if (! empty($update)) {
                $this->db->table('users')->where('id', $s['id'])->update($update);
            }
        }

        // Tugaskan lab aktif yang sudah ada ke semua kelas seeder jika belum ada assignment
        $labs   = $this->db->table('labs')->where('status_aktif', 1)->get()->getResultArray();
        $assign = $this->db->table('lab_assignments');
        foreach ($labs as $lab) {
            foreach ($allClasses as $c) {
                $exists = $assign->where('lab_id', $lab['id'])->where('class_id', $c['id'])->countAllResults();
                if ($exists === 0) {
                    $assign->insert([
                        'lab_id'    => (int) $lab['id'],
                        'class_id'  => (int) $c['id'],
                        'deadline'  => null,
                        'is_active' => 1,
                    ]);
                }
            }
        }
    }
}
