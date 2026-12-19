<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Memastikan pengguna sudah login DAN akunnya masih valid/aktif di database
 * pada setiap request. Role, kelas, dan nama disegarkan dari database sehingga
 * penonaktifan akun atau pemindahan kelas langsung berlaku tanpa login ulang.
 */
class AuthFilter implements FilterInterface
{
    private const SESSION_KEYS = ['isLoggedIn', 'user_id', 'nama', 'nis_nip', 'username', 'role', 'class_id', 'kelas'];

    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session()->get('isLoggedIn')) {
            return $this->deny($request, 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        }

        $user = (new UserModel())->find((int) session()->get('user_id'));

        if (! $user) {
            session()->remove(self::SESSION_KEYS);

            return $this->deny($request, 'Sesi tidak valid. Silakan login kembali.');
        }

        if (array_key_exists('status_aktif', $user) && $user['status_aktif'] !== null && (int) $user['status_aktif'] === 0) {
            session()->remove(self::SESSION_KEYS);

            return $this->deny($request, 'Akun Anda sedang dinonaktifkan oleh Guru/Admin.');
        }

        session()->set([
            'nama'     => $user['nama'],
            'role'     => $user['role'],
            'class_id' => ! empty($user['class_id']) ? (int) $user['class_id'] : null,
            'kelas'    => $user['kelas'],
        ]);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function deny(RequestInterface $request, string $message)
    {
        $path   = '/' . ltrim($request->getUri()->getPath(), '/');
        $isJson = ($request instanceof \CodeIgniter\HTTP\IncomingRequest && $request->isAJAX())
            || preg_match('#(^|/)api/#', $path) === 1
            || str_ends_with($path, '-ajax');

        if ($isJson) {
            return service('response')->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => $message,
            ]);
        }

        return redirect()->to('/login')->with('error', $message);
    }
}
