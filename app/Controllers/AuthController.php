<?php

namespace App\Controllers;

use App\Models\ClassModel;
use App\Models\UserModel;

class AuthController extends BaseController
{
    /** Batas percobaan login: per IP+username dan per IP (token bucket / menit). */
    private const LOGIN_MAX_PER_USER = 5;
    private const LOGIN_MAX_PER_IP   = 20;

    public function login()
    {
        return view('auth/login', [
            'title' => 'Login - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
        ]);
    }

    public function attemptLogin()
    {
        // Tidak memakai min_length pada password: password siswa buatan guru boleh pendek (min. 4).
        $rules = [
            'username' => 'required|max_length[100]',
            'password' => 'required|max_length[255]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        // Pembatasan percobaan login (anti brute-force)
        $throttler = service('throttler');
        $ip        = (string) $this->request->getIPAddress();
        $keyUser   = 'login_u_' . md5($ip . '|' . strtolower($username));
        $keyIp     = 'login_ip_' . md5($ip);

        if ($throttler->check($keyIp, self::LOGIN_MAX_PER_IP, MINUTE) === false
            || $throttler->check($keyUser, self::LOGIN_MAX_PER_USER, MINUTE) === false) {
            $wait = max(1, (int) $throttler->getTokenTime());

            return redirect()->back()->withInput()->with('error', "Terlalu banyak percobaan login. Coba lagi dalam {$wait} detik.");
        }

        $userModel = new UserModel();
        $user      = $userModel->findByUsername($username);

        if (! $user || ! password_verify($password, $user['password'])) {
            return redirect()->back()->withInput()->with('error', 'Username atau password salah.');
        }

        if (isset($user['status_aktif']) && (int) $user['status_aktif'] !== 1) {
            return redirect()->back()->withInput()->with('error', 'Akun Anda sedang dinonaktifkan oleh Guru/Admin.');
        }

        session()->regenerate();
        session()->set([
            'isLoggedIn' => true,
            'user_id'    => (int) $user['id'],
            'nama'       => $user['nama'],
            'nis_nip'    => $user['nis'] ?: $user['nis_nip'],
            'username'   => $user['username'],
            'role'       => $user['role'],
            'class_id'   => ! empty($user['class_id']) ? (int) $user['class_id'] : null,
            'kelas'      => $user['kelas'],
        ]);

        if ($user['role'] === 'admin') {
            return redirect()->to('/guru/dashboard')->with('success', 'Selamat datang, ' . $user['nama'] . '!');
        }

        return redirect()->to('/siswa/dashboard')->with('success', 'Selamat datang, ' . $user['nama'] . '!');
    }

    public function register()
    {
        if (app_setting('allow_public_register', '0') !== '1') {
            return redirect()->to('/login')->with('error', 'Pendaftaran mandiri sedang dinonaktifkan. Hubungi Guru/Admin untuk mendapatkan akun.');
        }

        return view('auth/register', [
            'title'   => 'Register Siswa - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
            'classes' => (new ClassModel())->orderBy('nama_kelas', 'ASC')->findAll(),
        ]);
    }

    public function attemptRegister()
    {
        if (app_setting('allow_public_register', '0') !== '1') {
            return redirect()->to('/login')->with('error', 'Pendaftaran mandiri sedang dinonaktifkan.');
        }

        $rules = [
            'nama'             => 'required|min_length[3]|max_length[150]',
            'nis_nip'          => 'required|min_length[3]|max_length[50]|is_unique[users.nis]',
            'class_id'         => 'required|is_natural_no_zero',
            'username'         => 'required|alpha_dash|min_length[3]|max_length[100]|is_unique[users.username]',
            'password'         => 'required|min_length[6]|max_length[100]',
            'password_confirm' => 'required|matches[password]',
        ];

        $messages = [
            'nis_nip' => [
                'is_unique' => 'NIS sudah terdaftar. Hubungi Guru jika ini keliru.',
            ],
            'username' => [
                'is_unique'  => 'Username sudah terdaftar, silakan gunakan username lain.',
                'alpha_dash' => 'Username hanya boleh berisi huruf, angka, garis bawah (_), atau tanda hubung (-).',
            ],
            'password_confirm' => [
                'matches' => 'Konfirmasi password tidak cocok dengan password.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $kelas = (new ClassModel())->find((int) $this->request->getPost('class_id'));
        if (! $kelas) {
            return redirect()->back()->withInput()->with('error', 'Kelas yang dipilih tidak valid.');
        }

        $nis = trim((string) $this->request->getPost('nis_nip'));

        (new UserModel())->insert([
            'nama'         => trim((string) $this->request->getPost('nama')),
            'nis'          => $nis,
            'nis_nip'      => $nis,
            'class_id'     => (int) $kelas['id'],
            'kelas'        => $kelas['nama_kelas'],
            'username'     => trim((string) $this->request->getPost('username')),
            'password'     => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
            'role'         => 'siswa',
            'status_aktif' => 1,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/login')->with('success', 'Registrasi berhasil! Silakan login menggunakan akun siswa Anda.');
    }

    public function logout()
    {
        session()->remove(['isLoggedIn', 'user_id', 'nama', 'nis_nip', 'username', 'role', 'class_id', 'kelas']);
        session()->regenerate(true);

        return redirect()->to('/login')->with('success', 'Anda telah berhasil keluar.');
    }
}
