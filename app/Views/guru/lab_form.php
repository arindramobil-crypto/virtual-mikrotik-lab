<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
    .td-canvas-wrap {
        background: #0f172a;
        border: 1px solid #334155;
        border-radius: 8px;
        overflow: hidden;
    }
    .td-stage {
        position: relative;
        overflow: auto;
        background-image: radial-gradient(rgba(148, 163, 184, 0.18) 1px, transparent 1px);
        background-size: 20px 20px;
        padding: 12px;
    }
    .td-board {
        position: relative;
        width: 720px;
        height: 340px;
        margin: 0 auto;
        border: 1px dashed rgba(148, 163, 184, 0.25);
        border-radius: 6px;
    }
    .td-svg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        z-index: 1;
        pointer-events: none;
    }
    .td-link-line {
        stroke: #38bdf8;
        stroke-width: 3;
        fill: none;
        pointer-events: stroke;
        cursor: pointer;
    }
    .td-link-line:hover {
        stroke: #f87171;
        stroke-width: 4.5;
    }
    .td-link-label {
        fill: #e2e8f0;
        font-size: 10.5px;
        font-family: Consolas, monospace;
        font-weight: 700;
    }
    .td-node {
        position: absolute;
        z-index: 2;
        width: 146px;
        background: #1e293b;
        border: 2px solid #475569;
        border-radius: 10px;
        padding: 8px;
        color: #f8fafc;
        text-align: center;
        cursor: grab;
        user-select: none;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.35);
    }
    .td-node.selected {
        border-color: #38bdf8;
        box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.35);
    }
    .td-node.cable-source {
        border-color: #facc15;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.45);
    }
    .td-node-del {
        position: absolute;
        top: -8px;
        right: -8px;
        width: 22px;
        height: 22px;
        border-radius: 50%;
        border: 0;
        background: #dc2626;
        color: #fff;
        font-size: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = is_array($lab);
$formAction  = $isEdit ? site_url('guru/labs/' . $lab['id'] . '/update') : site_url('guru/labs');
$modeTopo    = old('mode_topologi', $lab['mode_topologi'] ?? 'terhubung');
$rubrikSaved = json_decode((string) ($lab['rubrik_json'] ?? ''), true);
if (! is_array($rubrikSaved) || empty($rubrikSaved)) {
    $rubrikSaved = ['identity', 'ip_ether2', 'dhcp_active', 'default_route', 'nat_masquerade', 'simple_queue'];
}
$templateJson = old('topologi_template_json', $lab['topologi_template_json'] ?? ($lab['topologi_json'] ?? ''));

$rubrikOptions = [
    'identity'       => 'System Identity diubah (+10)',
    'ip_ether2'      => 'IP Address ether2 valid (+20)',
    'dhcp_active'    => 'IP Pool & DHCP Server aktif (+25)',
    'default_route'  => 'Default Route 0.0.0.0/0 aktif (+15)',
    'nat_masquerade' => 'Firewall NAT Masquerade ether1 (+20)',
    'simple_queue'   => 'Simple Queue Limit Bandwidth (+10)',
    'ping_google'    => 'Uji Konektivitas Ping 8.8.8.8 (+15)',
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-diagram-3-fill text-primary me-2"></i><?= $isEdit ? 'Edit Jobsheet & Topology Designer' : 'Buat Jobsheet & Topology Designer' ?></h3>
        <p class="text-muted mb-0">Rancang topologi perangkat (drag-and-drop), atur kabel awal, dan tentukan rubrik Auto-Check.</p>
    </div>
    <a href="<?= site_url('guru/labs') ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Lab
    </a>
</div>

<form action="<?= $formAction ?>" method="post" id="labDesignerForm">
    <?= csrf_field() ?>
    <input type="hidden" name="topologi_template_json" id="topologiTemplateInput" value="<?= esc($templateJson) ?>">

    <div class="row g-3">
        <!-- Kiri: Info Jobsheet & Rubrik -->
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Informasi Jobsheet</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Judul Jobsheet / Lab</label>
                        <input type="text" name="judul" class="form-control form-control-sm" value="<?= esc(old('judul', $lab['judul'] ?? '')) ?>" placeholder="Lab 1 - Konfigurasi Dasar Router..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deskripsi / Instruksi Siswa</label>
                        <textarea name="deskripsi" rows="4" class="form-control form-control-sm" required><?= esc(old('deskripsi', $lab['deskripsi'] ?? '')) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Mode Topologi Awal Siswa</label>
                        <select name="mode_topologi" id="modeTopologiSelect" class="form-select form-select-sm">
                            <option value="terhubung" <?= $modeTopo === 'terhubung' ? 'selected' : '' ?>>Terhubung (kabel awal langsung tersambung)</option>
                            <option value="rakit_sendiri" <?= $modeTopo === 'rakit_sendiri' ? 'selected' : '' ?>>Rakit Sendiri (siswa menyambung kabel sendiri)</option>
                        </select>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="status_aktif" name="status_aktif" value="1" <?= ($isEdit ? ! empty($lab['status_aktif']) : true) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="status_aktif">Aktifkan jobsheet di dashboard siswa</label>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-check2-square text-success me-1"></i>Rubrik Auto-Grading</div>
                <div class="card-body py-2">
                    <?php foreach ($rubrikOptions as $key => $label): ?>
                        <div class="form-check small my-1">
                            <input class="form-check-input" type="checkbox" name="rubrik[]" value="<?= esc($key) ?>" id="rub_<?= esc($key) ?>" <?= in_array($key, $rubrikSaved, true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="rub_<?= esc($key) ?>"><?= esc($label) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-building text-primary me-1"></i>Tugaskan ke Kelas</div>
                <div class="card-body py-2">
                    <input type="hidden" name="sync_assignments" value="1">
                    <?php if (empty($classes)): ?>
                        <div class="small text-muted">Belum ada data kelas. <a href="<?= site_url('admin/classes') ?>">Buat kelas terlebih dahulu</a>.</div>
                    <?php else: ?>
                        <?php foreach ($classes as $c): ?>
                            <?php
                            $cid      = (int) $c['id'];
                            $assigned = isset($assignments[$cid]);
                            $dlVal    = ! empty($assignments[$cid]['deadline']) ? date('Y-m-d\TH:i', strtotime($assignments[$cid]['deadline'])) : '';
                            ?>
                            <div class="border rounded p-2 mb-2 bg-light">
                                <div class="form-check small fw-semibold">
                                    <input class="form-check-input" type="checkbox" name="assigned_classes[]" value="<?= $cid ?>" id="cls_<?= $cid ?>" <?= ($isEdit ? $assigned : true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="cls_<?= $cid ?>"><?= esc($c['nama_kelas']) ?> <span class="text-muted fw-normal">(<?= esc($c['jurusan']) ?>)</span></label>
                                </div>
                                <div class="mt-1">
                                    <input type="datetime-local" name="deadlines[<?= $cid ?>]" class="form-control form-control-sm" value="<?= esc($dlVal) ?>" title="Deadline (opsional)">
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div class="form-text">Hanya siswa pada kelas yang dicentang yang dapat melihat &amp; mengerjakan jobsheet ini.</div>
                    <?php endif; ?>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                <i class="bi bi-save me-1"></i>Simpan Jobsheet &amp; Topologi
            </button>
        </div>

        <!-- Kanan: Interactive Topology Designer Canvas -->
        <div class="col-lg-8">
            <div class="td-canvas-wrap">
                <div class="bg-dark text-white p-2 border-bottom border-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap gap-1 align-items-center">
                        <span class="small text-info fw-semibold me-1">Tambah Node:</span>
                        <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" data-add-node="isp"><i class="bi bi-cloud-fill me-1"></i>Cloud/NAT</button>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-add-node="router"><i class="bi bi-router-fill me-1"></i>Router</button>
                        <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" data-add-node="switch"><i class="bi bi-hdd-network me-1"></i>Switch</button>
                        <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" data-add-node="pc"><i class="bi bi-pc-display me-1"></i>PC Client</button>
                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" data-add-node="ap"><i class="bi bi-wifi me-1"></i>Access Point</button>
                    </div>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-sm py-0 px-2 btn-warning text-dark fw-semibold" id="btnCableMode">
                            <i class="bi bi-plug-fill me-1"></i>Mode Sambung Kabel: OFF
                        </button>
                        <button type="button" class="btn btn-sm py-0 px-2 btn-outline-danger" id="btnClearCables" title="Hapus Semua Kabel">
                            <i class="bi bi-scissors"></i>
                        </button>
                    </div>
                </div>

                <div class="td-stage">
                    <div class="td-board" id="tdBoard">
                        <svg class="td-svg" id="tdSvg" viewBox="0 0 720 340"></svg>
                    </div>
                </div>

                <div class="bg-dark text-light p-2 border-top border-secondary small">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-6">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-secondary text-white border-secondary">Label Node</span>
                                <input type="text" id="tdSelectedLabel" class="form-control bg-dark text-white border-secondary" placeholder="Klik node di canvas untuk ubah label..." disabled>
                            </div>
                        </div>
                        <div class="col-md-6 text-md-end text-info" id="tdStatusText">
                            Seret node untuk mengatur posisi &bull; Klik garis kabel untuk menghapus kabel.
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header bg-white py-2 small fw-semibold d-flex justify-content-between">
                    <span>Daftar Koneksi Kabel (<span id="tdLinkCount">0</span>)</span>
                    <span class="text-muted">Otomatis tersimpan ke <code>topologi_template_json</code></span>
                </div>
                <div class="card-body py-2" id="tdLinksList"></div>
            </div>
        </div>
    </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/topology-designer.js') ?>"></script>
<?= $this->endSection() ?>
