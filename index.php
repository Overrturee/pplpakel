<?php
require_once 'koneksi.php';

cekSessionTimeout(false);

if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: dashboard.php');
        exit;
    }
    if ($_SESSION['role'] === 'penghuni') {
        header('Location: dashboard_penyewa.php');
        exit;
    }
}

// Query ketersediaan unit secara real-time (tanpa data pribadi penghuni demi privasi)
$stmtUnits = $pdo->query('SELECT nomor_kamar, zona_gender, status FROM `kamar_kos` ORDER BY nomor_kamar ASC');
$units = $stmtUnits->fetchAll();

$sayapA = [];
$sayapB = [];
$jumlahTersedia = 0;

foreach ($units as $u) {
    if ($u['status'] === 'kosong') {
        $jumlahTersedia++;
    }
    if ($u['zona_gender'] === 'pria') {
        $sayapA[] = $u;
    } else {
        $sayapB[] = $u;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KosKu — Sistem Manajemen Kos</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-monogram">KK</span>
                <span>KosKu</span>
                <span class="brand-sub">Sistem Manajemen Kos</span>
            </a>
            <div class="topbar-actions">
                <a href="register.php" class="btn btn-secondary btn-sm">Daftar Penyewa</a>
                <a href="login.php" class="btn btn-primary btn-sm">
                    <?= lucideIcon('log-in', 15) ?>
                    <span>Masuk</span>
                </a>
            </div>
        </div>
    </header>

    <main class="landing-main">
        <!-- Hero Section (Soft Linen Panel #F4F1EA) -->
        <section class="landing-hero-panel">
            <div class="landing-hero">
            <div>
                <div class="landing-eyebrow">
                    <?= lucideIcon('building', 14) ?>
                    <span>20 Kamar Terpisah Zona Pria &amp; Wanita</span>
                </div>
                <h1 class="landing-title">Hunian Kos Nyaman dengan Pengelolaan Teratur</h1>
                <p class="landing-desc">
                    Pantau ketersediaan kamar Sayap A dan Sayap B, cek rincian tagihan sewa bulanan atau tahunan, dan laporkan kendala fasilitas langsung dari satu portal.
                </p>
                <div class="landing-cta">
                    <a href="login.php" class="btn btn-primary btn-lg">
                        <?= lucideIcon('log-in', 17) ?>
                        <span>Masuk ke Portal</span>
                    </a>
                    <a href="register.php" class="btn btn-secondary btn-lg">
                        <?= lucideIcon('user-plus', 17) ?>
                        <span>Registrasi Penghuni</span>
                    </a>
                </div>
            </div>

            <div class="hero-visual-wrap">
                <div class="hero-visual-card">
                    <img src="assets/img/hero-room.jpg" alt="Ilustrasi kamar KosKu" loading="lazy" onerror="this.style.display='none'">
                    <div class="hero-live-badge">
                        <span class="live-dot" aria-hidden="true"></span>
                        <span class="mono"><?= $jumlahTersedia ?>/20 Kamar Tersedia</span>
                    </div>
                </div>

                <aside class="spec-ledger" aria-label="Ringkasan Unit Kos">
                    <div class="spec-ledger-head">Spesifikasi Unit &amp; Tarif Baku</div>
                    <div class="spec-row">
                        <span class="spec-key">Sayap A (Khusus Pria)</span>
                        <span class="spec-val">A01 &ndash; A10</span>
                    </div>
                    <div class="spec-row">
                        <span class="spec-key">Sayap B (Khusus Wanita)</span>
                        <span class="spec-val">B01 &ndash; B10</span>
                    </div>
                    <div class="spec-row">
                        <span class="spec-key">Tarif Sewa Bulanan</span>
                        <span class="spec-val"><?= e(formatRupiah(TARIF_BULANAN)) ?></span>
                    </div>
                    <div class="spec-row">
                        <span class="spec-key">Tarif Sewa Tahunan</span>
                        <span class="spec-val"><?= e(formatRupiah(TARIF_TAHUNAN)) ?></span>
                    </div>
                    <div class="spec-row">
                        <span class="spec-key">Masa Tenggang (Grace Period)</span>
                        <span class="spec-val">3 Hari &bull; 5% Denda</span>
                    </div>
                </aside>
            </div>
            </div>
        </section>

        <!-- Bento Grid Visual & Live Availability -->
        <section class="bento-section" aria-label="Fasilitas dan Ketersediaan Kamar">
            <div class="bento-grid">
                <div class="bento-media-col">
                    <article class="media-card">
                        <div class="media-card-thumb">
                            <img src="assets/img/male.jpg" alt="Ilustrasi kamar isometrik Sayap A Pria" loading="lazy" onerror="this.style.display='none'">
                        </div>
                        <div class="media-card-caption">
                            <span class="badge badge-zona-a" style="margin-bottom: 6px;">Sayap A &bull; Pria</span>
                            <strong>Kamar Zona A (<span class="mono">A01–A10</span>)</strong>
                            <span>Dilengkapi tempat tidur, meja belajar, lemari, dan sirkulasi udara nyaman.</span>
                        </div>
                    </article>

                    <article class="media-card">
                        <div class="media-card-thumb">
                            <img src="assets/img/female.jpg" alt="Ilustrasi kamar isometrik Sayap B Wanita" loading="lazy" onerror="this.style.display='none'">
                        </div>
                        <div class="media-card-caption">
                            <span class="badge badge-zona-b" style="margin-bottom: 6px;">Sayap B &bull; Wanita</span>
                            <strong>Kamar Zona B (<span class="mono">B01–B10</span>)</strong>
                            <span>Area khusus wanita dengan pencahayaan hangat, AC, dan kamar mandi dalam.</span>
                        </div>
                    </article>
                </div>

                <div class="availability-panel">
                    <div class="availability-head">
                        <h2 style="font-size: 0.9375rem;">Ketersediaan Unit Real-Time</h2>
                        <span class="badge badge-aman mono"><?= $jumlahTersedia ?> Unit Kosong</span>
                    </div>

                    <div>
                        <div class="availability-wing-label">
                            <span>Sayap A &mdash; Zona Pria</span>
                            <span class="mono">A01&ndash;A10</span>
                        </div>
                        <div class="unit-mini-grid">
                            <?php foreach ($sayapA as $u): ?>
                                <div class="unit-mini-cell <?= $u['status'] === 'kosong' ? 'unit-mini-cell--kosong' : 'unit-mini-cell--terisi' ?>">
                                    <?= e($u['nomor_kamar']) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <div class="availability-wing-label">
                            <span>Sayap B &mdash; Zona Wanita</span>
                            <span class="mono">B01&ndash;B10</span>
                        </div>
                        <div class="unit-mini-grid">
                            <?php foreach ($sayapB as $u): ?>
                                <div class="unit-mini-cell <?= $u['status'] === 'kosong' ? 'unit-mini-cell--kosong' : 'unit-mini-cell--terisi' ?>">
                                    <?= e($u['nomor_kamar']) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="availability-legend">
                        <span class="legend-item">
                            <span class="legend-swatch legend-swatch--kosong"></span>
                            <span>Tersedia</span>
                        </span>
                        <span class="legend-item">
                            <span class="legend-swatch legend-swatch--terisi"></span>
                            <span>Terisi</span>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Fasilitas Kos & Tata Tertib Kos -->
        <section class="info-columns" aria-label="Fasilitas dan Tata Tertib Kos">
            <article class="card">
                <div class="card-header">
                    <h2 style="font-size: 1rem;">Fasilitas Kos</h2>
                    <span class="badge badge-aman">Siap Huni</span>
                </div>
                <div class="card-body">
                    <ul class="info-list">
                        <li>
                            <?= lucideIcon('check-circle', 16) ?>
                            <span><strong>Kamar Terpisah Zona:</strong> Sayap A (<span class="mono">A01–A10</span>) khusus pria dan Sayap B (<span class="mono">B01–B10</span>) khusus wanita.</span>
                        </li>
                        <li>
                            <?= lucideIcon('check-circle', 16) ?>
                            <span><strong>Fasilitas Dasar Lengkap:</strong> Tempat tidur, lemari pakaian, AC, pencahayaan memadai, dan kamar mandi dalam.</span>
                        </li>
                        <li>
                            <?= lucideIcon('check-circle', 16) ?>
                            <span><strong>Akses Wi-Fi &amp; Area Parkir:</strong> Koneksi internet bersama dan area parkir kendaraan penghuni yang tertata.</span>
                        </li>
                        <li>
                            <?= lucideIcon('check-circle', 16) ?>
                            <span><strong>Layanan Perbaikan Cepat:</strong> Keluhan lampu, air, AC, atau kunci dapat dilaporkan langsung melalui portal penghuni.</span>
                        </li>
                    </ul>
                </div>
            </article>

            <article class="card">
                <div class="card-header">
                    <h2 style="font-size: 1rem;">Tata Tertib Kos</h2>
                    <span class="badge badge-neutral">Wajib Dipatuhi</span>
                </div>
                <div class="card-body">
                    <ul class="info-list">
                        <li>
                            <?= lucideIcon('shield-alert', 16) ?>
                            <span><strong>Kepatuhan Zonasi Gender:</strong> Penghuni pria dilarang memasuki area kamar Sayap B (wanita), begitu pula sebaliknya.</span>
                        </li>
                        <li>
                            <?= lucideIcon('clock', 16) ?>
                            <span><strong>Batas Jam Kunjungan Tamu:</strong> Tamu hanya diperkenankan berkunjung di area lobi/ruang tamu hingga pukul <span class="mono">21:00</span> WIB.</span>
                        </li>
                        <li>
                            <?= lucideIcon('credit-card', 16) ?>
                            <span><strong>Pembayaran &amp; Masa Tenggang:</strong> Tagihan jatuh tempo memiliki masa tenggang <span class="mono">3</span> hari; lewat dari itu dikenakan denda <span class="mono">5%</span>.</span>
                        </li>
                        <li>
                            <?= lucideIcon('check-circle', 16) ?>
                            <span><strong>Kebersihan &amp; Ketenangan:</strong> Menjaga kebersihan kamar serta ketenangan lingkungan kos bersama seluruh penghuni.</span>
                        </li>
                    </ul>
                </div>
            </article>
        </section>

        <!-- Strip Alur 3 Langkah (Dark Band Deep Forest Slate #1E2923) -->
        <section class="steps-band" aria-label="Alur Penggunaan KosKu">
            <h2 class="steps-band-title">Alur Penggunaan KosKu</h2>
            <div class="steps-strip">
                <div class="step-card">
                    <span class="step-num">01</span>
                    <h3>Daftar Akun Mandiri</h3>
                    <p>Calon penghuni membuat akun melalui formulir registrasi dengan memilih jenis kelamin sesuai identitas.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">02</span>
                    <h3>Penempatan Zona oleh Admin</h3>
                    <p>Pengelola menempatkan penghuni ke kamar kosong Sayap A atau Sayap B dengan validasi zonasi otomatis.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">03</span>
                    <h3>Portal Tagihan &amp; Lapor Kendala</h3>
                    <p>Penghuni memantau jatuh tempo, rincian biaya, nomor rekening transfer, dan mengirim tiket perbaikan.</p>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="site-footer-inner">
            <span>KosKu &mdash; Sistem Manajemen Kos</span>
            <span class="mono">20 Unit &bull; Zona A (Pria) &amp; Zona B (Wanita)</span>
        </div>
    </footer>
</body>
</html>
