<?php

namespace App\Libraries;

use App\Models\LabAssignmentModel;
use App\Models\LabModel;
use App\Models\UserModel;

/**
 * Pusat pengecekan hak akses siswa terhadap sebuah Lab/Jobsheet.
 * Dipakai oleh seluruh endpoint (halaman, AJAX, dan REST API) agar konsisten.
 */
class LabAccess
{
    /**
     * Kelas siswa selalu dibaca dari database (bukan dari cache session)
     * sehingga perpindahan kelas oleh guru langsung berlaku.
     */
    public static function studentClassId(int $userId): int
    {
        $row = (new UserModel())->select('class_id')->find($userId);

        return ! empty($row['class_id']) ? (int) $row['class_id'] : 0;
    }

    /**
     * @param bool $write true untuk aksi yang mengubah data (simpan/reset/submit);
     *                    aksi tulis ditolak setelah deadline penugasan lewat.
     *
     * @return array{ok: bool, status: int, message: string, lab: array<string, mixed>|null, assignment: array<string, mixed>|null}
     */
    public static function authorize(int $userId, int $labId, bool $write = false, ?int $now = null): array
    {
        $fail = static fn (int $status, string $message): array => [
            'ok'         => false,
            'status'     => $status,
            'message'    => $message,
            'lab'        => null,
            'assignment' => null,
        ];

        $lab = (new LabModel())->where('id', $labId)->where('status_aktif', 1)->first();
        if (! $lab) {
            return $fail(404, 'Modul lab tidak ditemukan atau sedang nonaktif.');
        }

        $classId = self::studentClassId($userId);
        if ($classId <= 0) {
            return $fail(403, 'Akun Anda belum terdaftar pada kelas mana pun. Hubungi Guru.');
        }

        $assignment = (new LabAssignmentModel())->getActiveAssignment($labId, $classId);
        if (! $assignment) {
            return $fail(403, 'Modul lab ini tidak ditugaskan untuk kelas Anda.');
        }

        if ($write && ! empty($assignment['deadline'])) {
            $deadlineTs = strtotime((string) $assignment['deadline']);
            if ($deadlineTs !== false && $deadlineTs < ($now ?? time())) {
                return $fail(403, 'Batas waktu pengumpulan telah berakhir (' . date('d M Y H:i', $deadlineTs) . '). Perubahan tidak dapat disimpan.');
            }
        }

        return [
            'ok'         => true,
            'status'     => 200,
            'message'    => '',
            'lab'        => $lab,
            'assignment' => $assignment,
        ];
    }
}
