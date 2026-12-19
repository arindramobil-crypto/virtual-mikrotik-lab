<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login')->with('error', 'Silakan login terlebih dahulu.');
        }

        $userRole     = (string) session()->get('role');
        $allowedRoles = is_array($arguments) ? $arguments : [];

        if (! empty($allowedRoles) && ! in_array($userRole, $allowedRoles, true)) {
            $redirectPath = $userRole === 'admin' ? '/guru/dashboard' : '/siswa/dashboard';

            return redirect()->to($redirectPath)->with('error', 'Akses ditolak. Anda tidak memiliki izin untuk membuka halaman tersebut.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
