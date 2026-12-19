<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$dhcpRaw     = $parsed['dhcp_servers'] ?? [];
$dhcpServers = is_array($dhcpRaw) && array_is_list($dhcpRaw) ? $dhcpRaw : ($dhcpRaw['servers'] ?? []);
$dhcpNets    = is_array($dhcpRaw) && ! array_is_list($dhcpRaw) ? ($dhcpRaw['networks'] ?? []) : [];
$dhcpLeases  = is_array($dhcpRaw) && ! array_is_list($dhcpRaw) ? ($dhcpRaw['leases'] ?? []) : [];

$fwRaw    = $parsed['firewall'] ?? [];
$fwNat    = is_array($fwRaw) && array_is_list($fwRaw) ? $fwRaw : ($fwRaw['nat'] ?? []);
$fwFilter = is_array($fwRaw) && ! array_is_list($fwRaw) ? ($fwRaw['filter'] ?? []) : [];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-router-fill text-info me-2"></i>Read-Only Winbox View &amp; Penilaian</h3>
        <p class="text-muted mb-0"><?= esc($submission['judul_lab']) ?> &bull; <strong><?= esc($submission['nama_siswa']) ?></strong> (<?= esc($submission['kelas'] ?? '-') ?>)</p>
    </div>
    <div class="d-flex gap-2">
        <form action="<?= site_url('guru/submissions/' . $submission['id'] . '/autocheck') ?>" method="post" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-info text-dark fw-semibold">
                <i class="bi bi-cpu me-1"></i>Jalankan Auto-Check
            </button>
        </form>
        <a href="<?= site_url('guru/submissions') ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- READ-ONLY WINBOX VIEW -->
    <div class="col-lg-8">
        <div class="card overflow-hidden mb-4">
            <div class="card-header bg-dark text-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-info text-dark">READ-ONLY WINBOX</span>
                    <code class="text-info fw-bold">Identity: <?= esc($config['identity'] ?? 'Belum dikonfigurasi') ?></code>
                </div>
                <span class="small text-white-50">Update: <?= esc($config['updated_at'] ?? '-') ?></span>
            </div>

            <div class="bg-light border-bottom px-2 pt-2">
                <ul class="nav nav-tabs card-header-tabs small fw-semibold" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#ro-rubrik" type="button">Auto-Check (<?= (int) $autoGrade['skor'] ?>/100)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-ifaces" type="button">Interfaces (<?= count($parsed['interfaces']) ?>)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-ip" type="button">IP Addresses (<?= count($parsed['ip_addresses']) ?>)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-dhcp" type="button">Pool &amp; DHCP</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-routes" type="button">Routes (<?= count($parsed['routes']) ?>)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-fw" type="button">Firewall (<?= count($fwNat) + count($fwFilter) ?>)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-queues" type="button">Queues (<?= count($parsed['queues']) ?>)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ro-topo" type="button">Topologi &amp; PC</button></li>
                </ul>
            </div>

            <div class="card-body tab-content p-3">
                <!-- 1. Auto-Check Rubrik -->
                <div class="tab-pane fade show active" id="ro-rubrik">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold mb-0">Hasil Penilaian Otomatis (Rubrik AIJ)</h6>
                        <span class="badge fs-6 <?= $autoGrade['skor'] >= 75 ? 'bg-success' : 'bg-warning text-dark' ?>">
                            Skor Auto-Check: <?= (int) $autoGrade['skor'] ?> / 100
                        </span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kriteria Rubrik</th>
                                    <th class="text-center" style="width: 80px;">Bobot</th>
                                    <th class="text-center" style="width: 90px;">Status</th>
                                    <th>Detail Konfigurasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($autoGrade['items'] as $item): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($item['label']) ?></td>
                                        <td class="text-center">+<?= (int) $item['bobot'] ?></td>
                                        <td class="text-center">
                                            <?php if ($item['passed']): ?>
                                                <span class="badge bg-success"><i class="bi bi-check-lg me-1"></i>Lulus</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger"><i class="bi bi-x-lg me-1"></i>Belum</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted"><?= esc($item['detail']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 2. Interfaces -->
                <div class="tab-pane fade" id="ro-ifaces">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped small mb-0">
                            <thead class="table-light"><tr><th>Name</th><th>Type</th><th>MTU</th><th>WAN Mode</th><th>Status</th><th>Comment</th></tr></thead>
                            <tbody>
                                <?php if (empty($parsed['interfaces'])): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-3">Tidak ada data interface.</td></tr>
                                <?php else: foreach ($parsed['interfaces'] as $i): ?>
                                    <tr class="<?= ! empty($i['disabled']) ? 'text-muted fst-italic' : '' ?>">
                                        <td class="fw-semibold"><?= esc($i['name'] ?? '') ?></td>
                                        <td><?= esc($i['type'] ?? 'ether') ?></td>
                                        <td><?= esc($i['mtu'] ?? 1500) ?></td>
                                        <td><?= esc($i['wan_mode'] ?? '-') ?></td>
                                        <td><?= ! empty($i['disabled']) ? '<span class="badge bg-secondary">Disabled</span>' : '<span class="badge bg-success">Enabled</span>' ?></td>
                                        <td><?= esc($i['comment'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 3. IP Addresses -->
                <div class="tab-pane fade" id="ro-ip">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped small mb-0">
                            <thead class="table-light"><tr><th>Address (CIDR)</th><th>Network</th><th>Interface</th><th>Status</th><th>Comment</th></tr></thead>
                            <tbody>
                                <?php if (empty($parsed['ip_addresses'])): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">Belum ada IP Address.</td></tr>
                                <?php else: foreach ($parsed['ip_addresses'] as $a): ?>
                                    <tr>
                                        <td><code><?= esc($a['address'] ?? '') ?></code></td>
                                        <td><code><?= esc($a['network'] ?? '') ?></code></td>
                                        <td><?= esc($a['interface'] ?? '') ?></td>
                                        <td><?= ! empty($a['disabled']) ? '<span class="badge bg-secondary">X</span>' : '<span class="badge bg-success">Aktif</span>' ?></td>
                                        <td><?= esc($a['comment'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 4. Pool & DHCP -->
                <div class="tab-pane fade" id="ro-dhcp">
                    <h6 class="small fw-bold text-primary">IP Pools</h6>
                    <table class="table table-sm table-bordered small mb-3">
                        <thead class="table-light"><tr><th>Name</th><th>Ranges</th><th>Next Pool</th></tr></thead>
                        <tbody>
                            <?php if (empty($parsed['dhcp_pools'])): ?>
                                <tr><td colspan="3" class="text-center text-muted">Belum ada IP Pool.</td></tr>
                            <?php else: foreach ($parsed['dhcp_pools'] as $p): ?>
                                <tr><td class="fw-semibold"><?= esc($p['name'] ?? '') ?></td><td><code><?= esc($p['ranges'] ?? ($p['addresses'] ?? '')) ?></code></td><td><?= esc($p['next_pool'] ?? 'none') ?></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>

                    <h6 class="small fw-bold text-primary">DHCP Servers</h6>
                    <table class="table table-sm table-bordered small mb-3">
                        <thead class="table-light"><tr><th>Name</th><th>Interface</th><th>Address Pool</th><th>Lease Time</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if (empty($dhcpServers)): ?>
                                <tr><td colspan="5" class="text-center text-muted">Belum ada DHCP Server.</td></tr>
                            <?php else: foreach ($dhcpServers as $s): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($s['name'] ?? '') ?></td>
                                    <td><?= esc($s['interface'] ?? '') ?></td>
                                    <td><?= esc($s['address_pool'] ?? '') ?></td>
                                    <td><?= esc($s['lease_time'] ?? '') ?></td>
                                    <td><?= ! empty($s['disabled']) ? '<span class="badge bg-secondary">Disabled</span>' : '<span class="badge bg-success">Aktif</span>' ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>

                    <h6 class="small fw-bold text-primary">DHCP Networks &amp; Leases</h6>
                    <div class="small text-muted">Networks: <?= count($dhcpNets) ?> &bull; Leases: <?= count($dhcpLeases) ?></div>
                </div>

                <!-- 5. Routes -->
                <div class="tab-pane fade" id="ro-routes">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped small mb-0">
                            <thead class="table-light"><tr><th>Dst. Address</th><th>Gateway</th><th>Distance</th><th>Status</th><th>Comment</th></tr></thead>
                            <tbody>
                                <?php if (empty($parsed['routes'])): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">Belum ada static route.</td></tr>
                                <?php else: foreach ($parsed['routes'] as $r): ?>
                                    <tr>
                                        <td><code><?= esc($r['dst_address'] ?? '') ?></code></td>
                                        <td><code><?= esc($r['gateway'] ?? '') ?></code></td>
                                        <td><?= esc($r['distance'] ?? 1) ?></td>
                                        <td><?= ! empty($r['disabled']) ? '<span class="badge bg-secondary">XS</span>' : '<span class="badge bg-success">AS</span>' ?></td>
                                        <td><?= esc($r['comment'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 6. Firewall -->
                <div class="tab-pane fade" id="ro-fw">
                    <h6 class="small fw-bold text-primary">Firewall NAT</h6>
                    <table class="table table-sm table-bordered small mb-3">
                        <thead class="table-light"><tr><th>Chain</th><th>Out. Interface</th><th>Action</th><th>Status</th><th>Comment</th></tr></thead>
                        <tbody>
                            <?php if (empty($fwNat)): ?>
                                <tr><td colspan="5" class="text-center text-muted">Belum ada NAT rule.</td></tr>
                            <?php else: foreach ($fwNat as $f): ?>
                                <tr>
                                    <td><?= esc($f['chain'] ?? '') ?></td>
                                    <td><?= esc($f['out_interface'] ?? '-') ?></td>
                                    <td><span class="badge bg-info text-dark"><?= esc($f['action'] ?? '') ?></span></td>
                                    <td><?= ! empty($f['disabled']) ? '<span class="badge bg-secondary">X</span>' : '<span class="badge bg-success">Aktif</span>' ?></td>
                                    <td><?= esc($f['comment'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>

                    <h6 class="small fw-bold text-primary">Firewall Filter Rules (<?= count($fwFilter) ?>)</h6>
                    <table class="table table-sm table-bordered small mb-0">
                        <thead class="table-light"><tr><th>Chain</th><th>Action</th><th>Protocol/Port</th><th>Comment</th></tr></thead>
                        <tbody>
                            <?php if (empty($fwFilter)): ?>
                                <tr><td colspan="4" class="text-center text-muted">Tidak ada filter rule.</td></tr>
                            <?php else: foreach ($fwFilter as $f): ?>
                                <tr><td><?= esc($f['chain'] ?? '') ?></td><td><?= esc($f['action'] ?? '') ?></td><td><?= esc(($f['protocol'] ?? 'any') . (! empty($f['dst_port']) ? ':' . $f['dst_port'] : '')) ?></td><td><?= esc($f['comment'] ?? '') ?></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 7. Queues -->
                <div class="tab-pane fade" id="ro-queues">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped small mb-0">
                            <thead class="table-light"><tr><th>Name</th><th>Target</th><th>Max Limit</th><th>Status</th><th>Comment</th></tr></thead>
                            <tbody>
                                <?php if (empty($parsed['queues'])): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">Belum ada Simple Queue.</td></tr>
                                <?php else: foreach ($parsed['queues'] as $q): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($q['name'] ?? '') ?></td>
                                        <td><code><?= esc($q['target'] ?? '') ?></code></td>
                                        <td><span class="badge bg-primary"><?= esc($q['max_limit'] ?? '') ?></span></td>
                                        <td><?= ! empty($q['disabled']) ? '<span class="badge bg-secondary">X</span>' : '<span class="badge bg-success">Aktif</span>' ?></td>
                                        <td><?= esc($q['comment'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 8. Topologi & PC (Visual Read-Only) -->
                <div class="tab-pane fade" id="ro-topo">
                    <?php
                    $topo      = is_array($parsed['topology'] ?? null) ? $parsed['topology'] : [];
                    $topoNodes = is_array($topo['nodes'] ?? null) ? $topo['nodes'] : [];
                    $topoLinks = is_array($topo['links'] ?? null) ? $topo['links'] : [];
                    $topoPcs   = is_array($topo['pcs'] ?? null) ? $topo['pcs'] : [];
                    $nodeMap   = [];
                    foreach ($topoNodes as $n) {
                        if (is_array($n) && ! empty($n['id'])) {
                            $nodeMap[(string) $n['id']] = $n;
                        }
                    }
                    $iconMap = [
                        'isp'    => 'bi-cloud-fill text-info',
                        'router' => 'bi-router-fill text-info',
                        'switch' => 'bi-hdd-network text-light',
                        'pc'     => 'bi-pc-display text-warning',
                        'ap'     => 'bi-wifi text-success',
                    ];
                    ?>
                    <?php if (! empty($topoNodes)): ?>
                        <div class="rounded overflow-auto mb-3 p-2" style="background:#0f172a;border:1px solid #334155;">
                            <div style="position:relative;width:720px;height:340px;margin:0 auto;background-image:radial-gradient(rgba(148,163,184,.16) 1px,transparent 1px);background-size:20px 20px;">
                                <svg viewBox="0 0 720 340" style="position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:1;">
                                    <?php foreach ($topoLinks as $l):
                                        $nA = $nodeMap[(string) ($l['from'] ?? '')] ?? null;
                                        $nB = $nodeMap[(string) ($l['to'] ?? '')] ?? null;
                                        if (! $nA || ! $nB) continue;
                                        $x1 = (int) ($nA['x'] ?? 0) + 75;
                                        $y1 = (int) ($nA['y'] ?? 0) + 38;
                                        $x2 = (int) ($nB['x'] ?? 0) + 75;
                                        $y2 = (int) ($nB['y'] ?? 0) + 38;
                                        $connected = ! empty($l['connected']);
                                        $stroke = $connected ? '#22c55e' : '#64748b';
                                        $dash = $connected ? '' : 'stroke-dasharray="6 5"';
                                        $mx = ($x1 + $x2) / 2;
                                        $my = ($y1 + $y2) / 2 - 6;
                                    ?>
                                        <line x1="<?= $x1 ?>" y1="<?= $y1 ?>" x2="<?= $x2 ?>" y2="<?= $y2 ?>" stroke="<?= $stroke ?>" stroke-width="3" <?= $dash ?> />
                                        <text x="<?= $mx ?>" y="<?= $my ?>" text-anchor="middle" fill="#e2e8f0" font-size="10.5" font-family="Consolas,monospace" font-weight="700"><?= esc(($l['fromPort'] ?? '') . ' ↔ ' . ($l['toPort'] ?? '')) ?></text>
                                    <?php endforeach; ?>
                                </svg>
                                <?php foreach ($topoNodes as $n):
                                    $nType = (string) ($n['type'] ?? 'pc');
                                    $nId   = (string) ($n['id'] ?? '');
                                    $icon  = $iconMap[$nType] ?? 'bi-hdd text-light';
                                    $pcInfo = $topoPcs[$nId] ?? null;
                                ?>
                                    <div style="position:absolute;z-index:2;left:<?= (int) ($n['x'] ?? 0) ?>px;top:<?= (int) ($n['y'] ?? 0) ?>px;width:150px;background:#1e293b;border:2px solid #475569;border-radius:10px;padding:8px;text-align:center;color:#f8fafc;">
                                        <div class="fs-4 lh-1 mb-1"><i class="bi <?= esc($icon) ?>"></i></div>
                                        <div class="small fw-bold text-truncate"><?= esc($n['label'] ?? $nId) ?></div>
                                        <?php if ($nType === 'pc' && is_array($pcInfo)): ?>
                                            <div class="text-info font-monospace" style="font-size:0.68rem;"><?= esc(($pcInfo['ip'] ?? '') ?: 'No IP') ?> (<?= esc(strtoupper((string) ($pcInfo['mode'] ?? 'dhcp'))) ?>)</div>
                                        <?php elseif ($nType === 'router'): ?>
                                            <div class="text-white-50" style="font-size:0.68rem;"><?= esc($config['identity'] ?? 'MikroTik') ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if (! empty($topoPcs)): ?>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered small mb-0">
                                    <thead class="table-light"><tr><th>PC Client</th><th>Mode</th><th>IP Address</th><th>Mask</th><th>Gateway</th><th>DNS</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($topoPcs as $pc): ?>
                                            <tr>
                                                <td class="fw-semibold"><?= esc($pc['name'] ?? '-') ?></td>
                                                <td><span class="badge bg-info text-dark text-uppercase"><?= esc($pc['mode'] ?? '-') ?></span></td>
                                                <td><code><?= esc(($pc['ip'] ?? '') ?: '-') ?></code></td>
                                                <td><code><?= esc(($pc['mask'] ?? '') ?: '-') ?></code></td>
                                                <td><code><?= esc(($pc['gateway'] ?? '') ?: '-') ?></code></td>
                                                <td><code><?= esc(($pc['dns'] ?? '') ?: '-') ?></code></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="alert alert-light border small mb-3">Tidak ada node topologi visual yang tersimpan.</div>
                    <?php endif; ?>

                    <details>
                        <summary class="small text-muted" style="cursor:pointer;">Lihat JSON Mentah Topologi &amp; PC</summary>
                        <pre class="m-0 mt-2 p-3 bg-dark text-light rounded small" style="max-height: 220px; overflow:auto;"><?= esc(json_encode($parsed['topology'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                    </details>
                </div>
            </div>
        </div>
    </div>

    <!-- PANEL PENILAIAN & CATATAN GURU -->
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-person-badge me-2 text-primary"></i>Informasi Siswa</h6>
            </div>
            <div class="card-body small">
                <div class="mb-2"><strong>Nama:</strong> <?= esc($submission['nama_siswa']) ?></div>
                <div class="mb-2"><strong>NIS:</strong> <?= esc($submission['nis_nip'] ?? '-') ?></div>
                <div class="mb-2"><strong>Kelas:</strong> <?= esc($submission['kelas'] ?? '-') ?></div>
                <div class="mb-2"><strong>Status:</strong> <span class="badge bg-info text-dark text-uppercase"><?= esc($submission['status']) ?></span></div>
                <div><strong>Dikumpulkan:</strong> <?= esc($submission['submitted_at'] ?? '-') ?></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-award me-2 text-success"></i>Form Nilai &amp; Catatan Guru</h6>
            </div>
            <div class="card-body">
                <form action="<?= site_url('guru/submissions/' . $submission['id'] . '/grade') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="skor" class="form-label fw-medium">Skor Akhir (0 - 100)</label>
                        <input type="number" min="0" max="100" class="form-control" id="skor" name="skor" value="<?= esc(old('skor', $submission['skor'] ?? $autoGrade['skor'])) ?>" required>
                        <div class="form-text">Rekomendasi Auto-Check: <strong><?= (int) $autoGrade['skor'] ?>/100</strong></div>
                    </div>
                    <div class="mb-3">
                        <label for="catatan_guru" class="form-label fw-medium">Catatan Guru</label>
                        <textarea class="form-control" id="catatan_guru" name="catatan_guru" rows="5" placeholder="Berikan umpan balik konfigurasi untuk siswa..."><?= esc(old('catatan_guru', $submission['catatan_guru'] ?? $autoGrade['summary'])) ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-success w-100 fw-semibold">
                        <i class="bi bi-check-circle me-1"></i>Simpan Nilai &amp; Catatan
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
