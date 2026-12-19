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
    <link href="<?= base_url('assets/css/winbox.css') ?>" rel="stylesheet">
</head>
<body>
<?php
$submissionStatus = $submission['status'] ?? 'draft';
$statusBadgeClass = match ($submissionStatus) {
    'dinilai' => 'bg-success',
    'selesai' => 'bg-warning text-dark',
    default   => 'bg-secondary',
};
$statusLabel = match ($submissionStatus) {
    'dinilai' => 'Dinilai (' . ($submission['skor'] ?? 0) . ')',
    'selesai' => 'Sudah Dikumpulkan',
    default   => 'Draft',
};
?>

<!-- TOP HEADER ALA WINBOX -->
<header class="wb-header">
    <div class="d-flex align-items-center gap-2 min-w-0">
        <!-- Mobile Offcanvas Trigger -->
        <button class="btn btn-sm btn-outline-info d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Buka Menu">
            <i class="bi bi-list fs-5"></i>
        </button>
        <!-- Desktop Sidebar Collapse Trigger -->
        <button class="btn btn-sm btn-outline-secondary text-light border-secondary d-none d-lg-inline-flex" type="button" id="btn-toggle-sidebar" title="Toggle Sidebar">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>

        <a href="<?= site_url('siswa/dashboard') ?>" class="btn btn-sm btn-outline-light d-none d-sm-inline-flex align-items-center gap-1" title="Kembali ke Dashboard">
            <i class="bi bi-arrow-left"></i>
        </a>

        <div class="d-flex align-items-center gap-2 min-w-0">
            <?= app_brand_icon('text-info fs-5', 24) ?>
            <span class="wb-identity-pill" id="header-router-identity" title="Router Identity">
                <?= esc($config['identity'] ?? 'MikroTik') ?>
            </span>
            <span class="text-white-50 small d-none xl-inline text-truncate d-xl-inline" style="max-width: 240px;" title="<?= esc($lab['judul']) ?>">
                <?= esc($lab['judul']) ?>
            </span>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <!-- Info Siswa Login -->
        <div class="d-none md-flex d-md-flex align-items-center gap-2 pe-2 border-end border-secondary">
            <div class="text-end lh-sm">
                <div class="small fw-semibold text-white"><?= esc(session()->get('nama')) ?></div>
                <div class="d-flex align-items-center justify-content-end gap-1" style="font-size: 0.7rem;">
                    <span class="text-info"><?= esc(session()->get('kelas') ?? 'Siswa') ?></span>
                    <span>&bull;</span>
                    <span class="badge <?= $statusBadgeClass ?>" id="header-submission-status"><?= esc($statusLabel) ?></span>
                </div>
            </div>
        </div>

        <!-- Tombol Aksi Utama -->
        <button type="button" class="btn btn-sm btn-outline-info fw-semibold d-inline-flex align-items-center gap-1" data-winbox-open="topology" title="Buka Topologi Interaktif">
            <i class="bi bi-diagram-3-fill"></i>
            <span class="d-none d-xl-inline">Topologi</span>
        </button>

        <button type="button" class="btn btn-sm btn-info fw-semibold text-dark d-inline-flex align-items-center gap-1 position-relative" id="btn-save-config" title="Simpan konfigurasi (Ctrl+S)">
            <i class="bi bi-cloud-arrow-up-fill"></i>
            <span class="d-none d-sm-inline">Save Config</span>
            <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle d-none" id="unsaved-dot" title="Ada perubahan belum disimpan"></span>
        </button>

        <button type="button" class="btn btn-sm btn-outline-warning fw-semibold d-inline-flex align-items-center gap-1" id="btn-reset-lab">
            <i class="bi bi-arrow-counterclockwise"></i>
            <span class="d-none d-md-inline">Reset Lab</span>
        </button>

        <button type="button" class="btn btn-sm btn-success fw-semibold d-inline-flex align-items-center gap-1" id="btn-submit-lab">
            <i class="bi bi-send-check-fill"></i>
            <span class="d-none d-sm-inline">Submit Tugas</span>
        </button>

        <form action="<?= site_url('logout') ?>" method="post" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold d-inline-flex align-items-center gap-1" title="Keluar Akun">
                <i class="bi bi-box-arrow-right"></i>
                <span class="d-none d-lg-inline">Keluar</span>
            </button>
        </form>
    </div>
</header>

<!-- TEMPLATE MENU SIDEBAR (DIPAKAI DESKTOP & MOBILE OFFCANVAS) -->
<?php
ob_start();
?>
<div class="wb-menu-section">Lab &amp; Panduan</div>
<button type="button" class="wb-menu-item" data-winbox-open="topology">
    <span><span class="wb-menu-icon"><i class="bi bi-diagram-3-fill"></i></span>Topologi Interaktif</span>
</button>
<button type="button" class="wb-menu-item" data-winbox-open="lab-info">
    <span><span class="wb-menu-icon"><i class="bi bi-journal-text"></i></span>Instruksi &amp; Soal Lab</span>
</button>

<div class="wb-menu-section">Winbox Menu (AIJ)</div>

<button type="button" class="wb-menu-item" data-winbox-open="interfaces">
    <span><span class="wb-menu-icon"><i class="bi bi-ethernet"></i></span>Interfaces</span>
</button>

<!-- IP Submenu -->
<button type="button" class="wb-menu-item" data-bs-toggle="collapse" data-bs-target=".wb-ip-menu" aria-expanded="true">
    <span><span class="wb-menu-icon"><i class="bi bi-globe2"></i></span>IP</span>
    <i class="bi bi-chevron-down small text-secondary"></i>
</button>
<div class="collapse show wb-submenu wb-ip-menu">
    <button type="button" class="wb-submenu-item" data-winbox-open="ip-addresses">
        <span><i class="bi bi-123 me-2 text-info"></i>Addresses</span>
    </button>
    <button type="button" class="wb-submenu-item" data-winbox-open="ip-dhcp-server">
        <span><i class="bi bi-diagram-3 me-2 text-info"></i>DHCP Server</span>
    </button>
    <button type="button" class="wb-submenu-item" data-winbox-open="ip-pool">
        <span><i class="bi bi-layers me-2 text-info"></i>Pool</span>
    </button>
    <button type="button" class="wb-submenu-item" data-winbox-open="ip-routes">
        <span><i class="bi bi-signpost-split me-2 text-info"></i>Routes</span>
    </button>
    <button type="button" class="wb-submenu-item" data-winbox-open="ip-firewall">
        <span><i class="bi bi-shield-lock me-2 text-info"></i>Firewall</span>
    </button>
</div>

<!-- Queues -->
<button type="button" class="wb-menu-item" data-winbox-open="queues">
    <span><span class="wb-menu-icon"><i class="bi bi-speedometer2"></i></span>Queues</span>
</button>

<!-- System Submenu -->
<button type="button" class="wb-menu-item" data-bs-toggle="collapse" data-bs-target=".wb-system-menu" aria-expanded="true">
    <span><span class="wb-menu-icon"><i class="bi bi-gear-fill"></i></span>System</span>
    <i class="bi bi-chevron-down small text-secondary"></i>
</button>
<div class="collapse show wb-submenu wb-system-menu">
    <button type="button" class="wb-submenu-item" data-winbox-open="system-identity">
        <span><i class="bi bi-tag me-2 text-info"></i>Identity</span>
    </button>
</div>

<!-- New Terminal -->
<button type="button" class="wb-menu-item" data-winbox-open="terminal">
    <span><span class="wb-menu-icon"><i class="bi bi-terminal-fill"></i></span>New Terminal</span>
</button>

<!-- Tools Submenu -->
<button type="button" class="wb-menu-item" data-bs-toggle="collapse" data-bs-target=".wb-tools-menu" aria-expanded="true">
    <span><span class="wb-menu-icon"><i class="bi bi-tools"></i></span>Tools</span>
    <i class="bi bi-chevron-down small text-secondary"></i>
</button>
<div class="collapse show wb-submenu wb-tools-menu">
    <button type="button" class="wb-submenu-item" data-winbox-open="tools-ping">
        <span><i class="bi bi-activity me-2 text-info"></i>Ping Test</span>
    </button>
</div>

<div class="mt-auto p-3 border-top border-secondary small text-secondary">
    <div class="d-flex justify-content-between">
        <span>Terakhir Simpan:</span>
        <span id="sidebar-last-saved" class="text-light"><?= esc($config['updated_at'] ? date('H:i:s', strtotime($config['updated_at'])) : 'Belum') ?></span>
    </div>
    <div class="mt-1 mb-2 text-truncate" title="<?= esc(session()->get('nama')) ?>">
        <i class="bi bi-person-circle me-1 text-info"></i><?= esc(session()->get('nama')) ?>
    </div>
    <div class="d-grid gap-1">
        <a href="<?= site_url('siswa/dashboard') ?>" class="btn btn-sm btn-outline-light">
            <i class="bi bi-grid me-1"></i>Kembali ke Dashboard
        </a>
        <form action="<?= site_url('logout') ?>" method="post" class="m-0 d-grid">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-danger">
                <i class="bi bi-box-arrow-right me-1"></i>Keluar Akun
            </button>
        </form>
    </div>
</div>
<?php
$sidebarMenuHtml = ob_get_clean();
?>

<!-- WORKSPACE SHELL -->
<div class="wb-shell">
    <!-- Desktop Collapsible Sidebar -->
    <aside class="wb-sidebar desktop-sidebar" id="desktopSidebar">
        <?= $sidebarMenuHtml ?>
    </aside>

    <!-- Mobile Offcanvas Sidebar -->
    <div class="offcanvas offcanvas-start bg-dark text-light d-lg-none" tabindex="-1" id="mobileSidebar" style="width: 265px;">
        <div class="offcanvas-header border-bottom border-secondary py-2">
            <h6 class="offcanvas-title fw-bold text-info"><i class="bi bi-router-fill me-2"></i>Menu Winbox</h6>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body p-0 d-flex flex-column" style="background: #0f172a;">
            <?= $sidebarMenuHtml ?>
        </div>
    </div>

    <!-- Center Workspace Area -->
    <section class="wb-workspace-col">
        <!-- Open Windows Taskbar -->
        <div class="wb-taskbar" id="winbox-taskbar">
            <span class="text-secondary small px-2" id="taskbar-placeholder">Klik menu di sebelah kiri untuk membuka jendela konfigurasi...</span>
        </div>

        <!-- MDI Window Canvas -->
        <div class="wb-canvas" id="winbox-canvas">
            <div class="wb-empty-state" id="canvas-empty-state">
                <i class="bi bi-router fs-1 mb-2"></i>
                <h5 class="fw-semibold mb-1">Virtual MikroTik Winbox Workspace</h5>
                <p class="small mb-0">Pilih menu di sidebar kiri (Interfaces, IP, Queues, System, New Terminal, Tools) untuk mulai konfigurasi.</p>
            </div>
        </div>
    </section>
</div>

<!-- REUSABLE ADD / EDIT MODAL -->
<div class="modal fade" id="winboxCrudModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="winboxCrudForm">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title fw-semibold" id="winboxCrudTitle">Tambah Konfigurasi</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="winboxCrudBody"></div>
            <div class="modal-footer py-2 bg-light">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Apply / OK</button>
            </div>
        </form>
    </div>
</div>

<!-- TOAST NOTIFICATIONS -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="winboxToastContainer" style="z-index: 1090;"></div>

<!-- BOOTSTRAP DATA FOR JS -->
<script>
window.WINBOX_BOOT = {
    lab: <?= json_encode([
        'id'                     => (int) $lab['id'],
        'judul'                  => $lab['judul'],
        'deskripsi'              => $lab['deskripsi'],
        'topologi_json'          => $lab['topologi_json'],
        'topologi_template_json' => $lab['topologi_template_json'] ?? null,
        'mode_topologi'          => $lab['mode_topologi'] ?? 'terhubung',
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    student: <?= json_encode([
        'nama'     => session()->get('nama'),
        'username' => session()->get('username'),
        'kelas'    => session()->get('kelas'),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    submission: <?= json_encode([
        'status'       => $submissionStatus,
        'skor'         => $submission['skor'] ?? null,
        'catatan_guru' => $submission['catatan_guru'] ?? null,
        'submitted_at' => $submission['submitted_at'] ?? null,
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    config: <?= json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    urls: {
        apiLoad: <?= json_encode(site_url('api/router/load/' . $lab['id'])) ?>,
        apiSave: <?= json_encode(site_url('api/router/save/' . $lab['id'])) ?>,
        saveAjax: <?= json_encode(site_url('siswa/lab/' . $lab['id'] . '/save-ajax')) ?>,
        resetAjax: <?= json_encode(site_url('siswa/lab/' . $lab['id'] . '/reset-ajax')) ?>,
        submitAjax: <?= json_encode(site_url('siswa/lab/' . $lab['id'] . '/submit-ajax')) ?>,
    },
    csrf: {
        header: <?= json_encode(csrf_header()) ?>,
        token: <?= json_encode(csrf_hash()) ?>,
    }
};
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/winbox-workspace.js') ?>"></script>
</body>
</html>
