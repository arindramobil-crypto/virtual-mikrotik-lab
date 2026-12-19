<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ClassModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class StudentController extends BaseController
{
    public function index()
    {
        $classModel = new ClassModel();
        $userModel  = new UserModel();

        $classFilter = (int) $this->request->getGet('class_id');
        $search      = trim((string) $this->request->getGet('q'));

        $builder = $userModel->select('users.*, classes.nama_kelas')
            ->join('classes', 'classes.id = users.class_id', 'left')
            ->where('users.role', 'siswa');

        if ($classFilter > 0) {
            $builder->where('users.class_id', $classFilter);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('users.nama', $search)
                ->orLike('users.nis', $search)
                ->orLike('users.nis_nip', $search)
                ->orLike('users.username', $search)
                ->groupEnd();
        }

        $students = $builder->orderBy('classes.nama_kelas', 'ASC')
            ->orderBy('users.nama', 'ASC')
            ->findAll();

        return view('admin/students', [
            'title'         => 'Manajemen Akun Siswa - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
            'students'      => $students,
            'classes'       => $classModel->orderBy('nama_kelas', 'ASC')->findAll(),
            'selectedClass' => $classFilter,
            'search'        => $search,
        ]);
    }

    public function store()
    {
        $nis      = trim((string) $this->request->getPost('nis'));
        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        if ($username === '' && $nis !== '') {
            $username = $nis;
        }
        if ($password === '' && $nis !== '') {
            $password = $nis;
        }

        $dataToValidate = [
            'nama'     => trim((string) $this->request->getPost('nama')),
            'nis'      => $nis,
            'username' => $username,
            'password' => $password,
            'class_id' => (int) $this->request->getPost('class_id'),
        ];

        $rules = [
            'nama'     => 'required|min_length[2]|max_length[150]',
            'nis'      => 'required|min_length[2]|max_length[50]|is_unique[users.nis]',
            'username' => 'required|alpha_dash|min_length[2]|max_length[100]|is_unique[users.username]',
            'password' => 'required|min_length[4]|max_length[100]',
            'class_id' => 'required|is_natural_no_zero',
        ];

        $messages = [
            'nis'      => ['is_unique' => 'NIS sudah terdaftar pada siswa lain.'],
            'username' => ['is_unique' => 'Username sudah digunakan akun lain.'],
        ];

        if (! $this->validateData($dataToValidate, $rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $classModel = new ClassModel();
        $kelasRow   = $classModel->find($dataToValidate['class_id']);
        if (! $kelasRow) {
            return redirect()->back()->withInput()->with('error', 'Kelas yang dipilih tidak valid.');
        }

        $userModel = new UserModel();
        $userModel->insert([
            'nama'         => $dataToValidate['nama'],
            'nis'          => $dataToValidate['nis'],
            'nis_nip'      => $dataToValidate['nis'],
            'username'     => $dataToValidate['username'],
            'password'     => password_hash($dataToValidate['password'], PASSWORD_DEFAULT),
            'role'         => 'siswa',
            'class_id'     => (int) $kelasRow['id'],
            'kelas'        => $kelasRow['nama_kelas'],
            'status_aktif' => 1,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/admin/students')->with('success', "Akun siswa {$dataToValidate['nama']} (username: {$dataToValidate['username']}) berhasil dibuat.");
    }

    public function update(int $id)
    {
        $userModel = new UserModel();
        $siswa     = $userModel->where('id', $id)->where('role', 'siswa')->first();
        if (! $siswa) {
            return redirect()->to('/admin/students')->with('error', 'Data siswa tidak ditemukan.');
        }

        $nis      = trim((string) $this->request->getPost('nis'));
        $username = trim((string) $this->request->getPost('username')) ?: $nis;
        $classId  = (int) $this->request->getPost('class_id');

        $rules = [
            'nama'     => 'required|min_length[2]|max_length[150]',
            'nis'      => "required|min_length[2]|max_length[50]|is_unique[users.nis,id,{$id}]",
            'username' => "required|alpha_dash|min_length[2]|max_length[100]|is_unique[users.username,id,{$id}]",
            'class_id' => 'required|is_natural_no_zero',
        ];

        $dataToValidate = [
            'nama'     => trim((string) $this->request->getPost('nama')),
            'nis'      => $nis,
            'username' => $username,
            'class_id' => $classId,
        ];

        if (! $this->validateData($dataToValidate, $rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $classModel = new ClassModel();
        $kelasRow   = $classModel->find($classId);
        if (! $kelasRow) {
            return redirect()->back()->withInput()->with('error', 'Kelas yang dipilih tidak valid.');
        }

        $updateData = [
            'nama'     => $dataToValidate['nama'],
            'nis'      => $dataToValidate['nis'],
            'nis_nip'  => $dataToValidate['nis'],
            'username' => $dataToValidate['username'],
            'class_id' => (int) $kelasRow['id'],
            'kelas'    => $kelasRow['nama_kelas'],
        ];

        $newPassword = (string) $this->request->getPost('password');
        if ($newPassword !== '') {
            if (strlen($newPassword) < 4) {
                return redirect()->back()->withInput()->with('error', 'Password baru minimal 4 karakter.');
            }
            $updateData['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $userModel->update($id, $updateData);

        return redirect()->to('/admin/students')->with('success', "Data siswa {$dataToValidate['nama']} berhasil diperbarui.");
    }

    public function resetPassword(int $id)
    {
        $userModel = new UserModel();
        $siswa     = $userModel->where('id', $id)->where('role', 'siswa')->first();
        if (! $siswa) {
            return redirect()->to('/admin/students')->with('error', 'Data siswa tidak ditemukan.');
        }

        $defaultPwd = trim((string) ($siswa['nis'] ?: ($siswa['nis_nip'] ?: 'password123')));
        $userModel->update($id, [
            'password' => password_hash($defaultPwd, PASSWORD_DEFAULT),
        ]);

        return redirect()->to('/admin/students')->with('success', "Password siswa {$siswa['nama']} berhasil di-reset ke default ({$defaultPwd}).");
    }

    public function toggleStatus(int $id)
    {
        $userModel = new UserModel();
        $siswa     = $userModel->where('id', $id)->where('role', 'siswa')->first();
        if (! $siswa) {
            return redirect()->to('/admin/students')->with('error', 'Data siswa tidak ditemukan.');
        }

        $newStatus = ! empty($siswa['status_aktif']) ? 0 : 1;
        $userModel->update($id, ['status_aktif' => $newStatus]);

        $label = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->to('/admin/students')->with('success', "Akun siswa {$siswa['nama']} berhasil {$label} (riwayat nilai & lab tetap tersimpan).");
    }

    public function templateCsv(): ResponseInterface
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['nis', 'nama', 'kelas', 'username', 'password']);
        fputcsv($handle, ['2401010', 'Budi Santoso', 'XI TJKT 1', '2401010', '2401010']);
        fputcsv($handle, ['2401011', 'Siti Aminah', 'XI TJKT 2', '', '']);
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="template_import_siswa.csv"')
            ->setBody((string) $content);
    }

    public function importCsv()
    {
        $file = $this->request->getFile('csv_file');
        if (! $file || ! $file->isValid()) {
            return redirect()->to('/admin/students')->with('error', 'Silakan pilih file CSV yang valid.');
        }

        $ext = strtolower((string) $file->getExtension());
        if (! in_array($ext, ['csv', 'txt'], true)) {
            return redirect()->to('/admin/students')->with('error', 'File harus berformat .csv.');
        }

        $path = $file->getTempName();
        $raw  = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return redirect()->to('/admin/students')->with('error', 'File CSV kosong.');
        }

        // Hapus UTF-8 BOM jika ada
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

        // Deteksi delimiter (koma atau titik koma)
        $firstLine = strtok($raw, "\r\n");
        $delimiter = (substr_count((string) $firstLine, ';') > substr_count((string) $firstLine, ',')) ? ';' : ',';

        $lines = preg_split('/\r\n|\r|\n/', trim($raw));
        if (! is_array($lines) || count($lines) < 2) {
            return redirect()->to('/admin/students')->with('error', 'CSV harus memiliki baris header dan minimal 1 baris data.');
        }

        $header = array_map(static fn ($h) => strtolower(trim((string) $h)), str_getcsv($lines[0], $delimiter));
        $idxNis = array_search('nis', $header, true);
        $idxNam = array_search('nama', $header, true);
        $idxKls = array_search('kelas', $header, true);
        $idxUsr = array_search('username', $header, true);
        $idxPwd = array_search('password', $header, true);

        if ($idxNis === false || $idxNam === false || $idxKls === false) {
            return redirect()->to('/admin/students')->with('error', 'Header CSV wajib memuat kolom: nis,nama,kelas,username,password.');
        }

        $classModel = new ClassModel();
        $userModel  = new UserModel();

        $classMap = [];
        foreach ($classModel->findAll() as $c) {
            $classMap[strtoupper(trim($c['nama_kelas']))] = $c;
        }

        $existingNis = [];
        $existingUsr = [];
        foreach ($userModel->select('nis, username')->findAll() as $u) {
            if (! empty($u['nis'])) {
                $existingNis[strtolower((string) $u['nis'])] = true;
            }
            $existingUsr[strtolower((string) $u['username'])] = true;
        }

        $successCount = 0;
        $failedRows   = [];
        $now          = date('Y-m-d H:i:s');

        for ($i = 1; $i < count($lines); $i++) {
            $lineStr = trim($lines[$i]);
            if ($lineStr === '') {
                continue;
            }
            $cols   = str_getcsv($lineStr, $delimiter);
            $rowNum = $i + 1;

            $nis      = trim((string) ($cols[$idxNis] ?? ''));
            $nama     = trim((string) ($cols[$idxNam] ?? ''));
            $kelasStr = trim((string) ($cols[$idxKls] ?? ''));
            $username = $idxUsr !== false ? trim((string) ($cols[$idxUsr] ?? '')) : '';
            $password = $idxPwd !== false ? trim((string) ($cols[$idxPwd] ?? '')) : '';

            if ($username === '') {
                $username = $nis;
            }
            if ($password === '') {
                $password = $nis;
            }

            if ($nis === '' || $nama === '') {
                $failedRows[] = "Baris {$rowNum}: NIS dan Nama wajib diisi.";
                continue;
            }
            if (isset($existingNis[strtolower($nis)])) {
                $failedRows[] = "Baris {$rowNum} ({$nama}): NIS '{$nis}' sudah terdaftar (duplikat).";
                continue;
            }
            if (! preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
                $failedRows[] = "Baris {$rowNum} ({$nama}): Username '{$username}' hanya boleh huruf, angka, _ atau -.";
                continue;
            }
            if (isset($existingUsr[strtolower($username)])) {
                $failedRows[] = "Baris {$rowNum} ({$nama}): Username '{$username}' sudah terdaftar (duplikat).";
                continue;
            }

            $kKey = strtoupper($kelasStr);
            if ($kKey === '' || ! isset($classMap[$kKey])) {
                $failedRows[] = "Baris {$rowNum} ({$nama}): Kelas '{$kelasStr}' tidak ditemukan di daftar Kelas.";
                continue;
            }

            $kelasRow = $classMap[$kKey];
            $userModel->insert([
                'nama'         => $nama,
                'nis'          => $nis,
                'nis_nip'      => $nis,
                'username'     => $username,
                'password'     => password_hash($password, PASSWORD_DEFAULT),
                'role'         => 'siswa',
                'class_id'     => (int) $kelasRow['id'],
                'kelas'        => $kelasRow['nama_kelas'],
                'status_aktif' => 1,
                'created_at'   => $now,
            ]);

            $existingNis[strtolower($nis)]      = true;
            $existingUsr[strtolower($username)] = true;
            $successCount++;
        }

        return redirect()->to('/admin/students')->with('import_summary', [
            'success_count' => $successCount,
            'failed_count'  => count($failedRows),
            'failed_rows'   => $failedRows,
        ]);
    }
}
