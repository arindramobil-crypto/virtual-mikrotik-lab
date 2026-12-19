<?php

namespace App\Models;

use CodeIgniter\Model;

class SubmissionModel extends Model
{
    protected $table            = 'submissions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'lab_id',
        'skor',
        'catatan_guru',
        'status',
        'submitted_at',
    ];

    protected $useTimestamps = false;

    public function getByUserAndLab(int $userId, int $labId): ?array
    {
        return $this->where('user_id', $userId)
            ->where('lab_id', $labId)
            ->first();
    }

    public function getAllWithDetails(): array
    {
        return $this->getFilteredWithDetails();
    }

    public function getFilteredWithDetails(?string $kelas = null, ?int $labId = null, ?string $status = null): array
    {
        $builder = $this->select('submissions.*, users.nama AS nama_siswa, users.nis_nip, users.username, users.kelas, labs.judul AS judul_lab')
            ->join('users', 'users.id = submissions.user_id')
            ->join('labs', 'labs.id = submissions.lab_id');

        if ($kelas !== null && $kelas !== '') {
            $builder->where('users.kelas', $kelas);
        }
        if ($labId !== null && $labId > 0) {
            $builder->where('submissions.lab_id', $labId);
        }
        if ($status !== null && $status !== '') {
            $builder->where('submissions.status', $status);
        }

        return $builder
            ->orderBy('users.kelas', 'ASC')
            ->orderBy('users.nama', 'ASC')
            ->orderBy('submissions.submitted_at', 'DESC')
            ->findAll();
    }

    public function getDetailById(int $id): ?array
    {
        return $this->select('submissions.*, users.nama AS nama_siswa, users.nis_nip, users.username, users.kelas, labs.judul AS judul_lab, labs.deskripsi AS deskripsi_lab')
            ->join('users', 'users.id = submissions.user_id')
            ->join('labs', 'labs.id = submissions.lab_id')
            ->where('submissions.id', $id)
            ->first();
    }
}
