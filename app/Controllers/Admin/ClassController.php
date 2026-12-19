<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ClassModel;
use App\Models\UserModel;

class ClassController extends BaseController
{
    public function index()
    {
        $classModel = new ClassModel();

        return view('admin/classes', [
            'title'   => 'Manajemen Kelas - ' . app_setting('app_name', 'Virtual MikroTik Lab'),
            'classes' => $classModel->getAllWithStats(),
        ]);
    }

    public function store()
    {
        $rules = [
            'nama_kelas'   => 'required|min_length[2]|max_length[100]|is_unique[classes.nama_kelas]',
            'jurusan'      => 'required|max_length[100]',
            'tahun_ajaran' => 'required|max_length[20]',
        ];

        $messages = [
            'nama_kelas' => [
                'is_unique' => 'Nama kelas sudah terdaftar.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $classModel = new ClassModel();
        $classModel->insert([
            'nama_kelas'   => trim((string) $this->request->getPost('nama_kelas')),
            'jurusan'      => trim((string) $this->request->getPost('jurusan')),
            'tahun_ajaran' => trim((string) $this->request->getPost('tahun_ajaran')),
            'created_at'   => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/admin/classes')->with('success', 'Kelas baru berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $classModel = new ClassModel();
        $kelas      = $classModel->find($id);
        if (! $kelas) {
            return redirect()->to('/admin/classes')->with('error', 'Data kelas tidak ditemukan.');
        }

        $rules = [
            'nama_kelas'   => "required|min_length[2]|max_length[100]|is_unique[classes.nama_kelas,id,{$id}]",
            'jurusan'      => 'required|max_length[100]',
            'tahun_ajaran' => 'required|max_length[20]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $newName = trim((string) $this->request->getPost('nama_kelas'));
        $classModel->update($id, [
            'nama_kelas'   => $newName,
            'jurusan'      => trim((string) $this->request->getPost('jurusan')),
            'tahun_ajaran' => trim((string) $this->request->getPost('tahun_ajaran')),
        ]);

        // Sinkronkan nama kelas string pada tabel users
        $userModel = new UserModel();
        $userModel->where('class_id', $id)->set(['kelas' => $newName])->update();

        return redirect()->to('/admin/classes')->with('success', 'Data kelas berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $classModel = new ClassModel();
        $kelas      = $classModel->find($id);
        if (! $kelas) {
            return redirect()->to('/admin/classes')->with('error', 'Data kelas tidak ditemukan.');
        }

        $classModel->delete($id);

        return redirect()->to('/admin/classes')->with('success', 'Kelas berhasil dihapus. Akun siswa di kelas tersebut tetap aman (tanpa kelas).');
    }
}
