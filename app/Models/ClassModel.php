<?php

namespace App\Models;

use CodeIgniter\Model;

class ClassModel extends Model
{
    protected $table            = 'classes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'nama_kelas',
        'jurusan',
        'tahun_ajaran',
        'created_at',
    ];

    protected $useTimestamps = false;

    public function getAllWithStats(): array
    {
        return $this->select('classes.*')
            ->select('(SELECT COUNT(*) FROM users WHERE users.class_id = classes.id AND users.role = "siswa") AS total_siswa', false)
            ->select('(SELECT COUNT(*) FROM lab_assignments la JOIN labs l ON l.id = la.lab_id WHERE la.class_id = classes.id AND la.is_active = 1 AND l.status_aktif = 1) AS total_lab_aktif', false)
            ->orderBy('classes.nama_kelas', 'ASC')
            ->findAll();
    }
}
