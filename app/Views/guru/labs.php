<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">Kelola Jobsheet / Lab AIJ</h3>
        <p class="text-muted mb-0">Tambah, edit, aktifkan/nonaktifkan, atau hapus modul praktikum Virtual MikroTik.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addLabModal">
        <i class="bi bi-plus-lg me-1"></i>Tambah Jobsheet Baru
    </button>
</div>

<div class="row g-3">
    <?php if (empty($labs)): ?>
        <div class="col-12">
            <div class="alert alert-info">Belum ada jobsheet / lab tersedia. Klik "Tambah Jobsheet Baru" untuk membuat modul pertama.</div>
        </div>
    <?php else: ?>
        <?php foreach ($labs as $lab): ?>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h5 class="card-title fw-bold mb-0"><?= esc($lab['judul']) ?></h5>
                            <span class="badge <?= $lab['status_aktif'] ? 'bg-success' : 'bg-secondary' ?>">
                                <?= $lab['status_aktif'] ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </div>
                        <p class="card-text text-muted small flex-grow-1"><?= nl2br(esc($lab['deskripsi'])) ?></p>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3 border-top">
                            <span class="small text-muted">ID Lab: #<?= (int) $lab['id'] ?></span>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-lab"
                                    data-id="<?= (int) $lab['id'] ?>"
                                    data-judul="<?= esc($lab['judul'], 'attr') ?>"
                                    data-deskripsi="<?= esc($lab['deskripsi'], 'attr') ?>"
                                    data-topologi="<?= esc($lab['topologi_json'] ?? '{}', 'attr') ?>"
                                    data-aktif="<?= (int) $lab['status_aktif'] ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editLabModal">
                                    <i class="bi bi-pencil-square me-1"></i>Edit
                                </button>
                                <form action="<?= site_url('guru/labs/' . $lab['id'] . '/toggle') ?>" method="post" class="m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm <?= $lab['status_aktif'] ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                        <i class="bi bi-power me-1"></i><?= $lab['status_aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                                <form action="<?= site_url('guru/labs/' . $lab['id'] . '/delete') ?>" method="post" class="m-0" onsubmit="return confirm('Yakin ingin menghapus jobsheet ini? Data konfigurasi & submission terkait juga akan terhapus.');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Lab">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal Tambah Lab -->
<div class="modal fade" id="addLabModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="<?= site_url('guru/labs') ?>" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-diagram-3 me-2"></i>Tambah Jobsheet / Lab Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Judul Jobsheet / Lab</label>
                    <input type="text" name="judul" class="form-control" value="<?= esc(old('judul')) ?>" placeholder="Contoh: Lab 1 - Konfigurasi Dasar Router, DHCP Server, NAT & Limit Bandwidth" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Deskripsi / Instruksi Praktikum</label>
                    <textarea name="deskripsi" rows="4" class="form-control" placeholder="Tuliskan tujuan dan langkah-langkah konfigurasi yang harus dikerjakan siswa..." required><?= esc(old('deskripsi')) ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Topologi JSON (Opsional)</label>
                    <textarea name="topologi_json" rows="4" class="form-control code-editor"><?= esc(old('topologi_json', "{\n  \"nodes\": [],\n  \"links\": []\n}")) ?></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="status_aktif" name="status_aktif" value="1" checked>
                    <label class="form-check-label" for="status_aktif">Aktifkan modul ini agar tampil di dashboard siswa</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Jobsheet</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Lab -->
<div class="modal fade" id="editLabModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form id="editLabForm" action="" method="post" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Jobsheet / Lab</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Judul Jobsheet / Lab</label>
                    <input type="text" id="editJudul" name="judul" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Deskripsi / Instruksi Praktikum</label>
                    <textarea id="editDeskripsi" name="deskripsi" rows="4" class="form-control" required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Topologi JSON</label>
                    <textarea id="editTopologi" name="topologi_json" rows="4" class="form-control code-editor"></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="editAktif" name="status_aktif" value="1">
                    <label class="form-check-label" for="editAktif">Status Aktif</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    const editBaseUrl = <?= json_encode(site_url('guru/labs/')) ?>;
    document.querySelectorAll('.btn-edit-lab').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('editLabForm').action = editBaseUrl + btn.dataset.id + '/update';
            document.getElementById('editJudul').value = btn.dataset.judul || '';
            document.getElementById('editDeskripsi').value = btn.dataset.deskripsi || '';
            document.getElementById('editTopologi').value = btn.dataset.topologi || '{}';
            document.getElementById('editAktif').checked = btn.dataset.aktif === '1';
        });
    });
</script>
<?= $this->endSection() ?>
