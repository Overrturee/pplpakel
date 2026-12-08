<?php
require_once 'koneksi.php';

wajibRole('penghuni');

$idPenghuni = (int) $_SESSION['user_id'];
$namaLengkap = (string) ($_SESSION['nama_lengkap'] ?? $_SESSION['user']);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// BR-08: Penghuni hanya dapat mengakses data kamarnya sendiri
$stmtKamar = $pdo->prepare("SELECT * FROM `kamar_kos` WHERE id_penghuni = ? AND status = 'terisi' LIMIT 1");
$stmtKamar->execute([$idPenghuni]);
$dataKamar = $stmtKamar->fetch();

$dendaInfo = null;
$riwayatKendala = [];

// Query ringkasan kamar kosong per zona (tanpa data pribadi penghuni lain)
$stmtKosong = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'kosong' THEN 1 ELSE 0 END) AS total_kosong,
        SUM(CASE WHEN status = 'kosong' AND zona_gender = 'pria' THEN 1 ELSE 0 END) AS kosong_pria,
        SUM(CASE WHEN status = 'kosong' AND zona_gender = 'wanita' THEN 1 ELSE 0 END) AS kosong_wanita
     FROM `kamar_kos`"
);
$ketersediaan = $stmtKosong->fetch() ?: ['total_kosong' => 0, 'kosong_pria' => 0, 'kosong_wanita' => 0];

$kodeReferral = 'KOSKU-' . str_pad((string) $idPenghuni, 3, '0', STR_PAD_LEFT);
$teksPromosi = 'Lagi cari kos nyaman dengan zona terpisah pria dan wanita? Cek KosKu! Masih ada '
    . (int) $ketersediaan['total_kosong']
    . ' kamar kosong (Tarif mulai ' . formatRupiah(TARIF_BULANAN) . '/bulan). Gunakan kode referral '
    . $kodeReferral . ' saat mendaftar dan hubungi pengelola di 0823-1114-9862.';

if ($dataKamar) {
    $dendaInfo = hitungDenda($dataKamar['tgl_keluar'], $dataKamar['status_bayar'], (int) $dataKamar['harga']);

    $stmtKendala = $pdo->prepare('SELECT * FROM `laporan_kendala` WHERE id_penghuni = ? ORDER BY tanggal_lapor DESC');
    $stmtKendala->execute([$idPenghuni]);
    $riwayatKendala = $stmtKendala->fetchAll();
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Penghuni — KosKu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner topbar-inner--narrow">
            <a href="dashboard_penyewa.php" class="brand">
                <span class="brand-monogram">KK</span>
                <span>KosKu</span>
                <span class="brand-sub">Portal Penghuni</span>
            </a>
            <div class="topbar-actions">
                <a href="logout.php" class="btn btn-secondary btn-sm">
                    <?= lucideIcon('log-out', 15) ?>
                    <span>Keluar</span>
                </a>
            </div>
        </div>
    </header>

    <main class="tenant-container">
        <?php if ($flash): ?>
            <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : 'alert-success' ?>" role="status">
                <?= lucideIcon($flash['type'] === 'error' ? 'alert-triangle' : 'check-circle', 18) ?>
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <section class="tenant-greeting">
            <h1>Halo, <?= e($namaLengkap) ?></h1>
            <p>Ringkasan unit kamar, status tagihan sewa, dan pelaporan fasilitas Anda.</p>
        </section>

        <?php if (!$dataKamar): ?>
            <!-- State Belum Di-plot (UC-05 Alt 2a) -->
            <section class="card">
                <div class="card-body" style="text-align: center; padding: 36px 20px;">
                    <div style="display: inline-flex; padding: 12px; border-radius: 50%; background: var(--bg-subtle); margin-bottom: 12px; color: var(--ink-secondary);">
                        <?= lucideIcon('door-open', 24) ?>
                    </div>
                    <h2 style="font-size: 1.125rem; margin-bottom: 8px;">Kamar Belum Diplot oleh Pengelola</h2>
                    <p style="font-size: 0.875rem; color: var(--ink-secondary); max-width: 46ch; margin: 0 auto 16px;">
                        Akun atas nama <strong><?= e($namaLengkap) ?></strong> belum dialokasikan ke unit kamar manapun. Hubungi pengelola kos untuk proses check-in kamar.
                    </p>
                    <div class="session-pill mono" style="display: inline-flex;">
                        Kontak Pengelola: 0823-1114-9862
                    </div>
                </div>
            </section>
        <?php else: ?>
            <?php
                $sisaHari = $dendaInfo['sisa_hari'];
                if ($dendaInfo['kena_denda']) {
                    $sisaBadgeClass = 'badge-bahaya';
                    $sisaLabel = 'Lewat ' . $dendaInfo['hari_terlambat'] . ' Hari (Denda 5%)';
                } elseif ($dendaInfo['dalam_grace_period']) {
                    $sisaBadgeClass = 'badge-peringatan';
                    $sisaLabel = 'Masa Tenggang (Lewat ' . $dendaInfo['hari_terlambat'] . ' Hari)';
                } elseif ($sisaHari >= 0 && $sisaHari <= 3) {
                    $sisaBadgeClass = 'badge-peringatan';
                    $sisaLabel = 'H-' . $sisaHari . ' Jatuh Tempo';
                } elseif ($sisaHari > 3) {
                    $sisaBadgeClass = 'badge-aman';
                    $sisaLabel = 'Aktif (Sisa ' . $sisaHari . ' Hari)';
                } else {
                    $sisaBadgeClass = 'badge-aman';
                    $sisaLabel = 'Lunas';
                }
            ?>

            <?php if ($dendaInfo['kena_denda']): ?>
                <div class="alert alert-danger" role="alert">
                    <?= lucideIcon('alert-triangle', 18) ?>
                    <span>
                        Tagihan Anda telah melewati masa tenggang 3 hari. Denda keterlambatan 5% sebesar
                        <strong class="mono"><?= e(formatRupiah($dendaInfo['denda'])) ?></strong> telah ditambahkan.
                    </span>
                </div>
            <?php elseif ($dendaInfo['dalam_grace_period']): ?>
                <div class="alert alert-warning" role="status">
                    <?= lucideIcon('clock', 18) ?>
                    <span>
                        Masa sewa telah jatuh tempo (lewat <?= $dendaInfo['hari_terlambat'] ?> dari 3 hari masa tenggang). Segera selesaikan pembayaran sebelum denda 5% berlaku.
                    </span>
                </div>
            <?php elseif ($dendaInfo['mendekati_jatuh_tempo']): ?>
                <div class="alert alert-warning" role="status">
                    <?= lucideIcon('clock', 18) ?>
                    <span>
                        Pengingat H-<?= $sisaHari ?>: Masa sewa kamar Anda akan berakhir pada <strong class="mono"><?= e(formatTanggal($dataKamar['tgl_keluar'])) ?></strong>.
                    </span>
                </div>
            <?php endif; ?>

            <!-- Boarding-Pass Style Room Card -->
            <section class="boarding-card" aria-label="Informasi Kamar">
                <div class="boarding-head">
                    <div>
                        <div class="boarding-room-label">Unit Kamar Anda</div>
                        <div class="boarding-room-code"><?= e($dataKamar['nomor_kamar']) ?></div>
                    </div>
                    <div class="boarding-badges">
                        <span class="badge <?= $dataKamar['zona_gender'] === 'pria' ? 'badge-zona-a' : 'badge-zona-b' ?>">
                            Zona <?= $dataKamar['zona_gender'] === 'pria' ? 'A (Pria)' : 'B (Wanita)' ?>
                        </span>
                        <span class="badge <?= $sisaBadgeClass ?> mono"><?= e($sisaLabel) ?></span>
                    </div>
                </div>

                <div class="boarding-perforation" aria-hidden="true"></div>

                <div class="boarding-dates">
                    <div>
                        <div class="boarding-date-label">Tanggal Masuk</div>
                        <div class="boarding-date-val"><?= e(formatTanggal($dataKamar['tgl_masuk'])) ?></div>
                    </div>
                    <div>
                        <div class="boarding-date-label">Jatuh Tempo</div>
                        <div class="boarding-date-val"><?= e(formatTanggal($dataKamar['tgl_keluar'])) ?></div>
                    </div>
                    <div>
                        <div class="boarding-date-label">Tipe Sewa</div>
                        <div class="boarding-date-val"><?= e(ucfirst((string) $dataKamar['tipe_sewa'])) ?></div>
                    </div>
                </div>

                <div style="padding: 0 20px 16px;">
                    <div class="room-banner-card" style="margin-bottom: 0;">
                        <img
                            src="assets/img/<?= $dataKamar['zona_gender'] === 'pria' ? 'male.jpg' : 'female.jpg' ?>"
                            alt="Ilustrasi kamar <?= e($dataKamar['nomor_kamar']) ?>"
                            loading="lazy"
                            onerror="this.style.display='none'"
                        >
                        <div class="room-banner-caption">
                            <span>Ilustrasi Unit <strong class="mono"><?= e($dataKamar['nomor_kamar']) ?></strong></span>
                            <span>Sayap <?= $dataKamar['zona_gender'] === 'pria' ? 'A (Pria)' : 'B (Wanita)' ?></span>
                        </div>
                    </div>
                </div>

                <div class="boarding-ledger">
                    <div class="ledger-line">
                        <span>Harga Pokok Sewa</span>
                        <span class="mono"><?= e(formatRupiah($dataKamar['harga'])) ?></span>
                    </div>
                    <div class="ledger-line">
                        <span>Denda Keterlambatan (5%)</span>
                        <span class="mono" style="color: <?= $dendaInfo['kena_denda'] ? 'var(--status-bahaya-text)' : 'var(--ink-muted)' ?>;">
                            <?= e(formatRupiah($dendaInfo['denda'])) ?>
                        </span>
                    </div>
                    <div class="ledger-line ledger-line--total">
                        <span>Total Tagihan</span>
                        <span class="mono"><?= e(formatRupiah($dendaInfo['total_tagihan'])) ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 12px;">
                        <span style="font-size: 0.8125rem; color: var(--ink-secondary);">Status Pembayaran</span>
                        <?php if ($dataKamar['status_bayar'] === 'lunas'): ?>
                            <span class="badge badge-aman">Lunas</span>
                        <?php else: ?>
                            <span class="badge badge-peringatan">Pending / Belum Lunas</span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Panduan Rekening Resmi -->
            <section class="card mb-20">
                <div class="card-header">
                    <h2 style="font-size: 1rem;">Rekening Pembayaran Resmi</h2>
                    <span class="badge badge-neutral">Transfer Bank</span>
                </div>
                <div class="card-body">
                    <div class="bank-grid">
                        <div class="bank-card">
                            <div class="bank-name">Bank BCA</div>
                            <div class="bank-number" id="rekBca">8012345678</div>
                            <div class="bank-owner">a.n. Admin KosKu</div>
                            <button type="button" class="btn btn-secondary btn-sm btn-copy" data-copy="8012345678" data-label="BCA">
                                <?= lucideIcon('copy', 14) ?>
                                <span>Salin No. Rekening</span>
                            </button>
                        </div>

                        <div class="bank-card">
                            <div class="bank-name">Bank Mandiri</div>
                            <div class="bank-number" id="rekMandiri">1050098765432</div>
                            <div class="bank-owner">a.n. Admin KosKu</div>
                            <button type="button" class="btn btn-secondary btn-sm btn-copy" data-copy="1050098765432" data-label="Mandiri">
                                <?= lucideIcon('copy', 14) ?>
                                <span>Salin No. Rekening</span>
                            </button>
                        </div>
                    </div>
                    <p class="form-hint mt-12">
                        Setelah melakukan transfer, konfirmasi bukti pembayaran ke pengelola (0823-1114-9862) agar status tagihan diperbarui menjadi Lunas.
                    </p>
                </div>
            </section>

            <!-- Form Lapor Kendala (UC-06) -->
            <section class="card mb-20">
                <div class="card-header">
                    <h2 style="font-size: 1rem;">Lapor Kendala Fasilitas</h2>
                    <span class="badge badge-neutral mono">Kamar <?= e($dataKamar['nomor_kamar']) ?></span>
                </div>
                <div class="card-body">
                    <div id="kendalaClientError" class="alert alert-danger is-hidden" role="alert">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span id="kendalaClientErrorText"></span>
                    </div>

                    <form id="formKendala" method="POST" action="kendala.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="aksi" value="lapor">

                        <p class="form-label">Pilih Kendala (Minimal 1)</p>
                        <div class="check-tiles">
                            <label class="check-tile">
                                <input type="checkbox" name="jenis_kendala[]" value="Lampu Mati" class="chk-kendala">
                                <span>Lampu Mati</span>
                            </label>
                            <label class="check-tile">
                                <input type="checkbox" name="jenis_kendala[]" value="Air Macet" class="chk-kendala">
                                <span>Air Macet / Tersumbat</span>
                            </label>
                            <label class="check-tile">
                                <input type="checkbox" name="jenis_kendala[]" value="AC Bocor" class="chk-kendala">
                                <span>AC Bocor / Tidak Dingin</span>
                            </label>
                            <label class="check-tile">
                                <input type="checkbox" name="jenis_kendala[]" value="Kunci Rusak" class="chk-kendala">
                                <span>Kunci Pintu Rusak</span>
                            </label>
                            <label class="check-tile" style="grid-column: 1 / -1;">
                                <input type="checkbox" name="jenis_kendala[]" value="Lainnya" id="chkLainnya" class="chk-kendala">
                                <span>Lainnya (isi keterangan di bawah)</span>
                            </label>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="deskripsiKendala">Keterangan Tambahan</label>
                            <textarea
                                id="deskripsiKendala"
                                name="deskripsi"
                                rows="3"
                                class="form-control"
                                placeholder="Jelaskan detail kendala (wajib minimal 5 karakter jika memilih Lainnya)..."
                            ></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">
                            <?= lucideIcon('wrench', 16) ?>
                            <span>Kirim Laporan Kendala</span>
                        </button>
                    </form>
                </div>
            </section>

            <!-- Riwayat Tiket Laporan Penghuni -->
            <section class="card mb-20">
                <div class="card-header">
                    <h2 style="font-size: 1rem;">Riwayat Laporan Anda</h2>
                    <span class="mono" style="font-size: 0.75rem; color: var(--ink-muted);"><?= count($riwayatKendala) ?> Tiket</span>
                </div>
                <div class="card-body" style="padding: 0;">
                    <?php if (empty($riwayatKendala)): ?>
                        <div style="padding: 24px; text-align: center; font-size: 0.875rem; color: var(--ink-muted);">
                            Belum ada laporan kendala yang dikirimkan.
                        </div>
                    <?php else: ?>
                        <div class="table-wrap" style="border: none; border-radius: 0;">
                            <table class="ledger-table">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kendala</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($riwayatKendala as $rk):
                                        $badgeCls = 'badge-peringatan';
                                        if ($rk['status_laporan'] === 'Sedang Dikerjakan Teknisi') {
                                            $badgeCls = 'badge-zona-a';
                                        } elseif ($rk['status_laporan'] === 'Selesai Diperbaiki') {
                                            $badgeCls = 'badge-aman';
                                        }
                                    ?>
                                        <tr>
                                            <td class="mono"><?= e(formatTanggal($rk['tanggal_lapor'])) ?></td>
                                            <td>
                                                <strong><?= e($rk['jenis_kendala']) ?></strong>
                                                <?php if (!empty($rk['deskripsi'])): ?>
                                                    <div style="font-size: 0.8125rem; color: var(--ink-secondary); margin-top: 2px;">
                                                        <?= e($rk['deskripsi']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $badgeCls ?>"><?= e($rk['status_laporan']) ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Ringkasan Ketersediaan Kamar Kosong (Aman tanpa data privasi penghuni lain) -->
        <section class="card mb-20" aria-label="Info Ketersediaan Kamar Kosong">
            <div class="card-header">
                <h2 style="font-size: 1rem;">Ketersediaan Kamar Kosong</h2>
                <span class="badge badge-aman mono"><?= (int) $ketersediaan['total_kosong'] ?>/20 Tersedia</span>
            </div>
            <div class="card-body">
                <div class="availability-strip">
                    <div class="availability-stat">
                        <div class="availability-stat-label">Total Kamar Kosong</div>
                        <div class="availability-stat-value"><?= (int) $ketersediaan['total_kosong'] ?> Unit</div>
                    </div>
                    <div class="availability-stat">
                        <div class="availability-stat-label">Zona A (Khusus Pria)</div>
                        <div class="availability-stat-value"><?= (int) $ketersediaan['kosong_pria'] ?> Unit</div>
                    </div>
                    <div class="availability-stat">
                        <div class="availability-stat-label">Zona B (Khusus Wanita)</div>
                        <div class="availability-stat-value"><?= (int) $ketersediaan['kosong_wanita'] ?> Unit</div>
                    </div>
                </div>

                <div class="zone-showcase-grid">
                    <article class="media-card">
                        <div class="media-card-thumb">
                            <img src="assets/img/male.jpg" alt="Kamar Zona A Pria" loading="lazy" onerror="this.style.display='none'">
                        </div>
                        <div class="media-card-caption">
                            <span class="badge badge-zona-a" style="margin-bottom: 4px;">Zona A &bull; Pria</span>
                            <strong>Kamar A01&ndash;A10</strong>
                            <span>Tersisa <span class="mono"><?= (int) $ketersediaan['kosong_pria'] ?></span> unit kosong untuk pria.</span>
                        </div>
                    </article>

                    <article class="media-card">
                        <div class="media-card-thumb">
                            <img src="assets/img/female.jpg" alt="Kamar Zona B Wanita" loading="lazy" onerror="this.style.display='none'">
                        </div>
                        <div class="media-card-caption">
                            <span class="badge badge-zona-b" style="margin-bottom: 4px;">Zona B &bull; Wanita</span>
                            <strong>Kamar B01&ndash;B10</strong>
                            <span>Tersisa <span class="mono"><?= (int) $ketersediaan['kosong_wanita'] ?></span> unit kosong untuk wanita.</span>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- Ajak Teman & Referral (Kartu Gelap Eksklusif Deep Forest Slate #1E2923) -->
        <section class="card referral-card" aria-label="Program Ajak Teman dan Referral">
            <div class="card-header">
                <h2 style="font-size: 1rem;">Ajak Teman &amp; Referral</h2>
                <span class="badge badge-peringatan">Potongan Sewa</span>
            </div>
            <div class="card-body">
                <div class="referral-code-box">
                    <div>
                        <div class="referral-code-label">Kode Referral Anda</div>
                        <div class="referral-code-val"><?= e($kodeReferral) ?></div>
                    </div>
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm btn-copy-text"
                        data-copy-text="<?= e($kodeReferral) ?>"
                        data-toast="Kode referral <?= e($kodeReferral) ?> berhasil disalin."
                    >
                        <?= lucideIcon('copy', 14) ?>
                        <span>Salin Kode</span>
                    </button>
                </div>

                <div class="referral-preview" id="referralTextPreview"><?= e($teksPromosi) ?></div>

                <button
                    type="button"
                    class="btn btn-primary btn-block btn-copy-text"
                    data-copy-text="<?= e($teksPromosi) ?>"
                    data-toast="Teks promosi ajak teman berhasil disalin."
                >
                    <?= lucideIcon('copy', 15) ?>
                    <span>Salin Teks Promosi</span>
                </button>

                <p class="form-hint mt-12">
                    <strong>Benefit Referral:</strong> Jika teman Anda mendaftar dan melakukan check-in minimal 1 bulan, Anda berhak mendapat potongan sewa <span class="mono">Rp50.000</span> pada perpanjangan berikutnya sekaligus membantu pengelola menjaga okupansi kamar tetap optimal.
                </p>
            </div>
        </section>
    </main>

    <div class="toast" id="copyToast" role="status" aria-live="polite">
        <?= lucideIcon('check', 15) ?>
        <span id="copyToastText">Nomor rekening disalin</span>
    </div>

    <script>
        (function () {
            // Salin No. Rekening 1-Klik
            const toast = document.getElementById('copyToast');
            const toastText = document.getElementById('copyToastText');
            let toastTimer = null;

            function showToast(msg) {
                toastText.textContent = msg;
                toast.classList.add('is-visible');
                clearTimeout(toastTimer);
                toastTimer = setTimeout(function () {
                    toast.classList.remove('is-visible');
                }, 2200);
            }

            document.querySelectorAll('.btn-copy').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const text = btn.getAttribute('data-copy');
                    const label = btn.getAttribute('data-label');
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(function () {
                            showToast('Nomor rekening ' + label + ' (' + text + ') berhasil disalin.');
                        }).catch(function () {
                            showToast('Nomor rekening ' + label + ': ' + text);
                        });
                    } else {
                        showToast('Nomor rekening ' + label + ': ' + text);
                    }
                });
            });

            document.querySelectorAll('.btn-copy-text').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const text = btn.getAttribute('data-copy-text');
                    const msg = btn.getAttribute('data-toast') || 'Teks berhasil disalin.';
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(function () {
                            showToast(msg);
                        }).catch(function () {
                            showToast(msg);
                        });
                    } else {
                        showToast(msg);
                    }
                });
            });

            // Validasi Form Laporan Kendala (UC-06 / BR-08)
            const formKendala = document.getElementById('formKendala');
            if (formKendala) {
                formKendala.addEventListener('submit', function (e) {
                    const checkboxes = document.querySelectorAll('.chk-kendala:checked');
                    const chkLainnya = document.getElementById('chkLainnya');
                    const deskripsi = document.getElementById('deskripsiKendala').value.trim();
                    const errBox = document.getElementById('kendalaClientError');
                    const errText = document.getElementById('kendalaClientErrorText');

                    if (checkboxes.length === 0) {
                        e.preventDefault();
                        errText.textContent = 'Pilih minimal 1 jenis kendala fasilitas sebelum mengirim laporan.';
                        errBox.classList.remove('is-hidden');
                        return;
                    }

                    if (chkLainnya && chkLainnya.checked && deskripsi.length < 5) {
                        e.preventDefault();
                        errText.textContent = 'Karena Anda memilih Lainnya, isi keterangan minimal 5 karakter.';
                        errBox.classList.remove('is-hidden');
                        document.getElementById('deskripsiKendala').focus();
                        return;
                    }

                    errBox.classList.add('is-hidden');
                });
            }
        })();
    </script>
</body>
</html>
