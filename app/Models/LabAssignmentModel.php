<?php

namespace App\Models;

use CodeIgniter\Model;

class LabAssignmentModel extends Model
{
    protected $table            = 'lab_assignments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'lab_id',
        'class_id',
        'deadline',
        'is_active',
    ];

    protected $useTimestamps = false;

    public function getAssignedLabsForClass(int $classId): array
    {
        return $this->select('labs.*, lab_assignments.deadline, lab_assignments.is_active AS assignment_active')
            ->join('labs', 'labs.id = lab_assignments.lab_id')
            ->where('lab_assignments.class_id', $classId)
            ->where('lab_assignments.is_active', 1)
            ->where('labs.status_aktif', 1)
            ->orderBy('labs.id', 'ASC')
            ->findAll();
    }

    public function getActiveAssignment(int $labId, int $classId): ?array
    {
        return $this->where('lab_id', $labId)
            ->where('class_id', $classId)
            ->where('is_active', 1)
            ->first();
    }

    public function isLabAssignedToClass(int $labId, int $classId): bool
    {
        return $this->where('lab_id', $labId)
            ->where('class_id', $classId)
            ->where('is_active', 1)
            ->countAllResults() > 0;
    }

    /**
     * @return array<int, array<string, mixed>> keyed by class_id
     */
    public function getByLabKeyedByClass(int $labId): array
    {
        $rows = $this->where('lab_id', $labId)->findAll();
        $out  = [];
        foreach ($rows as $r) {
            $out[(int) $r['class_id']] = $r;
        }

        return $out;
    }

    /**
     * @param list<int>             $classIds
     * @param array<int, string>    $deadlines keyed by class_id
     */
    public function syncForLab(int $labId, array $classIds, array $deadlines = []): void
    {
        $this->where('lab_id', $labId)->delete();
        foreach ($classIds as $cid) {
            $cid = (int) $cid;
            if ($cid <= 0) {
                continue;
            }
            $dlRaw = trim((string) ($deadlines[$cid] ?? ''));
            $dl    = $dlRaw !== '' ? str_replace('T', ' ', $dlRaw) . (strlen($dlRaw) === 16 ? ':00' : '') : null;

            $this->insert([
                'lab_id'    => $labId,
                'class_id'  => $cid,
                'deadline'  => $dl,
                'is_active' => 1,
            ]);
        }
    }
}
