<?php

namespace App\Controllers\Siswa;

use App\Controllers\BaseController;
use App\Libraries\AutoGrader;
use App\Libraries\RouterConfigValidator;
use App\Models\LabAssignmentModel;
use App\Models\LabModel;
use App\Models\RouterConfigModel;
use App\Models\SubmissionModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends BaseController
{
    public function index()
    {
        $userId          = (int) session()->get('user_id');
        $classId         = $this->resolveStudentClassId($userId);
        $assignModel     = new LabAssignmentModel();
        $submissionModel = new SubmissionModel();

        $labs = $classId > 0 ? $assignModel->getAssignedLabsForClass($classId) : [];
        $subs = $submissionModel->where('user_id', $userId)->findAll();

        $submissionsByLab = [];
        foreach ($subs as $sub) {
            $submissionsByLab[(int) $sub['lab_id']] = $sub;
        }

        return view('siswa/dashboard', [
            'title'            => 'Dashboard Siswa - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
            'labs'             => $labs,
            'submissionsByLab' => $submissionsByLab,
        ]);
    }

    public function lab(int $labId)
    {
        $userId   = (int) session()->get('user_id');
        $classId  = $this->resolveStudentClassId($userId);
        $labModel = new LabModel();
        $lab      = $labModel->where('id', $labId)->where('status_aktif', 1)->first();

        if (! $lab || $classId <= 0 || ! (new LabAssignmentModel())->isLabAssignedToClass($labId, $classId)) {
            return redirect()->to('/siswa/dashboard')->with('error', 'Modul lab tidak ditemukan atau tidak ditugaskan untuk kelas Anda.');
        }

        $configModel     = new RouterConfigModel();
        $submissionModel = new SubmissionModel();

        $config     = $configModel->getByUserAndLab($userId, $labId);
        $submission = $submissionModel->getByUserAndLab($userId, $labId);

        if (! $config) {
            $config = $this->getDefaultConfig($lab);
        }

        return view('siswa/lab_workspace', [
            'title'      => $lab['judul'] . ' - Winbox Virtual MikroTik Lab',
            'lab'        => $lab,
            'config'     => $config,
            'submission' => $submission,
        ]);
    }

    public function saveConfig(int $labId)
    {
        $userId   = (int) session()->get('user_id');
        $labModel = new LabModel();
        $lab      = $labModel->where('id', $labId)->where('status_aktif', 1)->first();

        if (! $lab) {
            return redirect()->to('/siswa/dashboard')->with('error', 'Modul lab tidak ditemukan.');
        }

        $jsonFields = [
            'interfaces_json',
            'ip_addresses_json',
            'routes_json',
            'dhcp_pools_json',
            'dhcp_servers_json',
            'firewall_nat_json',
            'queues_json',
            'topologi_json',
        ];

        $configData = [
            'user_id'    => $userId,
            'lab_id'     => $labId,
            'identity'   => trim((string) $this->request->getPost('identity')) ?: 'MikroTik',
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        foreach ($jsonFields as $field) {
            $raw = trim((string) $this->request->getPost($field));
            if ($raw === '') {
                $raw = '[]';
            }
            json_decode($raw);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return redirect()->back()->withInput()->with('error', "Format JSON pada field {$field} tidak valid.");
            }
            $configData[$field] = $raw;
        }

        $this->persistConfig($userId, $labId, $configData);

        $action = (string) $this->request->getPost('action');
        $status = $action === 'submit' ? 'selesai' : 'draft';
        $this->upsertSubmission($userId, $labId, $status);

        $msg = $status === 'selesai'
            ? 'Konfigurasi berhasil disimpan dan dikumpulkan ke Guru untuk dinilai.'
            : 'Konfigurasi router berhasil disimpan sebagai draft.';

        return redirect()->to('/siswa/lab/' . $labId)->with('success', $msg);
    }

    public function saveConfigAjax(int $labId): ResponseInterface
    {
        return $this->handleAjaxSave($labId, false);
    }

    public function submitLabAjax(int $labId): ResponseInterface
    {
        return $this->handleAjaxSave($labId, true);
    }

    public function resetLabAjax(int $labId): ResponseInterface
    {
        $userId   = (int) session()->get('user_id');
        $labModel = new LabModel();
        $lab      = $labModel->where('id', $labId)->where('status_aktif', 1)->first();

        if (! $lab) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'     => 'error',
                'message'    => 'Modul lab tidak ditemukan.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $default               = $this->getDefaultConfig($lab);
        $default['user_id']    = $userId;
        $default['lab_id']     = $labId;
        $default['updated_at'] = date('Y-m-d H:i:s');

        $this->persistConfig($userId, $labId, $default);
        $this->upsertSubmission($userId, $labId, 'draft', true);

        return $this->response->setJSON([
            'status'            => 'ok',
            'message'           => 'Konfigurasi router berhasil di-reset ke kondisi awal pabrik (default).',
            'config'            => $default,
            'updated_at'        => $default['updated_at'],
            'submission_status' => 'draft',
            'csrf_token'        => csrf_hash(),
        ]);
    }

    private function handleAjaxSave(int $labId, bool $isSubmit): ResponseInterface
    {
        $userId   = (int) session()->get('user_id');
        $labModel = new LabModel();
        $lab      = $labModel->where('id', $labId)->where('status_aktif', 1)->first();

        if (! $lab) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'     => 'error',
                'message'    => 'Modul lab tidak ditemukan.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        $identity = trim((string) ($payload['identity'] ?? 'MikroTik'));
        if ($identity === '') {
            $identity = 'MikroTik';
        }

        $jsonFields = [
            'interfaces_json',
            'ip_addresses_json',
            'routes_json',
            'dhcp_pools_json',
            'dhcp_servers_json',
            'firewall_nat_json',
            'queues_json',
            'topologi_json',
        ];

        $now        = date('Y-m-d H:i:s');
        $configData = [
            'user_id'    => $userId,
            'lab_id'     => $labId,
            'identity'   => mb_substr($identity, 0, 100),
            'updated_at' => $now,
        ];

        foreach ($jsonFields as $field) {
            $value = $payload[$field] ?? [];
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return $this->response->setStatusCode(422)->setJSON([
                        'status'     => 'error',
                        'message'    => "Format JSON tidak valid pada {$field}.",
                        'csrf_token' => csrf_hash(),
                    ]);
                }
                $configData[$field] = json_encode($decoded, JSON_UNESCAPED_SLASHES);
            } else {
                $configData[$field] = json_encode($value, JSON_UNESCAPED_SLASHES);
            }
        }

        $this->persistConfig($userId, $labId, $configData);

        $targetStatus = $isSubmit ? 'selesai' : 'draft';
        $rubrikKeys   = json_decode((string) ($lab['rubrik_json'] ?? ''), true);
        $autoResult   = $isSubmit
            ? AutoGrader::evaluate($configData, (string) (session()->get('username') ?: ''), is_array($rubrikKeys) ? $rubrikKeys : null)
            : null;
        $sub          = $this->upsertSubmission($userId, $labId, $targetStatus, false, $autoResult);

        return $this->response->setJSON([
            'status'            => 'ok',
            'message'           => $isSubmit
                ? 'Tugas dikumpulkan! Skor Auto-Check: ' . ($autoResult['skor'] ?? 0) . '/100.'
                : 'Konfigurasi router berhasil disimpan ke server.',
            'updated_at'        => $now,
            'submission_status' => $sub['status'],
            'submitted_at'      => $sub['submitted_at'] ?? null,
            'auto_grade'        => $autoResult,
            'csrf_token'        => csrf_hash(),
        ]);
    }

    private function persistConfig(int $userId, int $labId, array $configData): void
    {
        $configModel = new RouterConfigModel();
        $existing    = $configModel->getByUserAndLab($userId, $labId);

        if ($existing) {
            $configModel->update($existing['id'], $configData);
        } else {
            $configModel->insert($configData);
        }
    }

    private function upsertSubmission(int $userId, int $labId, string $status, bool $forceDraft = false, ?array $autoGrade = null): array
    {
        $submissionModel = new SubmissionModel();
        $existingSub     = $submissionModel->getByUserAndLab($userId, $labId);

        $finalStatus = $status;
        if (! $forceDraft && $existingSub && $existingSub['status'] === 'dinilai' && $status === 'draft') {
            $finalStatus = 'dinilai';
        }

        $subData = [
            'user_id'      => $userId,
            'lab_id'       => $labId,
            'status'       => $finalStatus,
            'submitted_at' => $finalStatus === 'selesai'
                ? date('Y-m-d H:i:s')
                : ($forceDraft ? null : ($existingSub['submitted_at'] ?? null)),
        ];

        if ($autoGrade !== null) {
            $subData['skor'] = (int) $autoGrade['skor'];
            if (empty($existingSub['catatan_guru']) || str_starts_with((string) $existingSub['catatan_guru'], '[Auto-Check:')) {
                $subData['catatan_guru'] = $autoGrade['summary'];
            }
        } elseif ($forceDraft) {
            $subData['skor']         = null;
            $subData['catatan_guru'] = null;
        }

        if ($existingSub) {
            $submissionModel->update($existingSub['id'], $subData);
        } else {
            $submissionModel->insert($subData);
        }

        return $subData;
    }

    private function resolveStudentClassId(int $userId): int
    {
        $cid = (int) (session()->get('class_id') ?? 0);
        if ($cid > 0) {
            return $cid;
        }
        $u = (new UserModel())->select('class_id')->find($userId);
        if (! empty($u['class_id'])) {
            session()->set('class_id', (int) $u['class_id']);

            return (int) $u['class_id'];
        }

        return 0;
    }

    private function getDefaultConfig(?array $lab = null): array
    {
        $username = (string) (session()->get('username') ?: 'MikroTik');
        $defaults = RouterConfigValidator::defaultConfig($username, $lab);

        return [
            'identity'          => $defaults['identity'],
            'interfaces_json'   => json_encode($defaults['interfaces_json'], JSON_UNESCAPED_SLASHES),
            'ip_addresses_json' => json_encode($defaults['ip_addresses_json'], JSON_UNESCAPED_SLASHES),
            'routes_json'       => json_encode($defaults['routes_json'], JSON_UNESCAPED_SLASHES),
            'dhcp_pools_json'   => json_encode($defaults['dhcp_pools_json'], JSON_UNESCAPED_SLASHES),
            'dhcp_servers_json' => json_encode($defaults['dhcp_servers_json'], JSON_UNESCAPED_SLASHES),
            'firewall_nat_json' => json_encode($defaults['firewall_nat_json'], JSON_UNESCAPED_SLASHES),
            'queues_json'       => json_encode($defaults['queues_json'], JSON_UNESCAPED_SLASHES),
            'topologi_json'     => json_encode($defaults['topologi_json'], JSON_UNESCAPED_SLASHES),
            'updated_at'        => null,
        ];
    }
}
