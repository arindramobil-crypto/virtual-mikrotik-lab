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
        :root {
            --sidebar-width: 256px;
            --topbar-height: 58px;
        }
        body {
            background-color: #f4f6f9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .brand-badge {
            font-size: 0.7rem;
            letter-spacing: 0.03em;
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

        /* Sidebar Layout */
        .app-shell {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }
        .app-sidebar {
            width: var(--sidebar-width);
            min-width: var(--sidebar-width);
            background: linear-gradient(180deg, #111827 0%, #1e293b 100%);
            color: #e2e8f0;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            z-index: 1040;
            border-right: 1px solid rgba(148, 163, 184, 0.15);
            transition: transform 0.25s ease, margin-left 0.25s ease;
        }
        .app-sidebar-header {
            min-height: var(--topbar-height);
            padding: 0.75rem 1rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.16);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
        .app-sidebar-brand {
            color: #f8fafc;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            min-width: 0;
        }
        .app-sidebar-brand:hover {
            color: #38bdf8;
        }
        .app-sidebar-title {
            font-weight: 700;
            font-size: 0.95rem;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .app-sidebar-nav {
            flex: 1;
            overflow-y: auto;
            padding: 0.85rem 0.65rem;
        }
        .sidebar-section-label {
            font-size: 0.68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #94a3b8;
            padding: 0.25rem 0.75rem 0.5rem;
        }
        .app-sidebar-nav .nav-link {
            color: #cbd5e1;
            padding: 0.6rem 0.85rem;
            border-radius: 0.5rem;
            margin-bottom: 0.2rem;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            font-size: 0.92rem;
            white-space: nowrap;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .app-sidebar-nav .nav-link i {
            font-size: 1.05rem;
            width: 1.2rem;
            text-align: center;
            flex-shrink: 0;
        }
        .app-sidebar-nav .nav-link:hover {
            background-color: rgba(56, 189, 248, 0.12);
            color: #ffffff;
        }
        .app-sidebar-nav .nav-link.active {
            background-color: #0ea5e9;
            color: #0f172a;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(14, 165, 233, 0.35);
        }
        .app-sidebar-footer {
            padding: 0.85rem 1rem;
            border-top: 1px solid rgba(148, 163, 184, 0.16);
            background: rgba(15, 23, 42, 0.45);
        }
        .app-main-wrapper {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            margin-left: var(--sidebar-width);
            transition: margin-left 0.25s ease;
        }
        .app-topbar {
            height: var(--topbar-height);
            background: #ffffff;
            border-bottom: 2px solid #0ea5e9;
            padding: 0 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        }
        .btn-sidebar-toggle {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #0f172a;
            width: 38px;
            height: 38px;
            border-radius: 0.45rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            flex-shrink: 0;
        }
        .btn-sidebar-toggle:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            z-index: 1035;
        }
        .app-topbar-brand-collapsed {
            display: none;
        }

        /* Desktop collapsed state */
        @media (min-width: 992px) {
            body.sidebar-collapsed .app-sidebar {
                transform: translateX(-100%);
            }
            body.sidebar-collapsed .app-main-wrapper {
                margin-left: 0;
            }
            body.sidebar-collapsed .app-topbar-brand-collapsed {
                display: inline-flex;
            }
        }

        /* Mobile off-canvas state */
        @media (max-width: 991.98px) {
            .app-sidebar {
                transform: translateX(-100%);
            }
            .app-main-wrapper {
                margin-left: 0;
            }
            .app-topbar-brand-collapsed {
                display: inline-flex;
            }
            body.sidebar-open .app-sidebar {
                transform: translateX(0);
                box-shadow: 0 0 24px rgba(15, 23, 42, 0.4);
            }
            body.sidebar-open .sidebar-backdrop {
                display: block;
            }
            body.sidebar-open {
                overflow: hidden;
            }
        }

        main {
            flex: 1;
        }
    </style>
    <?= $this->renderSection('styles') ?>
</head>
<body>
<?php if (session()->get('isLoggedIn')): ?>
    <?php
        $role = session()->get('role');
        $homeUrl = $role === 'admin' ? site_url('guru/dashboard') : site_url('siswa/dashboard');
        $appName = app_setting('app_name', 'Virtual MikroTik Lab');
        $schoolName = app_setting('school_name', 'AIJ SMKN 1 Kemlagi');
    ?>
    <script>
        if (window.innerWidth >= 992 && localStorage.getItem('vmt_sidebar_collapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
    </script>
    <div class="app-shell">
        <aside class="app-sidebar" id="appSidebar" aria-label="Menu Navigasi">
            <div class="app-sidebar-header">
                <a class="app-sidebar-brand" href="<?= $homeUrl ?>">
                    <?= app_brand_icon('text-info fs-4 flex-shrink-0', 28) ?>
                    <div class="min-w-0">
                        <div class="app-sidebar-title"><?= esc($appName) ?></div>
                        <span class="badge bg-info text-dark brand-badge mt-1"><?= esc($schoolName) ?></span>
                    </div>
                </a>
                <button type="button" class="btn btn-sm btn-outline-light d-lg-none border-secondary" id="sidebarCloseBtn" aria-label="Tutup menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <nav class="app-sidebar-nav">
                <div class="sidebar-section-label">Menu Utama</div>
                <ul class="nav flex-column">
                    <?php if ($role === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= uri_string() === 'guru/dashboard' ? 'active' : '' ?>" href="<?= site_url('guru/dashboard') ?>">
                                <i class="bi bi-speedometer2"></i><span>Dashboard</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/labs') ? 'active' : '' ?>" href="<?= site_url('guru/labs') ?>">
                                <i class="bi bi-diagram-3"></i><span>Kelola Lab</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/submissions') ? 'active' : '' ?>" href="<?= site_url('guru/submissions') ?>">
                                <i class="bi bi-clipboard-check"></i><span>Penilaian</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'admin/classes') ? 'active' : '' ?>" href="<?= site_url('admin/classes') ?>">
                                <i class="bi bi-building"></i><span>Kelas</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'admin/students') ? 'active' : '' ?>" href="<?= site_url('admin/students') ?>">
                                <i class="bi bi-people"></i><span>Siswa</span>
                            </a>
                        </li>
                        <li class="nav-item mt-2">
                            <div class="sidebar-section-label">Sistem</div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= str_starts_with(uri_string(), 'guru/settings') ? 'active' : '' ?>" href="<?= site_url('guru/settings') ?>">
                                <i class="bi bi-gear"></i><span>Pengaturan</span>
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link <?= uri_string() === 'siswa/dashboard' ? 'active' : '' ?>" href="<?= site_url('siswa/dashboard') ?>">
                                <i class="bi bi-grid"></i><span>Daftar Lab</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="app-sidebar-footer">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <div class="rounded-circle bg-info bg-opacity-25 text-info d-flex align-items-center justify-content-center flex-shrink-0" style="width: 34px; height: 34px;">
                        <i class="bi bi-person-fill"></i>
                    </div>
                    <div class="min-w-0 lh-sm small">
                        <div class="fw-semibold text-white text-truncate"><?= esc(session()->get('nama')) ?></div>
                        <div class="text-info text-truncate">
                            <?= $role === 'admin' ? 'Guru / Admin' : 'Siswa • ' . esc(session()->get('kelas') ?? '-') ?>
                        </div>
                    </div>
                </div>
                <form action="<?= site_url('logout') ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger btn-sm w-100 fw-semibold">
                        <i class="bi bi-box-arrow-right me-1"></i>Keluar
                    </button>
                </form>
            </div>
        </aside>

        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <div class="app-main-wrapper">
            <header class="app-topbar">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button type="button" class="btn-sidebar-toggle" id="sidebarToggleBtn" aria-label="Tampilkan / Sembunyikan menu" title="Tampilkan / Sembunyikan menu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <a href="<?= $homeUrl ?>" class="app-topbar-brand-collapsed align-items-center gap-2 text-decoration-none text-dark fw-semibold text-truncate">
                        <?= app_brand_icon('text-primary fs-5 flex-shrink-0', 22) ?>
                        <span class="text-truncate"><?= esc($appName) ?></span>
                    </a>
                </div>
                <div class="d-flex align-items-center gap-3 flex-shrink-0">
                    <div class="text-end small lh-sm d-none d-sm-block">
                        <div class="fw-semibold text-dark"><?= esc(session()->get('nama')) ?></div>
                        <div class="text-muted">
                            <?= $role === 'admin' ? 'Guru / Admin' : 'Siswa • ' . esc(session()->get('kelas') ?? '-') ?>
                        </div>
                    </div>
                    <form action="<?= site_url('logout') ?>" method="post" class="m-0 app-topbar-brand-collapsed">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-danger btn-sm fw-semibold text-nowrap">
                            <i class="bi bi-box-arrow-right me-1"></i>Keluar
                        </button>
                    </form>
                </div>
            </header>

            <main class="py-4">
                <div class="container-fluid px-3 px-lg-4">
                    <?= $this->include('partials/alerts') ?>
                    <?= $this->renderSection('content') ?>
                </div>
            </main>

            <footer class="bg-white border-top py-3 mt-auto">
                <div class="container-fluid px-3 px-lg-4 text-center text-muted small">
                    &copy; <?= date('Y') ?> <strong><?= esc($appName) ?></strong> &mdash; <?= esc($schoolName) ?>
                </div>
            </footer>
        </div>
    </div>
<?php else: ?>
    <main>
        <?= $this->renderSection('content') ?>
    </main>

    <footer class="bg-white border-top py-3 mt-auto">
        <div class="container text-center text-muted small">
            &copy; <?= date('Y') ?> <strong><?= esc(app_setting('app_name', 'Virtual MikroTik Lab')) ?></strong> &mdash; <?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?>
        </div>
    </footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (session()->get('isLoggedIn')): ?>
<script>
    (function () {
        const toggleBtn = document.getElementById('sidebarToggleBtn');
        const closeBtn = document.getElementById('sidebarCloseBtn');
        const backdrop = document.getElementById('sidebarBackdrop');

        function isDesktop() {
            return window.innerWidth >= 992;
        }

        function setExpandedAria() {
            if (!toggleBtn) return;
            const expanded = isDesktop()
                ? !document.body.classList.contains('sidebar-collapsed')
                : document.body.classList.contains('sidebar-open');
            toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                if (isDesktop()) {
                    const collapsed = document.body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('vmt_sidebar_collapsed', collapsed ? '1' : '0');
                } else {
                    document.body.classList.toggle('sidebar-open');
                }
                setExpandedAria();
            });
        }

        function closeMobileSidebar() {
            document.body.classList.remove('sidebar-open');
            setExpandedAria();
        }

        if (closeBtn) closeBtn.addEventListener('click', closeMobileSidebar);
        if (backdrop) backdrop.addEventListener('click', closeMobileSidebar);

        window.addEventListener('resize', function () {
            if (isDesktop()) {
                document.body.classList.remove('sidebar-open');
            }
            setExpandedAria();
        });

        setExpandedAria();
    })();
</script>
<?php endif; ?>
<?= $this->renderSection('scripts') ?>
</body>
</html>
