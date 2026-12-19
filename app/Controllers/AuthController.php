<?php

namespace App\Controllers;

use App\Models\UserModel;

class AuthController extends BaseController
{
    public function login()
    {
        return view('auth/login', [
            'title' => 'Login - Virtual MikroTik Lab (AIJ SMKN 1 Kemlagi)',
        ]);
    }

    public function attemptLogin()
    {
        $rules = [
            'username' => 'required|min_length[3]|max_length[100]',
            'password' => 'required|min_length[6]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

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
            'title' => 'Register Siswa - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
        ]);
    }

    public function attemptRegister()
    {
        if (app_setting('allow_public_register', '0') !== '1') {
            return redirect()->to('/login')->with('error', 'Pendaftaran mandiri sedang dinonaktifkan.');
        }
        $rules = [
            'nama'             => 'required|min_length[3]|max_length[150]',
            'nis_nip'          => 'required|min_length[3]|max_length[50]',
            'kelas'            => 'required|max_length[50]',
            'username'         => 'required|alpha_dash|min_length[3]|max_length[100]|is_unique[users.username]',
            'password'         => 'required|min_length[6]|max_length[100]',
            'password_confirm' => 'required|matches[password]',
        ];

        $messages = [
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

        $userModel = new UserModel();
        $userModel->insert([
            'nama'       => trim((string) $this->request->getPost('nama')),
            'nis_nip'    => trim((string) $this->request->getPost('nis_nip')),
            'kelas'      => trim((string) $this->request->getPost('kelas')),
            'username'   => trim((string) $this->request->getPost('username')),
            'password'   => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
            'role'       => 'siswa', // Role default siswa
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/login')->with('success', 'Registrasi berhasil! Silakan login menggunakan akun siswa Anda.');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->to('/login')->with('success', 'Anda telah berhasil logout.');
    }
}
