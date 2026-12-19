<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? (app_setting('app_name', 'Virtual MikroTik Lab') . ' - ' . app_setting('school_name', 'AIJ SMKN 1 Kemlagi'))) ?></title>
    <?php $customLogo = app_setting('school_logo', ''); if ($customLogo !== '' && is_file(FCPATH . ltrim($customLogo, '/'))): ?>
        <link rel="icon" href="<?= esc(base_url($customLogo)) ?>">
    <?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .navbar-mikrotik {
            background: linear-gradient(135deg, #111827 0%, #1e293b 100%);
            border-bottom: 3px solid #0ea5e9;
        }
        .brand-badge {
            font-size: 0.72rem;
            letter-spacing: 0.04em;
        }
        .card {
            border: 0;
            box-shadow: 0 0.125rem 0.5rem rgba(15, 23, 42, 0.06);
        }
        .code-editor {
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 0.875rem;
            background-color: #0f172a;
            color: #e2e8f0;
            border: 1px solid #334155;
        }
        .code-editor:focus {
            background-color: #0f172a;
            color: #f8fafc;
            border-color: #38bdf8;
            box-shadow: 0 0 0 0.2rem rgba(56, 189, 248, 0.25);
        }
        main {
            flex: 1;
        }
    </style>
    <?= $this->renderSection('styles') ?>
</head>
<body>
<?php if (session()->get('isLoggedIn')): ?>
    <?php $role = session()->get('role'); ?>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-mikrotik sticky-top">
        <div class="container">
            <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="<?= $role === 'admin' ? site_url('guru/dashboard') : site_url('siswa/dashboard') ?>">
                <?= app_brand_icon('text-info fs-4', 28) ?>
                <span><?= esc(app_setting('app_name', 'Virtual MikroTik Lab')) ?></span>
                <span class="badge bg-info text-dark brand-badge d-none d-md-inline"><?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?php if ($role === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= uri_string() === 'guru/dashboard' ? 'active fw-semibold' : '' ?>" href="<?= site_url('guru/dashboard') ?>">
                                <i class="bi bi-speedometer2 me-1"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/labs') ? 'active fw-semibold' : '' ?>" href="<?= site_url('guru/labs') ?>">
                                <i class="bi bi-diagram-3 me-1"></i>Kelola Lab
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/submissions') ? 'active fw-semibold' : '' ?>" href="<?= site_url('guru/submissions') ?>">
                                <i class="bi bi-clipboard-check me-1"></i>Penilaian
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'admin/classes') ? 'active fw-semibold' : '' ?>" href="<?= site_url('admin/classes') ?>">
                                <i class="bi bi-building me-1"></i>Kelas
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'admin/students') ? 'active fw-semibold' : '' ?>" href="<?= site_url('admin/students') ?>">
                                <i class="bi bi-people me-1"></i>Siswa
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/settings') ? 'active fw-semibold' : '' ?>" href="<?= site_url('guru/settings') ?>">
                                <i class="bi bi-gear me-1"></i>Pengaturan
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link <?= uri_string() === 'siswa/dashboard' ? 'active fw-semibold' : '' ?>" href="<?= site_url('siswa/dashboard') ?>">
                                <i class="bi bi-grid me-1"></i>Daftar Lab
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
                <div class="d-flex align-items-center gap-3">
                    <div class="text-end text-light small lh-sm">
                        <div class="fw-semibold"><?= esc(session()->get('nama')) ?></div>
                        <div class="text-info">
                            <?= $role === 'admin' ? 'Guru / Admin' : 'Siswa • ' . esc(session()->get('kelas') ?? '-') ?>
                        </div>
                    </div>
                    <form action="<?= site_url('logout') ?>" method="post" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                            <i class="bi bi-box-arrow-right me-1"></i>Keluar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </nav>
<?php endif; ?>

<main class="<?= session()->get('isLoggedIn') ? 'py-4' : '' ?>">
    <?php if (session()->get('isLoggedIn')): ?>
        <div class="container">
            <?= $this->include('partials/alerts') ?>
            <?= $this->renderSection('content') ?>
        </div>
    <?php else: ?>
        <?= $this->renderSection('content') ?>
    <?php endif; ?>
</main>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container text-center text-muted small">
        &copy; <?= date('Y') ?> <strong><?= esc(app_setting('app_name', 'Virtual MikroTik Lab')) ?></strong> &mdash; <?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
