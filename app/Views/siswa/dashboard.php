<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="card bg-dark text-white mb-4 overflow-hidden">
    <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="badge bg-info text-dark mb-2"><?= esc(app_setting('school_name', 'AIJ SMKN 1 Kemlagi')) ?></span>
            <h3 class="fw-bold mb-1">Halo, <?= esc(session()->get('nama')) ?>!</h3>
            <p class="text-white-50 mb-0">
                NIS: <?= esc(session()->get('nis_nip') ?? '-') ?> &bull; Kelas: <?= esc(session()->get('kelas') ?? '-') ?>
            </p>
        </div>
        <i class="bi bi-hdd-network-fill text-info opacity-50" style="font-size: 3.5rem;"></i>
    </div>
</div>

<h5 class="fw-bold mb-3"><i class="bi bi-terminal me-2 text-primary"></i>Daftar Modul Praktikum Aktif</h5>

<div class="row g-3">
    <?php if (empty($labs)): ?>
        <div class="col-12">
            <div class="alert alert-info">Belum ada modul praktikum yang aktif saat ini.</div>
        </div>
    <?php else: ?>
        <?php foreach ($labs as $lab): ?>
            <?php
            $sub    = $submissionsByLab[(int) $lab['id']] ?? null;
            $status = $sub['status'] ?? 'belum_mulai';
            [$badgeClass, $statusLabel] = match ($status) {
                'dinilai' => ['bg-success', 'Dinilai'],
                'selesai' => ['bg-warning text-dark', 'Dikumpulkan'],
                'draft'   => ['bg-info text-dark', 'Draft'],
                default   => ['bg-secondary', 'Belum Mulai'],
            };
            ?>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h5 class="fw-bold mb-0"><?= esc($lab['judul']) ?></h5>
                            <span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span>
                        </div>
                        <p class="text-muted small flex-grow-1"><?= nl2br(esc($lab['deskripsi'])) ?></p>

                        <?php if (! empty($lab['deadline'])): ?>
                            <?php $overdue = strtotime((string) $lab['deadline']) < time(); ?>
                            <div class="small <?= $overdue ? 'text-danger fw-semibold' : 'text-warning-emphasis' ?> mb-2">
                                <i class="bi bi-alarm me-1"></i>Batas Waktu: <strong><?= esc(date('d M Y H:i', strtotime($lab['deadline']))) ?></strong>
                                <?php if ($overdue): ?><span class="badge bg-danger ms-1">Ditutup</span><?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($sub && $sub['status'] === 'dinilai'): ?>
                            <div class="alert alert-success py-2 px-3 small mb-3">
                                <div class="fw-bold">Skor Anda: <?= esc($sub['skor']) ?> / 100</div>
                                <?php if (! empty($sub['catatan_guru'])): ?>
                                    <div class="mt-1">Catatan Guru: <?= esc($sub['catatan_guru']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-end pt-2 border-top">
                            <a href="<?= site_url('siswa/lab/' . $lab['id']) ?>" class="btn btn-primary btn-sm fw-semibold">
                                <i class="bi bi-router me-1"></i><?= $sub ? 'Lanjutkan / Lihat Lab' : 'Mulai Praktikum' ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
