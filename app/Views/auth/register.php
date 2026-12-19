<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
    .auth-wrapper {
        min-height: calc(100vh - 57px);
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0369a1 100%);
    }
    .auth-card {
        max-width: 520px;
        width: 100%;
        border-radius: 1rem;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="auth-wrapper d-flex align-items-center justify-content-center p-3">
    <div class="card auth-card shadow-lg">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center bg-info bg-opacity-10 text-info rounded-circle mb-2" style="width: 56px; height: 56px;">
                    <?= app_brand_icon('fs-2 text-info', 36) ?>
                </div>
                <h4 class="fw-bold mb-1">Registrasi Akun Siswa</h4>
                <p class="text-muted small mb-0"><?= esc(app_setting('app_name', 'Virtual MikroTik Lab')) ?> &bull; <?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?></p>
            </div>

            <?= $this->include('partials/alerts') ?>

            <form action="<?= site_url('register') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="nama" class="form-label fw-medium">Nama Lengkap</label>
                    <input type="text" class="form-control" id="nama" name="nama" value="<?= esc(old('nama')) ?>" placeholder="Contoh: Ahmad Fauzi" required>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="nis_nip" class="form-label fw-medium">NIS</label>
                        <input type="text" class="form-control" id="nis_nip" name="nis_nip" value="<?= esc(old('nis_nip')) ?>" placeholder="Contoh: 2401002" required>
                    </div>
                    <div class="col-md-6">
                        <label for="kelas" class="form-label fw-medium">Kelas</label>
                        <select class="form-select" id="kelas" name="kelas" required>
                            <option value="">-- Pilih Kelas --</option>
                            <?php
                            $daftarKelas = ['XI TJKT 1', 'XI TJKT 2', 'XI TJKT 3', 'XII TJKT 1', 'XII TJKT 2', 'XII TJKT 3'];
                            $oldKelas    = old('kelas');
                            foreach ($daftarKelas as $kls):
                            ?>
                                <option value="<?= esc($kls) ?>" <?= $oldKelas === $kls ? 'selected' : '' ?>><?= esc($kls) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="username" class="form-label fw-medium">Username</label>
                    <input type="text" class="form-control" id="username" name="username" value="<?= esc(old('username')) ?>" placeholder="Huruf, angka, _ atau -" required>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="password" class="form-label fw-medium">Password</label>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Min. 6 karakter" required>
                    </div>
                    <div class="col-md-6">
                        <label for="password_confirm" class="form-label fw-medium">Konfirmasi Password</label>
                        <input type="password" class="form-control" id="password_confirm" name="password_confirm" placeholder="Ulangi password" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i>Daftar Sebagai Siswa
                </button>
            </form>

            <div class="text-center mt-4">
                <span class="text-muted small">Sudah memiliki akun?</span>
                <a href="<?= site_url('login') ?>" class="text-decoration-none fw-semibold small ms-1">Login di sini</a>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
