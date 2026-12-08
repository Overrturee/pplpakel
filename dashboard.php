<?php
require_once 'koneksi.php';

wajibRole('admin');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Ambil seluruh 20 kamar berurutan A01-B10
$stmtKamar = $pdo->query(
    'SELECT k.*, p.no_hp, p.jenis_kelamin AS gender_penghuni
     FROM `kamar_kos` k
     LEFT JOIN `penyewa` p ON k.id_penghuni = p.id_penghuni
     ORDER BY k.nomor_kamar ASC'
);
$daftarKamar = $stmtKamar->fetchAll();

// Hitung KPI & siapkan data terproses
$totalTerisi = 0;
$totalKosong = 0;
$totalPending = 0;
$totalDenda = 0;
$sayapA = [];
$sayapB = [];

foreach ($daftarKamar as &$k) {
    $dendaInfo = hitungDenda($k['tgl_keluar'], $k['status_bayar'], (int) $k['harga']);
    $k['denda_info'] = $dendaInfo;

    if ($k['status'] === 'terisi') {
        $totalTerisi++;
        if ($k['status_bayar'] === 'pending') {
            $totalPending++;
        }
        if ($dendaInfo['kena_denda']) {
            $totalDenda++;
        }
    } else {
        $totalKosong++;
    }

    if ($k['zona_gender'] === 'pria') {
        $sayapA[] = $k;
    } else {
        $sayapB[] = $k;
    }
}
unset($k);

// Ambil daftar laporan kendala (UC-07)
$stmtKendala = $pdo->query(
    'SELECT lk.*, p.nama_lengkap, p.no_hp
     FROM `laporan_kendala` lk
     INNER JOIN `penyewa` p ON lk.id_penghuni = p.id_penghuni
     ORDER BY
         CASE lk.status_laporan
             WHEN "Menunggu Penanganan" THEN 1
             WHEN "Sedang Dikerjakan Teknisi" THEN 2
             ELSE 3
         END ASC,
         lk.tanggal_lapor DESC'
);
$daftarKendala = $stmtKendala->fetchAll();

$tiketAktif = 0;
foreach ($daftarKendala as $lk) {
    if ($lk['status_laporan'] !== 'Selesai Diperbaiki') {
        $tiketAktif++;
    }
}

$activeTab = ($_GET['tab'] ?? 'denah') === 'kendala' ? 'kendala' : 'denah';
$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pengelola — KosKu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="dashboard.php" class="brand">
                <span class="brand-monogram">KK</span>
                <span>KosKu</span>
                <span class="brand-sub">Panel Pengelola</span>
            </a>
            <div class="topbar-actions">
                <span class="session-pill">
                    <?= lucideIcon('user', 14) ?>
                    <span><?= e($_SESSION['nama_lengkap'] ?? $_SESSION['user']) ?></span>
                </span>
                <a href="logout.php" class="btn btn-secondary btn-sm">
                    <?= lucideIcon('log-out', 15) ?>
                    <span>Keluar</span>
                </a>
            </div>
        </div>
    </header>

    <main class="admin-container">
        <?php if ($flash): ?>
            <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : 'alert-success' ?>" role="status">
                <?= lucideIcon($flash['type'] === 'error' ? 'alert-triangle' : 'check-circle', 18) ?>
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 class="page-title">Buku Besar Hunian &amp; Tagihan</h1>
                <p class="page-subtitle">Pantau 20 unit kamar Sayap A (Pria) dan Sayap B (Wanita) secara langsung.</p>
            </div>
            <a href="tambah.php" class="btn btn-primary">
                <?= lucideIcon('plus', 16) ?>
                <span>Plotting Penghuni</span>
            </a>
        </div>

        <!-- KPI Strip (4 Metrik Kompak dengan Tint Lembut) -->
        <section class="kpi-strip" aria-label="Ringkasan Operasional">
            <div class="kpi-card kpi-card--okupansi">
                <div class="kpi-label">
                    <span>Okupansi</span>
                    <?= lucideIcon('bed-double', 15) ?>
                </div>
                <div class="kpi-value"><?= $totalTerisi ?>/20</div>
                <div class="kpi-meta">Kamar terisi aktif</div>
            </div>

            <div class="kpi-card kpi-card--kosong">
                <div class="kpi-label">
                    <span>Kamar Kosong</span>
                    <?= lucideIcon('door-open', 15) ?>
                </div>
                <div class="kpi-value"><?= $totalKosong ?></div>
                <div class="kpi-meta">Unit siap huni</div>
            </div>

            <div class="kpi-card kpi-card--pending">
                <div class="kpi-label">
                    <span>Tagihan Pending</span>
                    <?= lucideIcon('credit-card', 15) ?>
                </div>
                <div class="kpi-value"><?= $totalPending ?></div>
                <div class="kpi-meta"><?= $totalDenda > 0 ? $totalDenda . ' unit kena denda 5%' : 'Tidak ada denda aktif' ?></div>
            </div>

            <div class="kpi-card kpi-card--kendala">
                <div class="kpi-label">
                    <span>Tiket Kendala Aktif</span>
                    <?= lucideIcon('wrench', 15) ?>
                </div>
                <div class="kpi-value"><?= $tiketAktif ?></div>
                <div class="kpi-meta">Laporan belum selesai</div>
            </div>
        </section>

        <!-- Toolbar: Filter + Dual View Toggle + Tab Kendala -->
        <div class="toolbar">
            <div class="filter-pills" id="filterBar" role="group" aria-label="Filter Kamar">
                <button type="button" class="filter-pill is-active" data-filter="all">Semua (20)</button>
                <button type="button" class="filter-pill" data-filter="pria">Zona Pria (10)</button>
                <button type="button" class="filter-pill" data-filter="wanita">Zona Wanita (10)</button>
                <button type="button" class="filter-pill" data-filter="kosong">Kosong (<?= $totalKosong ?>)</button>
                <button type="button" class="filter-pill" data-filter="terisi">Terisi (<?= $totalTerisi ?>)</button>
                <button type="button" class="filter-pill" data-filter="denda">Kena Denda (<?= $totalDenda ?>)</button>
            </div>

            <div class="view-tabs" role="tablist" aria-label="Mode Tampilan">
                <button type="button" class="view-tab <?= $activeTab === 'denah' ? 'is-active' : '' ?>" data-view="denah" role="tab">
                    <?= lucideIcon('layout-grid', 15) ?>
                    <span>Denah Visual</span>
                </button>
                <button type="button" class="view-tab" data-view="tabel" role="tab">
                    <?= lucideIcon('table', 15) ?>
                    <span>Tabel Operasional</span>
                </button>
                <button type="button" class="view-tab <?= $activeTab === 'kendala' ? 'is-active' : '' ?>" data-view="kendala" role="tab">
                    <?= lucideIcon('wrench', 15) ?>
                    <span>Tiket Kendala (<?= $tiketAktif ?>)</span>
                </button>
            </div>
        </div>

        <!-- VIEW 1: Denah Visual 20 Kamar -->
        <section id="viewDenah" class="<?= $activeTab === 'denah' ? '' : 'is-hidden' ?>">
            <div class="wings-grid">
                <!-- Sayap A: Pria -->
                <div class="wing-panel" data-wing="pria">
                    <div class="wing-header">
                        <div class="wing-title">
                            <span class="badge badge-zona-a">Zona A</span>
                            <span>Sayap Pria (A01&ndash;A10)</span>
                        </div>
                        <span class="mono" style="font-size: 0.75rem; color: var(--ink-muted);">10 Unit</span>
                    </div>
                    <div class="wing-preview-row wing-preview-row--pria">
                        <img src="assets/img/male.jpg" alt="Preview kamar Zona A Pria" class="wing-preview-thumb" loading="lazy" onerror="this.style.display='none'">
                        <div class="wing-preview-text">
                            <strong>Tipe Unit Sayap A (Khusus Pria)</strong>
                            <span>Kamar A01&ndash;A10 dengan meja belajar, lemari, dan AC.</span>
                        </div>
                    </div>
                    <div class="room-grid-5x2">
                        <?php foreach ($sayapA as $k):
                            $di = $k['denda_info'];
                            $isTerisi = $k['status'] === 'terisi';
                            $isDenda = $isTerisi && $di['kena_denda'];
                            $tileClass = 'room-tile room-tile--pria' . ($isDenda ? ' room-tile--denda' : '');
                        ?>
                            <article
                                class="<?= $tileClass ?>"
                                data-zona="pria"
                                data-status="<?= e($k['status']) ?>"
                                data-denda="<?= $isDenda ? '1' : '0' ?>"
                            >
                                <div class="room-tile-top">
                                    <span class="room-code"><?= e($k['nomor_kamar']) ?></span>
                                    <?php if (!$isTerisi): ?>
                                        <span class="badge badge-aman">Tersedia</span>
                                    <?php elseif ($isDenda): ?>
                                        <span class="badge badge-bahaya">Denda 5%</span>
                                    <?php elseif ($k['status_bayar'] === 'lunas'): ?>
                                        <span class="badge badge-aman">Lunas</span>
                                    <?php elseif ($di['mendekati_jatuh_tempo'] || $di['dalam_grace_period']): ?>
                                        <span class="badge badge-peringatan">
                                            <?= $di['sisa_hari'] >= 0 ? 'H-' . $di['sisa_hari'] : 'Lewat ' . $di['hari_terlambat'] . 'h' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-peringatan">Pending</span>
                                    <?php endif; ?>
                                </div>

                                <div class="room-tile-body">
                                    <?php if ($isTerisi): ?>
                                        <div class="room-tenant-name" title="<?= e($k['nama_penghuni']) ?>">
                                            <?= e($k['nama_penghuni']) ?>
                                        </div>
                                        <div class="room-meta">
                                            <?= e(ucfirst((string) $k['tipe_sewa'])) ?> &bull; s.d. <span class="mono"><?= e(formatTanggal($k['tgl_keluar'])) ?></span>
                                            <?php if (empty($k['id_penghuni'])): ?>
                                                &bull; <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>#hubungkan-akun" style="color: var(--accent-primary); font-weight: 600;">Hubungkan Akun</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="room-empty-label">Kamar kosong siap huni</div>
                                    <?php endif; ?>
                                </div>

                                <div class="room-tile-footer">
                                    <?php if ($isTerisi): ?>
                                        <span class="mono" style="font-size: 0.8125rem; font-weight: 600;">
                                            <?= e(formatRupiah($di['total_tagihan'])) ?>
                                        </span>
                                        <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-secondary btn-sm">Kelola</a>
                                    <?php else: ?>
                                        <span class="mono" style="font-size: 0.75rem; color: var(--ink-muted);">Rp0</span>
                                        <a href="tambah.php?kamar=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-primary btn-sm">Isi Kamar</a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Sayap B: Wanita -->
                <div class="wing-panel" data-wing="wanita">
                    <div class="wing-header">
                        <div class="wing-title">
                            <span class="badge badge-zona-b">Zona B</span>
                            <span>Sayap Wanita (B01&ndash;B10)</span>
                        </div>
                        <span class="mono" style="font-size: 0.75rem; color: var(--ink-muted);">10 Unit</span>
                    </div>
                    <div class="wing-preview-row wing-preview-row--wanita">
                        <img src="assets/img/female.jpg" alt="Preview kamar Zona B Wanita" class="wing-preview-thumb" loading="lazy" onerror="this.style.display='none'">
                        <div class="wing-preview-text">
                            <strong>Tipe Unit Sayap B (Khusus Wanita)</strong>
                            <span>Kamar B01&ndash;B10 dengan area khusus wanita dan fasilitas lengkap.</span>
                        </div>
                    </div>
                    <div class="room-grid-5x2">
                        <?php foreach ($sayapB as $k):
                            $di = $k['denda_info'];
                            $isTerisi = $k['status'] === 'terisi';
                            $isDenda = $isTerisi && $di['kena_denda'];
                            $tileClass = 'room-tile room-tile--wanita' . ($isDenda ? ' room-tile--denda' : '');
                        ?>
                            <article
                                class="<?= $tileClass ?>"
                                data-zona="wanita"
                                data-status="<?= e($k['status']) ?>"
                                data-denda="<?= $isDenda ? '1' : '0' ?>"
                            >
                                <div class="room-tile-top">
                                    <span class="room-code"><?= e($k['nomor_kamar']) ?></span>
                                    <?php if (!$isTerisi): ?>
                                        <span class="badge badge-aman">Tersedia</span>
                                    <?php elseif ($isDenda): ?>
                                        <span class="badge badge-bahaya">Denda 5%</span>
                                    <?php elseif ($k['status_bayar'] === 'lunas'): ?>
                                        <span class="badge badge-aman">Lunas</span>
                                    <?php elseif ($di['mendekati_jatuh_tempo'] || $di['dalam_grace_period']): ?>
                                        <span class="badge badge-peringatan">
                                            <?= $di['sisa_hari'] >= 0 ? 'H-' . $di['sisa_hari'] : 'Lewat ' . $di['hari_terlambat'] . 'h' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-peringatan">Pending</span>
                                    <?php endif; ?>
                                </div>

                                <div class="room-tile-body">
                                    <?php if ($isTerisi): ?>
                                        <div class="room-tenant-name" title="<?= e($k['nama_penghuni']) ?>">
                                            <?= e($k['nama_penghuni']) ?>
                                        </div>
                                        <div class="room-meta">
                                            <?= e(ucfirst((string) $k['tipe_sewa'])) ?> &bull; s.d. <span class="mono"><?= e(formatTanggal($k['tgl_keluar'])) ?></span>
                                            <?php if (empty($k['id_penghuni'])): ?>
                                                &bull; <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>#hubungkan-akun" style="color: var(--accent-primary); font-weight: 600;">Hubungkan Akun</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="room-empty-label">Kamar kosong siap huni</div>
                                    <?php endif; ?>
                                </div>

                                <div class="room-tile-footer">
                                    <?php if ($isTerisi): ?>
                                        <span class="mono" style="font-size: 0.8125rem; font-weight: 600;">
                                            <?= e(formatRupiah($di['total_tagihan'])) ?>
                                        </span>
                                        <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-secondary btn-sm">Kelola</a>
                                    <?php else: ?>
                                        <span class="mono" style="font-size: 0.75rem; color: var(--ink-muted);">Rp0</span>
                                        <a href="tambah.php?kamar=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-primary btn-sm">Isi Kamar</a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- VIEW 2: Tabel Operasional -->
        <section id="viewTabel" class="is-hidden">
            <div class="table-wrap">
                <table class="ledger-table">
                    <thead>
                        <tr>
                            <th>Kamar</th>
                            <th>Zona</th>
                            <th>Penghuni</th>
                            <th>Tipe Sewa</th>
                            <th>Jatuh Tempo</th>
                            <th>Total Tagihan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftarKamar as $k):
                            $di = $k['denda_info'];
                            $isTerisi = $k['status'] === 'terisi';
                            $isDenda = $isTerisi && $di['kena_denda'];
                        ?>
                            <tr
                                data-zona="<?= e($k['zona_gender']) ?>"
                                data-status="<?= e($k['status']) ?>"
                                data-denda="<?= $isDenda ? '1' : '0' ?>"
                            >
                                <td class="mono" style="font-weight: 600;"><?= e($k['nomor_kamar']) ?></td>
                                <td>
                                    <span class="badge <?= $k['zona_gender'] === 'pria' ? 'badge-zona-a' : 'badge-zona-b' ?>">
                                        <?= $k['zona_gender'] === 'pria' ? 'Pria' : 'Wanita' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isTerisi): ?>
                                        <strong><?= e($k['nama_penghuni']) ?></strong>
                                        <?php if (empty($k['id_penghuni'])): ?>
                                            <span class="badge badge-neutral" style="margin-left: 4px;">Non-Member</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="color: var(--ink-muted);">Kosong</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $isTerisi ? e(ucfirst((string) $k['tipe_sewa'])) : '-' ?></td>
                                <td class="mono"><?= $isTerisi ? e(formatTanggal($k['tgl_keluar'])) : '-' ?></td>
                                <td class="mono">
                                    <?php if ($isTerisi): ?>
                                        <?= e(formatRupiah($di['total_tagihan'])) ?>
                                        <?php if ($isDenda): ?>
                                            <span class="badge badge-bahaya" style="margin-left: 4px;">+Denda <?= e(formatRupiah($di['denda'])) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$isTerisi): ?>
                                        <span class="badge badge-aman">Tersedia</span>
                                    <?php elseif ($isDenda): ?>
                                        <span class="badge badge-bahaya">Tunggakan &amp; Denda</span>
                                    <?php elseif ($k['status_bayar'] === 'lunas'): ?>
                                        <span class="badge badge-aman">Lunas</span>
                                    <?php else: ?>
                                        <span class="badge badge-peringatan">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isTerisi): ?>
                                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                            <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-secondary btn-sm">Kelola</a>
                                            <?php if (empty($k['id_penghuni'])): ?>
                                                <a href="edit.php?id=<?= e(urlencode($k['nomor_kamar'])) ?>#hubungkan-akun" class="btn btn-primary btn-sm">Hubungkan Akun</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <a href="tambah.php?kamar=<?= e(urlencode($k['nomor_kamar'])) ?>" class="btn btn-primary btn-sm">Isi Kamar</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- VIEW 3: Panel Tindak Lanjut Tiket Kendala (UC-07) -->
        <section id="viewKendala" class="<?= $activeTab === 'kendala' ? '' : 'is-hidden' ?>">
            <div class="table-wrap">
                <table class="ledger-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Kamar</th>
                            <th>Penghuni</th>
                            <th>Kendala</th>
                            <th>Deskripsi</th>
                            <th>Status Penanganan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($daftarKendala)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--ink-muted); padding: 32px;">
                                    Belum ada laporan kendala fasilitas dari penghuni.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($daftarKendala as $lk):
                                $statusCls = 'badge-peringatan';
                                if ($lk['status_laporan'] === 'Sedang Dikerjakan Teknisi') {
                                    $statusCls = 'badge-zona-a';
                                } elseif ($lk['status_laporan'] === 'Selesai Diperbaiki') {
                                    $statusCls = 'badge-aman';
                                }
                            ?>
                                <tr>
                                    <td class="mono"><?= e(formatTanggal($lk['tanggal_lapor'])) ?></td>
                                    <td class="mono" style="font-weight: 600;"><?= e($lk['no_kamar']) ?></td>
                                    <td>
                                        <strong><?= e($lk['nama_lengkap']) ?></strong>
                                        <div class="mono" style="font-size: 0.75rem; color: var(--ink-muted);"><?= e($lk['no_hp']) ?></div>
                                    </td>
                                    <td><?= e($lk['jenis_kendala']) ?></td>
                                    <td style="max-width: 280px;"><?= $lk['deskripsi'] !== null && $lk['deskripsi'] !== '' ? e($lk['deskripsi']) : '-' ?></td>
                                    <td>
                                        <form method="POST" action="kendala.php" style="display: flex; gap: 8px; align-items: center;">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="aksi" value="update_status">
                                            <input type="hidden" name="id_laporan" value="<?= (int) $lk['id'] ?>">
                                            <select name="status_laporan" class="form-select" style="min-height: 34px; padding: 4px 8px; font-size: 0.8125rem;">
                                                <option value="Menunggu Penanganan" <?= $lk['status_laporan'] === 'Menunggu Penanganan' ? 'selected' : '' ?>>Menunggu Penanganan</option>
                                                <option value="Sedang Dikerjakan Teknisi" <?= $lk['status_laporan'] === 'Sedang Dikerjakan Teknisi' ? 'selected' : '' ?>>Sedang Dikerjakan Teknisi</option>
                                                <option value="Selesai Diperbaiki" <?= $lk['status_laporan'] === 'Selesai Diperbaiki' ? 'selected' : '' ?>>Selesai Diperbaiki</option>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                        </form>
                                        <div class="mt-12" style="margin-top: 6px;">
                                            <span class="badge <?= $statusCls ?>"><?= e($lk['status_laporan']) ?></span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        (function () {
            const filterButtons = document.querySelectorAll('#filterBar .filter-pill');
            const viewTabs = document.querySelectorAll('.view-tab');
            const viewDenah = document.getElementById('viewDenah');
            const viewTabel = document.getElementById('viewTabel');
            const viewKendala = document.getElementById('viewKendala');
            const filterBar = document.getElementById('filterBar');

            function applyFilter(filter) {
                const items = document.querySelectorAll('[data-zona][data-status]');
                items.forEach(function (el) {
                    const zona = el.getAttribute('data-zona');
                    const status = el.getAttribute('data-status');
                    const denda = el.getAttribute('data-denda');

                    let visible = true;
                    if (filter === 'pria') visible = (zona === 'pria');
                    else if (filter === 'wanita') visible = (zona === 'wanita');
                    else if (filter === 'kosong') visible = (status === 'kosong');
                    else if (filter === 'terisi') visible = (status === 'terisi');
                    else if (filter === 'denda') visible = (denda === '1');

                    el.classList.toggle('is-hidden', !visible);
                });

                // Sembunyikan wing panel yang tidak relevan saat filter zona
                const wingPria = document.querySelector('[data-wing="pria"]');
                const wingWanita = document.querySelector('[data-wing="wanita"]');
                if (wingPria && wingWanita) {
                    wingPria.classList.toggle('is-hidden', filter === 'wanita');
                    wingWanita.classList.toggle('is-hidden', filter === 'pria');
                }
            }

            filterButtons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    filterButtons.forEach(b => b.classList.remove('is-active'));
                    btn.classList.add('is-active');
                    applyFilter(btn.getAttribute('data-filter'));
                });
            });

            viewTabs.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    viewTabs.forEach(t => t.classList.remove('is-active'));
                    tab.classList.add('is-active');
                    const target = tab.getAttribute('data-view');

                    viewDenah.classList.toggle('is-hidden', target !== 'denah');
                    viewTabel.classList.toggle('is-hidden', target !== 'tabel');
                    viewKendala.classList.toggle('is-hidden', target !== 'kendala');
                    filterBar.style.visibility = (target === 'kendala') ? 'hidden' : 'visible';
                });
            });
        })();
    </script>
</body>
</html>
