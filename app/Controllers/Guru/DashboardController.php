<?php

namespace App\Controllers\Guru;

use App\Controllers\BaseController;
use App\Libraries\AutoGrader;
use App\Models\ClassModel;
use App\Models\LabAssignmentModel;
use App\Models\LabModel;
use App\Models\RouterConfigModel;
use App\Models\SettingModel;
use App\Models\SubmissionModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends BaseController
{
    public function index()
    {
        $userModel       = new UserModel();
        $labModel        = new LabModel();
        $submissionModel = new SubmissionModel();

        $kelasFilter = trim((string) $this->request->getGet('kelas'));
        $daftarKelas = $this->getDistinctKelas($userModel);

        $data = [
            'title'             => 'Dashboard Guru - Virtual MikroTik Lab',
            'totalSiswa'        => $userModel->where('role', 'siswa')->countAllResults(),
            'totalLabs'         => $labModel->countAllResults(),
            'activeLabs'        => $labModel->where('status_aktif', 1)->countAllResults(),
            'pendingGrades'     => $submissionModel->where('status', 'selesai')->countAllResults(),
            'gradedSubmissions' => $submissionModel->where('status', 'dinilai')->countAllResults(),
            'daftarKelas'       => $daftarKelas,
            'selectedKelas'     => $kelasFilter,
            'recentSubmissions' => $submissionModel->getFilteredWithDetails($kelasFilter !== '' ? $kelasFilter : null),
        ];

        return view('guru/dashboard', $data);
    }

    public function labs()
    {
        $labModel = new LabModel();

        return view('guru/labs', [
            'title' => 'Kelola Jobsheet / Lab - Virtual MikroTik Lab',
            'labs'  => $labModel->orderBy('id', 'ASC')->findAll(),
        ]);
    }

    public function createLab()
    {
        $classModel = new ClassModel();

        return view('guru/lab_form', [
            'title'       => 'Buat Jobsheet & Desain Topologi - Virtual MikroTik Lab',
            'lab'         => null,
            'classes'     => $classModel->orderBy('nama_kelas', 'ASC')->findAll(),
            'assignments' => [],
        ]);
    }

    public function editLab(int $id)
    {
        $labModel = new LabModel();
        $lab      = $labModel->find($id);
        if (! $lab) {
            return redirect()->to('/guru/labs')->with('error', 'Jobsheet / Lab tidak ditemukan.');
        }

        $classModel  = new ClassModel();
        $assignModel = new LabAssignmentModel();

        return view('guru/lab_form', [
            'title'       => 'Edit Jobsheet & Desain Topologi - Virtual MikroTik Lab',
            'lab'         => $lab,
            'classes'     => $classModel->orderBy('nama_kelas', 'ASC')->findAll(),
            'assignments' => $assignModel->getByLabKeyedByClass($id),
        ]);
    }

    public function storeLab()
    {
        $rules = [
            'judul'         => 'required|min_length[5]|max_length[200]',
            'deskripsi'     => 'required|min_length[10]',
            'mode_topologi' => 'permit_empty|in_list[terhubung,rakit_sendiri]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $templateInput = trim((string) $this->request->getPost('topologi_template_json'));
        if ($templateInput !== '') {
            json_decode($templateInput);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return redirect()->back()->withInput()->with('error', 'Format Topologi Template JSON tidak valid.');
            }
        } else {
            $templateInput = json_encode(['nodes' => [], 'links' => []]);
        }

        $rubrikPost = $this->request->getPost('rubrik');
        $rubrikJson = is_array($rubrikPost)
            ? json_encode(array_values($rubrikPost))
            : json_encode(['identity', 'ip_ether2', 'dhcp_active', 'default_route', 'nat_masquerade', 'simple_queue']);

        $modeTopologi = (string) ($this->request->getPost('mode_topologi') ?: 'terhubung');

        $labModel = new LabModel();
        $newLabId = (int) $labModel->insert([
            'judul'                  => trim((string) $this->request->getPost('judul')),
            'deskripsi'              => trim((string) $this->request->getPost('deskripsi')),
            'topologi_json'          => $templateInput,
            'topologi_template_json' => $templateInput,
            'mode_topologi'          => $modeTopologi,
            'rubrik_json'            => $rubrikJson,
            'status_aktif'           => $this->request->getPost('status_aktif') ? 1 : 0,
        ], true);

        $assignedClasses = $this->request->getPost('assigned_classes');
        $deadlines       = $this->request->getPost('deadlines');
        if ($newLabId > 0) {
            (new LabAssignmentModel())->syncForLab(
                $newLabId,
                is_array($assignedClasses) ? $assignedClasses : [],
                is_array($deadlines) ? $deadlines : []
            );
        }

        return redirect()->to('/guru/labs')->with('success', 'Jobsheet & desain topologi baru berhasil disimpan.');
    }

    public function updateLab(int $id)
    {
        $labModel = new LabModel();
        $lab      = $labModel->find($id);
        if (! $lab) {
            return redirect()->to('/guru/labs')->with('error', 'Jobsheet / Lab tidak ditemukan.');
        }

        $rules = [
            'judul'         => 'required|min_length[5]|max_length[200]',
            'deskripsi'     => 'required|min_length[10]',
            'mode_topologi' => 'permit_empty|in_list[terhubung,rakit_sendiri]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $templateInput = trim((string) $this->request->getPost('topologi_template_json'));
        if ($templateInput !== '') {
            json_decode($templateInput);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return redirect()->back()->withInput()->with('error', 'Format Topologi Template JSON tidak valid.');
            }
        } else {
            $templateInput = $lab['topologi_template_json'] ?: ($lab['topologi_json'] ?: json_encode(['nodes' => [], 'links' => []]));
        }

        $rubrikPost = $this->request->getPost('rubrik');
        $rubrikJson = is_array($rubrikPost)
            ? json_encode(array_values($rubrikPost))
            : ($lab['rubrik_json'] ?: json_encode(['identity', 'ip_ether2', 'dhcp_active', 'default_route', 'nat_masquerade', 'simple_queue']));

        $modeTopologi = (string) ($this->request->getPost('mode_topologi') ?: ($lab['mode_topologi'] ?: 'terhubung'));

        $labModel->update($id, [
            'judul'                  => trim((string) $this->request->getPost('judul')),
            'deskripsi'              => trim((string) $this->request->getPost('deskripsi')),
            'topologi_json'          => $templateInput,
            'topologi_template_json' => $templateInput,
            'mode_topologi'          => $modeTopologi,
            'rubrik_json'            => $rubrikJson,
            'status_aktif'           => $this->request->getPost('status_aktif') ? 1 : 0,
        ]);

        $assignedClasses = $this->request->getPost('assigned_classes');
        $deadlines       = $this->request->getPost('deadlines');
        if ($this->request->getPost('sync_assignments') !== null) {
            (new LabAssignmentModel())->syncForLab(
                $id,
                is_array($assignedClasses) ? $assignedClasses : [],
                is_array($deadlines) ? $deadlines : []
            );
        }

        return redirect()->to('/guru/labs')->with('success', 'Jobsheet & desain topologi berhasil diperbarui.');
    }

    public function toggleLab(int $id)
    {
        $labModel = new LabModel();
        $lab      = $labModel->find($id);

        if (! $lab) {
            return redirect()->to('/guru/labs')->with('error', 'Lab tidak ditemukan.');
        }

        $newStatus = $lab['status_aktif'] ? 0 : 1;
        $labModel->update($id, ['status_aktif' => $newStatus]);

        return redirect()->to('/guru/labs')->with('success', 'Status lab berhasil diperbarui.');
    }

    public function deleteLab(int $id)
    {
        $labModel = new LabModel();
        $lab      = $labModel->find($id);

        if (! $lab) {
            return redirect()->to('/guru/labs')->with('error', 'Lab tidak ditemukan.');
        }

        $labModel->delete($id);

        return redirect()->to('/guru/labs')->with('success', 'Jobsheet / Lab berhasil dihapus.');
    }

    public function submissions()
    {
        $userModel       = new UserModel();
        $labModel        = new LabModel();
        $submissionModel = new SubmissionModel();

        $kelasFilter  = trim((string) $this->request->getGet('kelas'));
        $labFilter    = (int) $this->request->getGet('lab_id');
        $statusFilter = trim((string) $this->request->getGet('status'));

        return view('guru/submissions', [
            'title'          => 'Monitoring Nilai Siswa - Virtual MikroTik Lab',
            'submissions'    => $submissionModel->getFilteredWithDetails(
                $kelasFilter !== '' ? $kelasFilter : null,
                $labFilter > 0 ? $labFilter : null,
                $statusFilter !== '' ? $statusFilter : null
            ),
            'daftarKelas'    => $this->getDistinctKelas($userModel),
            'labs'           => $labModel->orderBy('id', 'ASC')->findAll(),
            'selectedKelas'  => $kelasFilter,
            'selectedLab'    => $labFilter,
            'selectedStatus' => $statusFilter,
        ]);
    }

    public function gradeSubmission(int $id)
    {
        $submissionModel = new SubmissionModel();
        $submission      = $submissionModel->getDetailById($id);

        if (! $submission) {
            return redirect()->to('/guru/submissions')->with('error', 'Data submission tidak ditemukan.');
        }

        $configModel = new RouterConfigModel();
        $config      = $configModel->getByUserAndLab((int) $submission['user_id'], (int) $submission['lab_id']);
        $autoGrade   = AutoGrader::evaluate($config, (string) ($submission['username'] ?? ''));

        $parsed = [
            'interfaces'   => $this->decodeJson($config['interfaces_json'] ?? '[]', []),
            'ip_addresses' => $this->decodeJson($config['ip_addresses_json'] ?? '[]', []),
            'routes'       => $this->decodeJson($config['routes_json'] ?? '[]', []),
            'dhcp_pools'   => $this->decodeJson($config['dhcp_pools_json'] ?? '[]', []),
            'dhcp_servers' => $this->decodeJson($config['dhcp_servers_json'] ?? '{}', []),
            'firewall'     => $this->decodeJson($config['firewall_nat_json'] ?? '{}', []),
            'queues'       => $this->decodeJson($config['queues_json'] ?? '[]', []),
            'topology'     => $this->decodeJson($config['topologi_json'] ?? '{}', []),
        ];

        return view('guru/grade_submission', [
            'title'      => 'Read-Only Winbox View & Penilaian - Virtual MikroTik Lab',
            'submission' => $submission,
            'config'     => $config,
            'parsed'     => $parsed,
            'autoGrade'  => $autoGrade,
        ]);
    }

    public function runAutoCheck(int $id)
    {
        $submissionModel = new SubmissionModel();
        $submission      = $submissionModel->getDetailById($id);

        if (! $submission) {
            return redirect()->to('/guru/submissions')->with('error', 'Data submission tidak ditemukan.');
        }

        $configModel = new RouterConfigModel();
        $config      = $configModel->getByUserAndLab((int) $submission['user_id'], (int) $submission['lab_id']);
        $autoGrade   = AutoGrader::evaluate($config, (string) ($submission['username'] ?? ''));

        $submissionModel->update($id, [
            'skor'         => $autoGrade['skor'],
            'catatan_guru' => $autoGrade['summary'],
            'status'       => 'dinilai',
        ]);

        return redirect()->to('/guru/submissions/' . $id)->with('success', "Auto-Check selesai! Skor otomatis: {$autoGrade['skor']}/100.");
    }

    public function saveGrade(int $id)
    {
        $rules = [
            'skor'         => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[100]',
            'catatan_guru' => 'permit_empty|max_length[2000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $submissionModel = new SubmissionModel();
        $submission      = $submissionModel->find($id);

        if (! $submission) {
            return redirect()->to('/guru/submissions')->with('error', 'Data submission tidak ditemukan.');
        }

        $submissionModel->update($id, [
            'skor'         => (int) $this->request->getPost('skor'),
            'catatan_guru' => trim((string) $this->request->getPost('catatan_guru')),
            'status'       => 'dinilai',
        ]);

        return redirect()->to('/guru/submissions/' . $id)->with('success', 'Nilai dan catatan guru berhasil disimpan.');
    }

    public function exportCsv(): ResponseInterface
    {
        $submissionModel = new SubmissionModel();
        $kelasFilter     = trim((string) $this->request->getGet('kelas'));
        $labFilter       = (int) $this->request->getGet('lab_id');
        $statusFilter    = trim((string) $this->request->getGet('status'));

        $rows = $submissionModel->getFilteredWithDetails(
            $kelasFilter !== '' ? $kelasFilter : null,
            $labFilter > 0 ? $labFilter : null,
            $statusFilter !== '' ? $statusFilter : null
        );

        $slugKelas = $kelasFilter !== '' ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $kelasFilter) : 'semua_kelas';
        $filename  = 'rekap_nilai_aij_' . strtolower($slugKelas) . '_' . date('Ymd_His') . '.csv';

        $handle = fopen('php://temp', 'r+');
        // UTF-8 BOM agar dibuka rapi di Microsoft Excel
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Modul Lab', 'Status', 'Skor', 'Catatan Guru', 'Waktu Kumpul']);

        foreach ($rows as $idx => $r) {
            fputcsv($handle, [
                $idx + 1,
                $this->csvSafe((string) ($r['nis_nip'] ?? '-')),
                $this->csvSafe((string) $r['nama_siswa']),
                $this->csvSafe((string) ($r['kelas'] ?? '-')),
                $this->csvSafe((string) $r['judul_lab']),
                strtoupper((string) $r['status']),
                $r['skor'] !== null ? $r['skor'] : '',
                $this->csvSafe((string) ($r['catatan_guru'] ?? '')),
                $this->csvSafe((string) ($r['submitted_at'] ?? '-')),
            ]);
        }

        rewind($handle);
        $csvContent = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody((string) $csvContent);
    }

    /**
     * Cegah CSV Formula Injection saat file dibuka di Microsoft Excel / Calc.
     */
    private function csvSafe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    public function settings()
    {
        $settingModel = new SettingModel();

        return view('guru/settings', [
            'title'    => 'Pengaturan Sekolah & Ikon - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
            'settings' => $settingModel->getAllSettings(),
        ]);
    }

    public function saveSettings()
    {
        $rules = [
            'app_name'    => 'required|min_length[3]|max_length[100]',
            'school_name' => 'required|min_length[3]|max_length[150]',
            'school_icon' => 'required|max_length[60]',
        ];

        $file = $this->request->getFile('school_logo');
        if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            $rules['school_logo'] = 'uploaded[school_logo]|max_size[school_logo,2048]|ext_in[school_logo,png,jpg,jpeg,webp,ico]|mime_in[school_logo,image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon]|is_image[school_logo]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $settingModel = new SettingModel();
        $iconClean    = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) $this->request->getPost('school_icon'))) ?: 'bi-router-fill';

        $settingModel->setSetting('app_name', trim((string) $this->request->getPost('app_name')));
        $settingModel->setSetting('school_name', trim((string) $this->request->getPost('school_name')));
        $settingModel->setSetting('school_icon', $iconClean);
        $settingModel->setSetting('allow_public_register', $this->request->getPost('allow_public_register') ? '1' : '0');

        if ($this->request->getPost('remove_logo')) {
            $oldLogo = app_setting('school_logo', '');
            if ($oldLogo !== '' && is_file(FCPATH . ltrim($oldLogo, '/'))) {
                @unlink(FCPATH . ltrim($oldLogo, '/'));
            }
            $settingModel->setSetting('school_logo', '');
        } elseif ($file && $file->isValid() && ! $file->hasMoved()) {
            $uploadDir = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'branding';
            if (! is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $oldLogo = app_setting('school_logo', '');
            if ($oldLogo !== '' && is_file(FCPATH . ltrim($oldLogo, '/'))) {
                @unlink(FCPATH . ltrim($oldLogo, '/'));
            }
            $newName = 'logo_' . bin2hex(random_bytes(8)) . '.' . $file->getExtension();
            $file->move($uploadDir, $newName);
            $settingModel->setSetting('school_logo', 'uploads/branding/' . $newName);
        }

        return redirect()->to('/guru/settings')->with('success', 'Pengaturan nama sekolah dan ikon berhasil disimpan.');
    }

    /**
     * @return list<string>
     */
    private function getDistinctKelas(UserModel $userModel): array
    {
        $rows = $userModel->select('kelas')
            ->where('role', 'siswa')
            ->where('kelas IS NOT NULL')
            ->where('kelas !=', '')
            ->groupBy('kelas')
            ->orderBy('kelas', 'ASC')
            ->findAll();

        return array_values(array_map(static fn ($r) => (string) $r['kelas'], $rows));
    }

    private function decodeJson(mixed $raw, mixed $fallback): mixed
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return $fallback;
        }
        $d = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $d : $fallback;
    }
}
