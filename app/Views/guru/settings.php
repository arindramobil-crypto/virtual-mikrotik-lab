<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$presetIcons = [
    'bi-router-fill'       => 'Router',
    'bi-hdd-network-fill'  => 'Jaringan',
    'bi-diagram-3-fill'    => 'Topologi',
    'bi-mortarboard-fill'  => 'Sekolah',
    'bi-building-fill'     => 'Gedung',
    'bi-cpu-fill'          => 'Teknologi',
    'bi-globe2'            => 'Internet',
    'bi-shield-lock-fill'  => 'Firewall',
    'bi-pc-display'        => 'Komputer',
    'bi-terminal-fill'     => 'Terminal',
];
$currentIcon = old('school_icon', $settings['school_icon'] ?? 'bi-router-fill');
$currentLogo = $settings['school_logo'] ?? '';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-gear-fill text-primary me-2"></i>Pengaturan Sekolah &amp; Ikon</h3>
        <p class="text-muted mb-0">Ubah nama aplikasi, nama sekolah/jurusan, ikon bawaan, atau upload logo sekolah custom.</p>
    </div>
    <a href="<?= site_url('guru/dashboard') ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body p-4">
                <form action="<?= site_url('guru/settings') ?>" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="app_name" class="form-label fw-semibold">Nama Aplikasi</label>
                        <input type="text" class="form-control" id="app_name" name="app_name" value="<?= esc(old('app_name', $settings['app_name'] ?? 'Virtual MikroTik Lab')) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="school_name" class="form-label fw-semibold">Nama Sekolah / Jurusan</label>
                        <input type="text" class="form-control" id="school_name" name="school_name" value="<?= esc(old('school_name', $settings['school_name'] ?? 'AIJ SMKN 1 Kemlagi')) ?>" required>
                        <div class="form-text">Akan tampil pada navbar, halaman login/register, footer, dan workspace siswa.</div>
                    </div>

                    <div class="mb-3">
                        <label for="school_icon" class="form-label fw-semibold">Pilih Ikon Bawaan (Bootstrap Icons)</label>
                        <div class="row g-2 mb-2">
                            <?php foreach ($presetIcons as $cls => $label): ?>
                                <div class="col-4 col-sm-3 col-md-2">
                                    <button type="button"
                                        class="btn btn-sm w-100 py-2 d-flex flex-column align-items-center gap-1 btn-icon-pick <?= $currentIcon === $cls ? 'btn-primary' : 'btn-outline-secondary' ?>"
                                        data-icon="<?= esc($cls) ?>">
                                        <i class="bi <?= esc($cls) ?> fs-5"></i>
                                        <span style="font-size: 0.7rem;"><?= esc($label) ?></span>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <input type="text" class="form-control form-control-sm font-monospace" id="school_icon" name="school_icon" value="<?= esc($currentIcon) ?>" placeholder="bi-router-fill" required>
                        <div class="form-text">Anda juga dapat mengetik nama class Bootstrap Icons lain (contoh: <code>bi-wifi</code>).</div>
                    </div>

                    <div class="mb-4">
                        <label for="school_logo" class="form-label fw-semibold">Upload Logo / Ikon Sekolah Custom (Opsional)</label>
                        <input type="file" class="form-control" id="school_logo" name="school_logo" accept=".png,.jpg,.jpeg,.webp,.ico">
                        <div class="form-text">Format PNG/JPG/WEBP/ICO, maks 2 MB. Jika diupload, logo ini menggantikan ikon bawaan.</div>

                        <?php if ($currentLogo !== '' && is_file(FCPATH . ltrim($currentLogo, '/'))): ?>
                            <div class="mt-2 p-2 border rounded bg-light d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= esc(base_url($currentLogo)) ?>" alt="Logo Saat Ini" style="width: 36px; height: 36px; object-fit: contain;" class="rounded border bg-white p-1">
                                    <span class="small text-muted">Logo custom aktif</span>
                                </div>
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="checkbox" id="remove_logo" name="remove_logo" value="1">
                                    <label class="form-check-label small text-danger fw-semibold" for="remove_logo">Hapus Logo Custom</label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-4 p-3 border rounded bg-light">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="allow_public_register" name="allow_public_register" value="1" <?= ($settings['allow_public_register'] ?? '0') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="allow_public_register">Izinkan Pendaftaran Mandiri Siswa (Register Publik)</label>
                        </div>
                        <div class="form-text mb-0">Jika dimatikan (disarankan), halaman <code>/register</code> dinonaktifkan dan hanya akun siswa yang dibuat oleh Guru di menu <strong>Siswa</strong> yang dapat login.</div>
                    </div>

                    <button type="submit" class="btn btn-primary fw-semibold px-4">
                        <i class="bi bi-save me-1"></i>Simpan Pengaturan
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-eye me-2 text-info"></i>Preview Tampilan Branding</h6>
            </div>
            <div class="card-body">
                <div class="rounded-3 p-3 text-white mb-3 d-flex align-items-center gap-2" style="background: linear-gradient(135deg, #111827 0%, #1e293b 100%); border-bottom: 3px solid #0ea5e9;">
                    <span id="previewIconWrap"><?= app_brand_icon('fs-4 text-info', 28) ?></span>
                    <span class="fw-semibold" id="previewAppName"><?= esc($settings['app_name'] ?? 'Virtual MikroTik Lab') ?></span>
                    <span class="badge bg-info text-dark" style="font-size: 0.7rem;" id="previewSchoolName"><?= esc($settings['school_name'] ?? 'AIJ SMKN 1 Kemlagi') ?></span>
                </div>
                <p class="small text-muted mb-0">
                    Perubahan nama sekolah dan ikon akan langsung diterapkan pada seluruh halaman: Login, Register, Dashboard Guru, Dashboard Siswa, serta Header &amp; Terminal Workspace Winbox.
                </p>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    const iconInput = document.getElementById('school_icon');
    const appInput = document.getElementById('app_name');
    const schoolInput = document.getElementById('school_name');
    const previewWrap = document.getElementById('previewIconWrap');

    function updatePreviewIcon(cls) {
        const clean = (cls || 'bi-router-fill').replace(/[^a-zA-Z0-9_-]/g, '');
        previewWrap.innerHTML = `<i class="bi ${clean} fs-4 text-info"></i>`;
    }

    document.querySelectorAll('.btn-icon-pick').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.btn-icon-pick').forEach((b) => {
                b.classList.remove('btn-primary');
                b.classList.add('btn-outline-secondary');
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-primary');
            iconInput.value = btn.dataset.icon;
            updatePreviewIcon(btn.dataset.icon);
        });
    });

    iconInput?.addEventListener('input', () => updatePreviewIcon(iconInput.value));
    appInput?.addEventListener('input', () => {
        document.getElementById('previewAppName').textContent = appInput.value || 'Virtual MikroTik Lab';
    });
    schoolInput?.addEventListener('input', () => {
        document.getElementById('previewSchoolName').textContent = schoolInput.value || 'Nama Sekolah';
    });
</script>
<?= $this->endSection() ?>
