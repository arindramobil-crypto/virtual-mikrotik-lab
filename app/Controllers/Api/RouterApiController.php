<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\LabAccess;
use App\Libraries\RouterConfigValidator;
use App\Models\LabModel;
use App\Models\RouterConfigModel;
use App\Models\SubmissionModel;
use CodeIgniter\HTTP\ResponseInterface;

class RouterApiController extends BaseController
{
    /**
     * GET /api/router/load/{lab_id}
     * Hanya dapat diakses oleh pemilik config (siswa login) atau admin (guru).
     */
    public function load(int $labId): ResponseInterface
    {
        $authCheck = $this->authorizeAndResolveUser();
        if ($authCheck instanceof ResponseInterface) {
            return $authCheck;
        }
        $targetUserId = $authCheck;

        $lab = $this->resolveLab($targetUserId, $labId);
        if ($lab instanceof ResponseInterface) {
            return $lab;
        }

        $configModel = new RouterConfigModel();
        $config      = $configModel->getByUserAndLab($targetUserId, $labId);

        if (! $config) {
            $defaults = RouterConfigValidator::defaultConfig((string) (session()->get('username') ?: 'MikroTik'), $lab);
            $data     = [
                'user_id'           => $targetUserId,
                'lab_id'            => $labId,
                'identity'          => $defaults['identity'],
                'interfaces_json'   => $defaults['interfaces_json'],
                'ip_addresses_json' => $defaults['ip_addresses_json'],
                'routes_json'       => $defaults['routes_json'],
                'dhcp_pools_json'   => $defaults['dhcp_pools_json'],
                'dhcp_servers_json' => $defaults['dhcp_servers_json'],
                'firewall_nat_json' => $defaults['firewall_nat_json'],
                'queues_json'       => $defaults['queues_json'],
                'topologi_json'     => $defaults['topologi_json'],
                'updated_at'        => null,
            ];
        } else {
            $data = [
                'id'                => (int) $config['id'],
                'user_id'           => (int) $config['user_id'],
                'lab_id'            => (int) $config['lab_id'],
                'identity'          => $config['identity'],
                'interfaces_json'   => json_decode((string) ($config['interfaces_json'] ?: '[]'), true),
                'ip_addresses_json' => json_decode((string) ($config['ip_addresses_json'] ?: '[]'), true),
                'routes_json'       => json_decode((string) ($config['routes_json'] ?: '[]'), true),
                'dhcp_pools_json'   => json_decode((string) ($config['dhcp_pools_json'] ?: '[]'), true),
                'dhcp_servers_json' => json_decode((string) ($config['dhcp_servers_json'] ?: '{}'), true),
                'firewall_nat_json' => json_decode((string) ($config['firewall_nat_json'] ?: '{}'), true),
                'queues_json'       => json_decode((string) ($config['queues_json'] ?: '[]'), true),
                'topologi_json'     => json_decode((string) ($config['topologi_json'] ?: 'null'), true),
                'updated_at'        => $config['updated_at'],
            ];
        }

        $submissionModel = new SubmissionModel();
        $submission      = $submissionModel->getByUserAndLab($targetUserId, $labId);

        return $this->response->setJSON([
            'status'     => 'ok',
            'data'       => $data,
            'submission' => $submission ? [
                'status'       => $submission['status'],
                'skor'         => $submission['skor'],
                'catatan_guru' => $submission['catatan_guru'],
                'submitted_at' => $submission['submitted_at'],
            ] : ['status' => 'draft', 'skor' => null, 'catatan_guru' => null, 'submitted_at' => null],
            'csrf_token' => csrf_hash(),
        ]);
    }

    /**
     * POST /api/router/save/{lab_id}
     * Menyimpan state konfigurasi router setelah melewati validasi dasar ala MikroTik.
     */
    public function save(int $labId): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        $authCheck = $this->authorizeAndResolveUser($payload['user_id'] ?? null);
        if ($authCheck instanceof ResponseInterface) {
            return $authCheck;
        }
        $targetUserId = $authCheck;

        $lab = $this->resolveLab($targetUserId, $labId);
        if ($lab instanceof ResponseInterface) {
            return $lab;
        }

        $validator = new RouterConfigValidator();
        $result    = $validator->validateAndNormalize($payload);

        if (! $result['valid']) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'     => 'error',
                'message'    => $result['errors'][0] ?? 'Validasi konfigurasi router gagal.',
                'errors'     => $result['errors'],
                'csrf_token' => csrf_hash(),
            ]);
        }

        $norm = $result['normalized'];
        $now  = date('Y-m-d H:i:s');

        $record = [
            'user_id'           => $targetUserId,
            'lab_id'            => $labId,
            'identity'          => $norm['identity'],
            'interfaces_json'   => json_encode($norm['interfaces_json'], JSON_UNESCAPED_SLASHES),
            'ip_addresses_json' => json_encode($norm['ip_addresses_json'], JSON_UNESCAPED_SLASHES),
            'routes_json'       => json_encode($norm['routes_json'], JSON_UNESCAPED_SLASHES),
            'dhcp_pools_json'   => json_encode($norm['dhcp_pools_json'], JSON_UNESCAPED_SLASHES),
            'dhcp_servers_json' => json_encode($norm['dhcp_servers_json'], JSON_UNESCAPED_SLASHES),
            'firewall_nat_json' => json_encode($norm['firewall_nat_json'], JSON_UNESCAPED_SLASHES),
            'queues_json'       => json_encode($norm['queues_json'], JSON_UNESCAPED_SLASHES),
            'topologi_json'     => $norm['topologi_json'] !== null ? json_encode($norm['topologi_json'], JSON_UNESCAPED_SLASHES) : null,
            'updated_at'        => $now,
        ];

        $configModel = new RouterConfigModel();
        $existing    = $configModel->getByUserAndLab($targetUserId, $labId);
        if ($existing) {
            $configModel->update($existing['id'], $record);
        } else {
            $configModel->insert($record);
        }

        // Update / create submission draft jika siswa menyimpan sendiri
        $submissionStatus = 'draft';
        if (session()->get('role') === 'siswa') {
            $submissionModel = new SubmissionModel();
            $existingSub     = $submissionModel->getByUserAndLab($targetUserId, $labId);
            $isSubmit        = ! empty($payload['submit']) || ($payload['action'] ?? '') === 'submit';
            $targetStatus    = $isSubmit ? 'selesai' : (($existingSub && $existingSub['status'] === 'dinilai') ? 'dinilai' : 'draft');

            $subData = [
                'user_id'      => $targetUserId,
                'lab_id'       => $labId,
                'status'       => $targetStatus,
                'submitted_at' => $targetStatus === 'selesai' ? $now : ($existingSub['submitted_at'] ?? null),
            ];
            if ($existingSub) {
                $submissionModel->update($existingSub['id'], $subData);
            } else {
                $submissionModel->insert($subData);
            }
            $submissionStatus = $targetStatus;
        }

        return $this->response->setJSON([
            'status'            => 'ok',
            'message'           => 'Konfigurasi router berhasil divalidasi dan disimpan.',
            'data'              => $norm,
            'updated_at'        => $now,
            'submission_status' => $submissionStatus,
            'csrf_token'        => csrf_hash(),
        ]);
    }

    /**
     * Admin boleh mengakses lab mana pun. Siswa hanya lab yang ditugaskan ke kelasnya
     * (dan aksi tulis/POST ditolak setelah deadline).
     *
     * @return array<string, mixed>|ResponseInterface
     */
    private function resolveLab(int $targetUserId, int $labId): array|ResponseInterface
    {
        if (session()->get('role') === 'admin') {
            $lab = (new LabModel())->find($labId);
            if ($lab) {
                return $lab;
            }

            return $this->response->setStatusCode(404)->setJSON([
                'status'     => 'error',
                'message'    => 'Modul lab tidak ditemukan.',
                'csrf_token' => csrf_hash(),
            ]);
        }

        $isWrite = strtolower($this->request->getMethod()) === 'post';
        $access  = LabAccess::authorize($targetUserId, $labId, $isWrite);
        if (! $access['ok']) {
            return $this->response->setStatusCode($access['status'])->setJSON([
                'status'     => 'error',
                'message'    => $access['message'],
                'csrf_token' => csrf_hash(),
            ]);
        }

        return $access['lab'];
    }

    /**
     * Memastikan user terautentikasi dan hanya pemilik config atau admin yang boleh mengakses.
     *
     * @return int|ResponseInterface
     */
    private function authorizeAndResolveUser(mixed $bodyUserId = null): int|ResponseInterface
    {
        if (! session()->get('isLoggedIn')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Unauthorized. Silakan login terlebih dahulu.',
            ]);
        }

        $sessionUserId = (int) session()->get('user_id');
        $role          = (string) session()->get('role');
        $requestedId   = $bodyUserId ?? $this->request->getGet('user_id');

        if ($requestedId !== null && $requestedId !== '') {
            $requestedInt = (int) $requestedId;
            if ($role !== 'admin' && $requestedInt !== $sessionUserId) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'     => 'error',
                    'message'    => 'Forbidden. Anda hanya dapat mengakses konfigurasi milik Anda sendiri.',
                    'csrf_token' => csrf_hash(),
                ]);
            }

            return $requestedInt;
        }

        return $sessionUserId;
    }
}
