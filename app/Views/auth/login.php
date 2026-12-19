<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
    .auth-wrapper {
        min-height: calc(100vh - 57px);
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0369a1 100%);
    }
    .auth-card {
        max-width: 440px;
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
                <div class="d-inline-flex align-items-center justify-content-center bg-info bg-opacity-10 text-info rounded-circle mb-3" style="width: 64px; height: 64px;">
                    <?= app_brand_icon('fs-1 text-info', 42) ?>
                </div>
                <h4 class="fw-bold mb-1"><?= esc(app_setting('app_name', 'Virtual MikroTik Lab')) ?></h4>
                <p class="text-muted small mb-0"><?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?></p>
            </div>

            <?= $this->include('partials/alerts') ?>

            <form action="<?= site_url('login') ?>" method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="username" class="form-label fw-medium">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username" value="<?= esc(old('username')) ?>" placeholder="Masukkan username" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-medium">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" title="Lihat/Sembunyikan Password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Lab
                </button>
            </form>

            <?php if (app_setting('allow_public_register', '0') === '1'): ?>
                <div class="text-center mt-4">
                    <span class="text-muted small">Belum punya akun siswa?</span>
                    <a href="<?= site_url('register') ?>" class="text-decoration-none fw-semibold small ms-1">Daftar Sekarang</a>
                </div>
            <?php else: ?>
                <div class="text-center mt-3">
                    <span class="text-muted small"><i class="bi bi-shield-lock me-1"></i>Akun siswa dikelola langsung oleh Guru/Admin.</span>
                </div>
            <?php endif; ?>

            <hr class="my-4">
            <div class="bg-light rounded-3 p-3 small">
                <div class="fw-semibold text-secondary mb-1"><i class="bi bi-info-circle me-1"></i>Akun Demo:</div>
                <div class="d-flex justify-content-between">
                    <span>Guru / Admin:</span>
                    <code>guru / password123</code>
                </div>
                <div class="d-flex justify-content-between mt-1">
                    <span>Siswa (XI TJKT 1):</span>
                    <code>siswa1 / password123</code>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    document.getElementById('togglePassword')?.addEventListener('click', function () {
        const pwd = document.getElementById('password');
        const icon = this.querySelector('i');
        if (pwd.type === 'password') {
            pwd.type = 'text';
            icon.classList.replace('bi-eye', 'bi-eye-slash');
        } else {
            pwd.type = 'password';
            icon.classList.replace('bi-eye-slash', 'bi-eye');
        }
    });
</script>
<?= $this->endSection() ?>
