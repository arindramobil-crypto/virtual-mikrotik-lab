<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-people-fill text-primary me-2"></i>Manajemen Akun Siswa</h3>
        <p class="text-muted mb-0">Tambah manual, import massal CSV, reset password ke NIS, atau nonaktifkan akun siswa.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= site_url('admin/students/template-csv') ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center">
            <i class="bi bi-download me-1"></i>Template CSV
        </a>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importCsvModal">
            <i class="bi bi-file-earmark-arrow-up me-1"></i>Import Akun CSV
        </button>
        <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addStudentModal">
            <i class="bi bi-person-plus-fill me-1"></i>Tambah Siswa
        </button>
    </div>
</div>

<?php $summary = session()->getFlashdata('import_summary'); ?>
<?php if (is_array($summary)): ?>
    <div class="alert <?= $summary['failed_count'] > 0 ? 'alert-warning' : 'alert-success' ?> alert-dismissible fade show">
        <div class="fw-bold mb-1">
            <i class="bi bi-clipboard-data me-1"></i>Hasil Import CSV:
            <span class="text-success"><?= (int) $summary['success_count'] ?> Berhasil</span> &bull;
            <span class="text-danger"><?= (int) $summary['failed_count'] ?> Gagal</span>
        </div>
        <?php if (! empty($summary['failed_rows'])): ?>
            <ul class="small mb-0 ps-3">
                <?php foreach ($summary['failed_rows'] as $rowErr): ?>
                    <li><?= esc($rowErr) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" action="<?= site_url('admin/students') ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Filter Kelas</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">Semua Kelas</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) $selectedClass === (int) $c['id'] ? 'selected' : '' ?>><?= esc($c['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">Cari Nama / NIS / Username</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= esc($search) ?>" placeholder="Ketik nama, NIS, atau username...">
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-search me-1"></i>Cari</button>
                <a href="<?= site_url('admin/students') ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>NIS</th>
                    <th>Nama Lengkap</th>
                    <th>Username</th>
                    <th>Kelas</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Tidak ada akun siswa yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($students as $idx => $s): ?>
                        <?php $isActive = ! empty($s['status_aktif']); ?>
                        <tr class="<?= $isActive ? '' : 'table-secondary text-muted' ?>">
                            <td><?= $idx + 1 ?></td>
                            <td><code><?= esc($s['nis'] ?: ($s['nis_nip'] ?? '-')) ?></code></td>
                            <td class="fw-semibold"><?= esc($s['nama']) ?></td>
                            <td><code><?= esc($s['username']) ?></code></td>
                            <td><span class="badge bg-light text-dark border"><?= esc($s['nama_kelas'] ?: ($s['kelas'] ?? 'Tanpa Kelas')) ?></span></td>
                            <td>
                                <span class="badge <?= $isActive ? 'bg-success' : 'bg-secondary' ?>">
                                    <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-student"
                                    data-id="<?= (int) $s['id'] ?>"
                                    data-nama="<?= esc($s['nama'], 'attr') ?>"
                                    data-nis="<?= esc($s['nis'] ?: ($s['nis_nip'] ?? ''), 'attr') ?>"
                                    data-username="<?= esc($s['username'], 'attr') ?>"
                                    data-class-id="<?= (int) ($s['class_id'] ?? 0) ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editStudentModal"
                                    title="Edit Siswa">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <form action="<?= site_url('admin/students/' . $s['id'] . '/reset-password') ?>" method="post" class="d-inline m-0" onsubmit="return confirm('Reset password <?= esc($s['nama'], 'js') ?> kembali ke default (NIS)?');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Reset Password ke NIS">
                                        <i class="bi bi-key-fill"></i>
                                    </button>
                                </form>
                                <form action="<?= site_url('admin/students/' . $s['id'] . '/toggle-status') ?>" method="post" class="d-inline m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-danger' : 'btn-outline-success' ?>" title="<?= $isActive ? 'Nonaktifkan Akun' : 'Aktifkan Akun' ?>">
                                        <i class="bi <?= $isActive ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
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

<!-- Modal Tambah Siswa -->
<div class="modal fade" id="addStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= site_url('admin/students') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Tambah Akun Siswa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Nama Lengkap</label>
                    <input type="text" name="nama" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-medium">NIS</label>
                        <input type="text" name="nis" id="addNis" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-medium">Kelas</label>
                        <select name="class_id" class="form-select" required>
                            <option value="">-- Pilih Kelas --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= esc($c['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Username <span class="text-muted small">(kosongkan = otomatis sama dengan NIS)</span></label>
                    <input type="text" name="username" class="form-control" placeholder="Otomatis dari NIS">
                </div>
                <div class="mb-2">
                    <label class="form-label fw-medium">Password Awal <span class="text-muted small">(kosongkan = default sama dengan NIS)</span></label>
                    <input type="text" name="password" class="form-control" placeholder="Default sama dengan NIS">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Buat Akun Siswa</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Siswa -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="editStudentForm" action="" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Akun Siswa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Nama Lengkap</label>
                    <input type="text" id="editStdNama" name="nama" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-medium">NIS</label>
                        <input type="text" id="editStdNis" name="nis" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-medium">Kelas</label>
                        <select id="editStdClass" name="class_id" class="form-select" required>
                            <option value="">-- Pilih Kelas --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= esc($c['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Username</label>
                    <input type="text" id="editStdUsername" name="username" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-medium">Password Baru <span class="text-muted small">(opsional)</span></label>
                    <input type="password" name="password" class="form-control" placeholder="Biarkan kosong jika tidak diubah">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import CSV -->
<div class="modal fade" id="importCsvModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= site_url('admin/students/import-csv') ?>" method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Import Akun Siswa (CSV)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    Unggah file CSV dengan header kolom: <code>nis,nama,kelas,username,password</code>.<br>
                    Jika <code>username</code> atau <code>password</code> dikosongkan, otomatis diisi dengan <strong>NIS</strong>.
                </p>
                <div class="mb-3">
                    <label class="form-label fw-medium">Pilih File CSV</label>
                    <input type="file" name="csv_file" class="form-control" accept=".csv,.txt" required>
                </div>
                <a href="<?= site_url('admin/students/template-csv') ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-download me-1"></i>Download Template CSV
                </a>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success fw-semibold">Mulai Import</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    const stdBaseUrl = <?= json_encode(site_url('admin/students/')) ?>;
    document.querySelectorAll('.btn-edit-student').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('editStudentForm').action = stdBaseUrl + btn.dataset.id + '/update';
            document.getElementById('editStdNama').value = btn.dataset.nama || '';
            document.getElementById('editStdNis').value = btn.dataset.nis || '';
            document.getElementById('editStdUsername').value = btn.dataset.username || '';
            document.getElementById('editStdClass').value = btn.dataset.classId || '';
        });
    });
</script>
<?= $this->endSection() ?>
