<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$exportQuery = http_build_query(array_filter([
    'kelas'  => $selectedKelas,
    'lab_id' => $selectedLab ?: null,
    'status' => $selectedStatus,
]));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">Monitoring &amp; Penilaian Siswa</h3>
        <p class="text-muted mb-0">Filter nilai per kelas/jobsheet, lihat konfigurasi Winbox siswa (Read-Only), beri catatan guru, atau export ke Excel/CSV.</p>
    </div>
    <a href="<?= site_url('guru/submissions/export' . ($exportQuery ? '?' . $exportQuery : '')) ?>" class="btn btn-success fw-semibold">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Rekap Nilai (CSV/Excel)
    </a>
</div>

<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" action="<?= site_url('guru/submissions') ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Filter Kelas</label>
                <select name="kelas" class="form-select form-select-sm">
                    <option value="">Semua Kelas</option>
                    <?php foreach ($daftarKelas as $kls): ?>
                        <option value="<?= esc($kls) ?>" <?= $selectedKelas === $kls ? 'selected' : '' ?>><?= esc($kls) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Filter Jobsheet / Lab</label>
                <select name="lab_id" class="form-select form-select-sm">
                    <option value="">Semua Jobsheet</option>
                    <?php foreach ($labs as $lab): ?>
                        <option value="<?= (int) $lab['id'] ?>" <?= (int) $selectedLab === (int) $lab['id'] ? 'selected' : '' ?>><?= esc($lab['judul']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="draft" <?= $selectedStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="selesai" <?= $selectedStatus === 'selesai' ? 'selected' : '' ?>>Selesai (Auto-Check)</option>
                    <option value="dinilai" <?= $selectedStatus === 'dinilai' ? 'selected' : '' ?>>Dinilai Guru</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="<?= site_url('guru/submissions') ?>" class="btn btn-sm btn-outline-secondary" title="Reset Filter"><i class="bi bi-x-lg"></i></a>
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
                    <th>Siswa</th>
                    <th>Kelas</th>
                    <th>Jobsheet / Lab</th>
                    <th>Status</th>
                    <th>Skor</th>
                    <th>Catatan Guru / Auto-Check</th>
                    <th>Waktu Kumpul</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Tidak ada data submission yang sesuai dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($submissions as $idx => $sub): ?>
                        <?php
                        $badge = match ($sub['status']) {
                            'dinilai' => 'bg-success',
                            'selesai' => 'bg-warning text-dark',
                            default   => 'bg-secondary',
                        };
                        ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($sub['nama_siswa']) ?></div>
                                <div class="small text-muted">NIS: <?= esc($sub['nis_nip'] ?? '-') ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= esc($sub['kelas'] ?? '-') ?></span></td>
                            <td><?= esc($sub['judul_lab']) ?></td>
                            <td><span class="badge <?= $badge ?> text-uppercase"><?= esc($sub['status']) ?></span></td>
                            <td class="fw-bold">
                                <?php if ($sub['skor'] !== null): ?>
                                    <span class="<?= (int) $sub['skor'] >= 75 ? 'text-success' : 'text-danger' ?>"><?= esc($sub['skor']) ?> / 100</span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted" style="max-width: 240px;">
                                <div class="text-truncate" title="<?= esc($sub['catatan_guru'] ?? '') ?>"><?= esc($sub['catatan_guru'] ?: '-') ?></div>
                            </td>
                            <td class="small text-muted text-nowrap"><?= $sub['submitted_at'] ? esc($sub['submitted_at']) : '-' ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= site_url('guru/submissions/' . $sub['id']) ?>" class="btn btn-sm btn-primary">
                                    <i class="bi bi-router me-1"></i>Lihat Konfigurasi
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
