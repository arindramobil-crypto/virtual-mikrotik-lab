<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-building text-primary me-2"></i>Manajemen Kelas</h3>
        <p class="text-muted mb-0">Kelola daftar kelas, pantau jumlah siswa terdaftar, dan jumlah jobsheet aktif per kelas.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= site_url('admin/students') ?>" class="btn btn-outline-primary">
            <i class="bi bi-people me-1"></i>Kelola Siswa
        </a>
        <button type="button" class="btn btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#addClassModal">
            <i class="bi bi-plus-lg me-1"></i>Tambah Kelas
        </button>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;">#</th>
                    <th>Nama Kelas</th>
                    <th>Jurusan</th>
                    <th>Tahun Ajaran</th>
                    <th class="text-center">Jumlah Siswa</th>
                    <th class="text-center">Jobsheet Aktif</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($classes)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada data kelas. Klik "Tambah Kelas" untuk menambahkan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($classes as $idx => $c): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td class="fw-bold"><?= esc($c['nama_kelas']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= esc($c['jurusan']) ?></span></td>
                            <td><?= esc($c['tahun_ajaran']) ?></td>
                            <td class="text-center">
                                <a href="<?= site_url('admin/students?class_id=' . $c['id']) ?>" class="badge bg-primary text-decoration-none fs-6">
                                    <?= (int) $c['total_siswa'] ?> Siswa
                                </a>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-info text-dark fs-6"><?= (int) $c['total_lab_aktif'] ?> Lab</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-class"
                                    data-id="<?= (int) $c['id'] ?>"
                                    data-nama="<?= esc($c['nama_kelas'], 'attr') ?>"
                                    data-jurusan="<?= esc($c['jurusan'], 'attr') ?>"
                                    data-tahun="<?= esc($c['tahun_ajaran'], 'attr') ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editClassModal">
                                    <i class="bi bi-pencil-square me-1"></i>Edit
                                </button>
                                <form action="<?= site_url('admin/classes/' . $c['id'] . '/delete') ?>" method="post" class="d-inline m-0" onsubmit="return confirm('Yakin ingin menghapus kelas <?= esc($c['nama_kelas'], 'js') ?>?');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Kelas">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Kelas -->
<div class="modal fade" id="addClassModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= site_url('admin/classes') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Tambah Kelas Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Nama Kelas</label>
                    <input type="text" name="nama_kelas" class="form-control" placeholder="Contoh: XI TJKT 3" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Jurusan</label>
                    <input type="text" name="jurusan" class="form-control" value="TJKT" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Tahun Ajaran</label>
                    <input type="text" name="tahun_ajaran" class="form-control" value="2026/2027" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Kelas</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Kelas -->
<div class="modal fade" id="editClassModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="editClassForm" action="" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Kelas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Nama Kelas</label>
                    <input type="text" id="editNamaKelas" name="nama_kelas" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Jurusan</label>
                    <input type="text" id="editJurusan" name="jurusan" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Tahun Ajaran</label>
                    <input type="text" id="editTahun" name="tahun_ajaran" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    const classBaseUrl = <?= json_encode(site_url('admin/classes/')) ?>;
    document.querySelectorAll('.btn-edit-class').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('editClassForm').action = classBaseUrl + btn.dataset.id + '/update';
            document.getElementById('editNamaKelas').value = btn.dataset.nama || '';
            document.getElementById('editJurusan').value = btn.dataset.jurusan || '';
            document.getElementById('editTahun').value = btn.dataset.tahun || '';
        });
    });
</script>
<?= $this->endSection() ?>
