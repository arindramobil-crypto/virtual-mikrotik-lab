<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">Dashboard Guru AIJ (Admin)</h3>
        <p class="text-muted mb-0">Kelola jobsheet praktikum, pantau nilai Auto-Check per kelas, dan periksa konfigurasi Winbox siswa.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= site_url('guru/labs') ?>" class="btn btn-primary">
            <i class="bi bi-journal-plus me-1"></i>Kelola Jobsheet / Lab
        </a>
        <a href="<?= site_url('guru/submissions/export' . ($selectedKelas !== '' ? '?kelas=' . urlencode($selectedKelas) : '')) ?>" class="btn btn-success">
            <i class="bi bi-file-earmark-excel me-1"></i>Export Rekap CSV/Excel
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="bg-primary bg-opacity-10 text-primary rounded-3 p-3">
                    <i class="bi bi-people-fill fs-3"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Siswa</div>
                    <div class="fs-4 fw-bold"><?= (int) $totalSiswa ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="bg-info bg-opacity-10 text-info rounded-3 p-3">
                    <i class="bi bi-diagram-3-fill fs-3"></i>
                </div>
                <div>
                    <div class="text-muted small">Jobsheet Aktif / Total</div>
                    <div class="fs-4 fw-bold"><?= (int) $activeLabs ?> / <?= (int) $totalLabs ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="bg-warning bg-opacity-10 text-warning rounded-3 p-3">
                    <i class="bi bi-hourglass-split fs-3"></i>
                </div>
                <div>
                    <div class="text-muted small">Menunggu Review Guru</div>
                    <div class="fs-4 fw-bold"><?= (int) $pendingGrades ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="bg-success bg-opacity-10 text-success rounded-3 p-3">
                    <i class="bi bi-award-fill fs-3"></i>
                </div>
                <div>
                    <div class="text-muted small">Sudah Dinilai</div>
                    <div class="fs-4 fw-bold"><?= (int) $gradedSubmissions ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-semibold"><i class="bi bi-table me-2 text-primary"></i>Monitoring Nilai Siswa per Kelas</h5>
        <form method="get" action="<?= site_url('guru/dashboard') ?>" class="d-flex align-items-center gap-2">
            <select name="kelas" class="form-select form-select-sm" style="min-width: 170px;" onchange="this.form.submit()">
                <option value="">-- Semua Kelas --</option>
                <?php foreach ($daftarKelas as $kls): ?>
                    <option value="<?= esc($kls) ?>" <?= $selectedKelas === $kls ? 'selected' : '' ?>><?= esc($kls) ?></option>
                <?php endforeach; ?>
            </select>
            <a href="<?= site_url('guru/submissions') ?>" class="btn btn-sm btn-outline-primary text-nowrap">Filter Lengkap</a>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Siswa</th>
                    <th>Kelas</th>
                    <th>Jobsheet / Lab</th>
                    <th>Status</th>
                    <th>Skor</th>
                    <th>Waktu Kumpul</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentSubmissions)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada data pengumpulan praktikum untuk filter ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentSubmissions as $sub): ?>
                        <?php
                        $badge = match ($sub['status']) {
                            'dinilai' => 'bg-success',
                            'selesai' => 'bg-warning text-dark',
                            default   => 'bg-secondary',
                        };
                        ?>
                        <tr>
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
                            <td class="small text-muted"><?= $sub['submitted_at'] ? esc($sub['submitted_at']) : '-' ?></td>
                            <td class="text-end">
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
