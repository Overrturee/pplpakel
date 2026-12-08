<?php
require_once 'koneksi.php';

wajibRole('admin');

$nomorKamar = trim((string) ($_GET['id'] ?? $_POST['nomor_kamar'] ?? ''));
if ($nomorKamar === '') {
    header('Location: dashboard.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT k.*, p.no_hp, p.jenis_kelamin, p.username
     FROM `kamar_kos` k
     LEFT JOIN `penyewa` p ON k.id_penghuni = p.id_penghuni
     WHERE k.nomor_kamar = ? LIMIT 1'
);
$stmt->execute([$nomorKamar]);
$kk = $stmt->fetch();

if (!$kk || $kk['status'] !== 'terisi') {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Kamar ' . $nomorKamar . ' sedang kosong atau tidak ditemukan.',
    ];
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $aksi = trim((string) ($_POST['aksi'] ?? 'update'));

        if ($aksi === 'konfirmasi_lunas') {
            $stmtLunas = $pdo->prepare("UPDATE `kamar_kos` SET status_bayar = 'lunas' WHERE nomor_kamar = ?");
            $stmtLunas->execute([$nomorKamar]);

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Pembayaran Kamar ' . $nomorKamar . ' berhasil dikonfirmasi Lunas.',
            ];
            header('Location: dashboard.php');
            exit;
        }

        if ($aksi === 'hubungkan_akun') {
            $idPenghuniLink = (int) ($_POST['id_penghuni_link'] ?? 0);
            if ($idPenghuniLink <= 0) {
                $error = 'Pilih akun penyewa terdaftar yang ingin dihubungkan.';
            } else {
                $stmtAkun = $pdo->prepare('SELECT id_penghuni, nama_lengkap, no_hp, jenis_kelamin FROM `penyewa` WHERE id_penghuni = ? LIMIT 1');
                $stmtAkun->execute([$idPenghuniLink]);
                $akun = $stmtAkun->fetch();

                if (!$akun) {
                    $error = 'Akun penyewa tidak ditemukan.';
                } elseif ($akun['jenis_kelamin'] !== $kk['zona_gender']) {
                    $labelGender = $akun['jenis_kelamin'] === 'pria' ? 'Pria' : 'Wanita';
                    $kodeZona = $kk['zona_gender'] === 'pria' ? 'A' : 'B';
                    $labelZona = $kk['zona_gender'] === 'pria' ? 'Pria' : 'Wanita';
                    $error = "Peringatan: Penghuni {$labelGender} tidak dapat ditempatkan di Zona {$kodeZona} (Khusus {$labelZona}).";
                } else {
                    $stmtCekPakai = $pdo->prepare("SELECT nomor_kamar FROM `kamar_kos` WHERE id_penghuni = ? AND status = 'terisi' AND nomor_kamar != ? LIMIT 1");
                    $stmtCekPakai->execute([$akun['id_penghuni'], $nomorKamar]);
                    $terpakai = $stmtCekPakai->fetch();

                    if ($terpakai) {
                        $error = 'Akun tersebut sudah terhubung dengan Kamar ' . $terpakai['nomor_kamar'] . '.';
                    } else {
                        $stmtLink = $pdo->prepare(
                            'UPDATE `kamar_kos`
                             SET id_penghuni = ?, nama_penghuni = ?, no_hp_penghuni = ?
                             WHERE nomor_kamar = ?'
                        );
                        $stmtLink->execute([
                            $akun['id_penghuni'],
                            $akun['nama_lengkap'],
                            $akun['no_hp'],
                            $nomorKamar,
                        ]);

                        $_SESSION['flash'] = [
                            'type'    => 'success',
                            'message' => 'Kamar ' . $nomorKamar . ' berhasil dihubungkan ke akun ' . $akun['nama_lengkap'] . '.',
                        ];
                        header('Location: dashboard.php');
                        exit;
                    }
                }
            }
        }

        if ($aksi === 'update') {
            $tglKeluarBaru = trim((string) ($_POST['tgl_keluar'] ?? ''));
            $statusBayar = trim((string) ($_POST['status_bayar'] ?? 'pending'));

            if ($tglKeluarBaru === '' || !in_array($statusBayar, ['pending', 'lunas'], true)) {
                $error = 'Data tanggal keluar atau status pembayaran tidak valid.';
            } else {
                $stmtUpdate = $pdo->prepare('UPDATE `kamar_kos` SET tgl_keluar = ?, status_bayar = ? WHERE nomor_kamar = ?');
                $stmtUpdate->execute([$tglKeluarBaru, $statusBayar, $nomorKamar]);

                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Data tagihan dan masa sewa Kamar ' . $nomorKamar . ' berhasil diperbarui.',
                ];
                header('Location: dashboard.php');
                exit;
            }
        }
    }
}

$isNonMember = empty($kk['id_penghuni']);
$akunTersedia = [];
if ($isNonMember) {
    $stmtKandidat = $pdo->prepare(
        "SELECT p.id_penghuni, p.nama_lengkap, p.username, p.no_hp
         FROM `penyewa` p
         WHERE p.jenis_kelamin = ?
           AND p.id_penghuni NOT IN (
               SELECT k.id_penghuni FROM `kamar_kos` k WHERE k.status = 'terisi' AND k.id_penghuni IS NOT NULL
           )
         ORDER BY p.nama_lengkap ASC"
    );
    $stmtKandidat->execute([$kk['zona_gender']]);
    $akunTersedia = $stmtKandidat->fetchAll();
}

$noHpTampil = $kk['no_hp'] ?? $kk['no_hp_penghuni'] ?? '-';
$dendaInfo = hitungDenda($kk['tgl_keluar'], $kk['status_bayar'], (int) $kk['harga']);
$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Tagihan Kamar <?= e($kk['nomor_kamar']) ?> — KosKu</title>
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
                <a href="dashboard.php" class="btn btn-secondary btn-sm">
                    <?= lucideIcon('arrow-left', 15) ?>
                    <span>Kembali</span>
                </a>
            </div>
        </div>
    </header>

    <main class="form-page-container">
        <div class="card mb-20">
            <div class="card-header">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span class="room-code" style="font-size: 1.25rem;"><?= e($kk['nomor_kamar']) ?></span>
                    <span class="badge <?= $kk['zona_gender'] === 'pria' ? 'badge-zona-a' : 'badge-zona-b' ?>">
                        Zona <?= $kk['zona_gender'] === 'pria' ? 'A (Pria)' : 'B (Wanita)' ?>
                    </span>
                    <?php if ($isNonMember): ?>
                        <span class="badge badge-neutral">Non-Member</span>
                    <?php endif; ?>
                </div>
                <?php if ($kk['status_bayar'] === 'lunas'): ?>
                    <span class="badge badge-aman">Lunas</span>
                <?php elseif ($dendaInfo['kena_denda']): ?>
                    <span class="badge badge-bahaya">Denda 5%</span>
                <?php else: ?>
                    <span class="badge badge-peringatan">Pending</span>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($dendaInfo['kena_denda']): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span>
                            Terlambat <span class="mono"><?= $dendaInfo['hari_terlambat'] ?></span> hari (melewati masa tenggang 3 hari).
                            Denda otomatis 5% sebesar <strong class="mono"><?= e(formatRupiah($dendaInfo['denda'])) ?></strong> ditambahkan.
                        </span>
                    </div>
                <?php elseif ($dendaInfo['dalam_grace_period']): ?>
                    <div class="alert alert-warning" role="status">
                        <?= lucideIcon('clock', 18) ?>
                        <span>
                            Dalam masa tenggang (lewat <span class="mono"><?= $dendaInfo['hari_terlambat'] ?></span> dari 3 hari). Denda 5% akan aktif jika belum lunas setelah hari ke-3.
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Preview Isometrik Unit Kamar -->
                <div class="room-banner-card">
                    <img
                        src="assets/img/<?= $kk['zona_gender'] === 'pria' ? 'male.jpg' : 'female.jpg' ?>"
                        alt="Ilustrasi kamar <?= e($kk['nomor_kamar']) ?>"
                        loading="lazy"
                        onerror="this.style.display='none'"
                    >
                    <div class="room-banner-caption">
                        <span>Unit <strong class="mono"><?= e($kk['nomor_kamar']) ?></strong> &bull; Sayap <?= $kk['zona_gender'] === 'pria' ? 'A (Khusus Pria)' : 'B (Khusus Wanita)' ?></span>
                        <span class="mono"><?= e(ucfirst((string) $kk['tipe_sewa'])) ?></span>
                    </div>
                </div>

                <!-- Ringkasan Tagihan -->
                <div class="summary-list">
                    <div class="summary-item">
                        <span>Nama Penghuni</span>
                        <strong><?= e($kk['nama_penghuni']) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>No. Handphone</span>
                        <span class="mono"><?= e($noHpTampil ?: '-') ?></span>
                    </div>
                    <div class="summary-item">
                        <span>Tipe Sewa &amp; Tanggal Masuk</span>
                        <span><?= e(ucfirst((string) $kk['tipe_sewa'])) ?> &bull; <span class="mono"><?= e(formatTanggal($kk['tgl_masuk'])) ?></span></span>
                    </div>
                    <div class="summary-item">
                        <span>Harga Pokok</span>
                        <span class="mono"><?= e(formatRupiah($kk['harga'])) ?></span>
                    </div>
                    <div class="summary-item">
                        <span>Denda Keterlambatan (5%)</span>
                        <span class="mono" style="color: <?= $dendaInfo['kena_denda'] ? 'var(--status-bahaya-text)' : 'var(--ink-muted)' ?>;">
                            <?= e(formatRupiah($dendaInfo['denda'])) ?>
                        </span>
                    </div>
                    <div class="summary-item">
                        <span>Total Tagihan</span>
                        <span class="mono" style="font-size: 1.05rem;"><?= e(formatRupiah($dendaInfo['total_tagihan'])) ?></span>
                    </div>
                </div>

                <!-- Form Update Tagihan & Perpanjang Sewa -->
                <form id="formUpdateTagihan" method="POST" action="edit.php?id=<?= e(urlencode($kk['nomor_kamar'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="nomor_kamar" value="<?= e($kk['nomor_kamar']) ?>">
                    <input type="hidden" name="aksi" id="aksiInput" value="update">

                    <div class="form-group">
                        <label class="form-label" for="status_bayar">Status Pembayaran</label>
                        <select id="status_bayar" name="status_bayar" class="form-select">
                            <option value="pending" <?= $kk['status_bayar'] === 'pending' ? 'selected' : '' ?>>Pending / Belum Lunas</option>
                            <option value="lunas" <?= $kk['status_bayar'] === 'lunas' ? 'selected' : '' ?>>Lunas</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="tgl_keluar">Perpanjang Hingga (Tanggal Keluar)</label>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <input
                                type="date"
                                id="tgl_keluar"
                                name="tgl_keluar"
                                class="form-control mono"
                                style="flex: 1; min-width: 180px;"
                                value="<?= e($kk['tgl_keluar']) ?>"
                                required
                            >
                            <button type="button" class="btn btn-secondary btn-sm" id="btnExtendMonth">+1 Bulan</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnExtendYear">+1 Tahun</button>
                        </div>
                        <span class="form-hint">Gunakan tombol cepat atau ubah tanggal secara manual jika penghuni memperpanjang masa sewa.</span>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px;">
                        <button type="button" id="btnOpenCheckoutModal" class="btn btn-danger-outline" style="flex: 1;">
                            <?= lucideIcon('door-open', 16) ?>
                            <span>Checkout Kamar</span>
                        </button>

                        <?php if ($kk['status_bayar'] === 'pending'): ?>
                            <button type="button" id="btnOpenLunasModal" class="btn btn-success" style="flex: 1;">
                                <?= lucideIcon('check-circle', 16) ?>
                                <span>Konfirmasi Lunas</span>
                            </button>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary" style="flex: 1;">
                            <?= lucideIcon('check', 16) ?>
                            <span>Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($isNonMember): ?>
            <!-- Panel Hubungkan Akun untuk Penghuni Non-Member -->
            <div class="card" id="hubungkan-akun">
                <div class="card-header">
                    <div>
                        <h2 style="font-size: 1rem;">Hubungkan Akun Penyewa</h2>
                        <p style="font-size: 0.8125rem; color: var(--ink-secondary); margin-top: 2px;">
                            Tautkan penghuni Non-Member ini ke akun terdaftar agar dapat mengakses Portal Penghuni.
                        </p>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($akunTersedia)): ?>
                        <div class="alert alert-info" style="margin-bottom: 0;">
                            <?= lucideIcon('user', 16) ?>
                            <span>Belum ada akun penyewa <?= $kk['zona_gender'] === 'pria' ? 'Pria' : 'Wanita' ?> yang tersedia untuk dihubungkan.</span>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="edit.php?id=<?= e(urlencode($kk['nomor_kamar'])) ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="nomor_kamar" value="<?= e($kk['nomor_kamar']) ?>">
                            <input type="hidden" name="aksi" value="hubungkan_akun">

                            <div class="form-group">
                                <label class="form-label" for="id_penghuni_link">Pilih Akun Terdaftar (Zona <?= $kk['zona_gender'] === 'pria' ? 'Pria' : 'Wanita' ?>)</label>
                                <select id="id_penghuni_link" name="id_penghuni_link" class="form-select" required>
                                    <option value="" disabled selected>-- Pilih Akun Penyewa --</option>
                                    <?php foreach ($akunTersedia as $ak): ?>
                                        <option value="<?= (int) $ak['id_penghuni'] ?>">
                                            <?= e($ak['nama_lengkap']) ?> (@<?= e($ak['username']) ?> &bull; <?= e($ak['no_hp']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary btn-block">
                                <?= lucideIcon('user-plus', 16) ?>
                                <span>Hubungkan Akun</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Form Tersembunyi untuk Checkout ke hapus.php -->
    <form id="formCheckout" method="POST" action="hapus.php" class="is-hidden">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="nomor_kamar" value="<?= e($kk['nomor_kamar']) ?>">
    </form>

    <!-- Custom Confirmation Modal (SRS 5.1) -->
    <div class="modal-backdrop" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-dialog">
            <h2 class="modal-title" id="modalTitle">Konfirmasi Aksi</h2>
            <p class="modal-desc" id="modalDesc"></p>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" id="modalCancelBtn">Batal</button>
                <button type="button" class="btn btn-primary" id="modalConfirmBtn">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const tglInput = document.getElementById('tgl_keluar');
            const btnMonth = document.getElementById('btnExtendMonth');
            const btnYear = document.getElementById('btnExtendYear');

            function addPeriod(type) {
                if (!tglInput.value) return;
                const parts = tglInput.value.split('-').map(Number);
                if (parts.length !== 3) return;
                const d = new Date(parts[0], parts[1] - 1, parts[2]);
                if (isNaN(d.getTime())) return;

                if (type === 'month') {
                    const expectedMonth = (parts[1]) % 12;
                    d.setMonth(d.getMonth() + 1);
                    if (d.getMonth() !== expectedMonth) d.setDate(0);
                } else {
                    d.setFullYear(d.getFullYear() + 1);
                }
                const yyyy = d.getFullYear();
                const mm = String(d.getMonth() + 1).padStart(2, '0');
                const dd = String(d.getDate()).padStart(2, '0');
                tglInput.value = `${yyyy}-${mm}-${dd}`;
            }

            if (btnMonth) btnMonth.addEventListener('click', () => addPeriod('month'));
            if (btnYear) btnYear.addEventListener('click', () => addPeriod('year'));

            // Custom Modal Logic
            const modal = document.getElementById('confirmModal');
            const modalTitle = document.getElementById('modalTitle');
            const modalDesc = document.getElementById('modalDesc');
            const modalCancel = document.getElementById('modalCancelBtn');
            const modalConfirm = document.getElementById('modalConfirmBtn');
            let pendingAction = null;

            function openModal(title, desc, btnLabel, btnClass, onConfirm) {
                modalTitle.textContent = title;
                modalDesc.textContent = desc;
                modalConfirm.textContent = btnLabel;
                modalConfirm.className = 'btn ' + btnClass;
                pendingAction = onConfirm;
                modal.classList.add('is-open');
            }

            function closeModal() {
                modal.classList.remove('is-open');
                pendingAction = null;
            }

            modalCancel.addEventListener('click', closeModal);
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
            modalConfirm.addEventListener('click', function () {
                if (typeof pendingAction === 'function') pendingAction();
                closeModal();
            });

            const btnLunas = document.getElementById('btnOpenLunasModal');
            if (btnLunas) {
                btnLunas.addEventListener('click', function () {
                    openModal(
                        'Konfirmasi Pembayaran Lunas',
                        'Pastikan dana sebesar <?= e(formatRupiah($dendaInfo['total_tagihan'])) ?> telah diterima untuk Kamar <?= e($kk['nomor_kamar']) ?>. Status kamar akan diperbarui menjadi Lunas.',
                        'Konfirmasi Lunas',
                        'btn-success',
                        function () {
                            document.getElementById('aksiInput').value = 'konfirmasi_lunas';
                            document.getElementById('formUpdateTagihan').submit();
                        }
                    );
                });
            }

            const btnCheckout = document.getElementById('btnOpenCheckoutModal');
            if (btnCheckout) {
                btnCheckout.addEventListener('click', function () {
                    openModal(
                        'Checkout & Kosongkan Kamar <?= e($kk['nomor_kamar']) ?>',
                        'Penghuni <?= e($kk['nama_penghuni']) ?> akan dilepaskan dari kamar ini. Data tagihan dan tanggal sewa kamar akan direset dan status kembali Kosong.',
                        'Ya, Checkout Kamar',
                        'btn-danger',
                        function () {
                            document.getElementById('formCheckout').submit();
                        }
                    );
                });
            }
        })();
    </script>
</body>
</html>
