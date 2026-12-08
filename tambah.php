<?php
require_once 'koneksi.php';

wajibRole('admin');

$error = '';
$modeInput = trim((string) ($_POST['mode_penghuni'] ?? 'member'));
if (!in_array($modeInput, ['member', 'non_member'], true)) {
    $modeInput = 'member';
}

$selectedKamar = trim((string) ($_POST['nomor_kamar'] ?? $_GET['kamar'] ?? ''));
$selectedPenghuni = (int) ($_POST['id_penghuni'] ?? 0);
$namaNonMember = trim((string) ($_POST['nama_non_member'] ?? ''));
$noHpNonMember = trim((string) ($_POST['no_hp_non_member'] ?? ''));
$genderNonMember = trim((string) ($_POST['gender_non_member'] ?? ''));
$selectedTipe = trim((string) ($_POST['tipe_sewa'] ?? 'bulanan'));
$tglMasuk = trim((string) ($_POST['tgl_masuk'] ?? date('Y-m-d')));

// Sinkronisasi default tanggal keluar berdasarkan tipe sewa (+1 bulan / +1 tahun)
$defaultKeluar = $tglMasuk;
try {
    $dtMasuk = new DateTimeImmutable($tglMasuk);
    $defaultKeluar = $dtMasuk->modify($selectedTipe === 'tahunan' ? '+1 year' : '+1 month')->format('Y-m-d');
} catch (Exception $e) {
    $defaultKeluar = date('Y-m-d', strtotime('+1 month'));
}
$tglKeluar = trim((string) ($_POST['tgl_keluar'] ?? $defaultKeluar));

// Ambil kamar kosong
$stmtKamar = $pdo->query("SELECT nomor_kamar, zona_gender FROM `kamar_kos` WHERE status = 'kosong' ORDER BY nomor_kamar ASC");
$kamarKosong = $stmtKamar->fetchAll();

// Ambil seluruh penyewa terdaftar yang belum menempati kamar
$stmtPenyewa = $pdo->query(
    "SELECT p.id_penghuni, p.nama_lengkap, p.no_hp, p.jenis_kelamin
     FROM `penyewa` p
     WHERE p.id_penghuni NOT IN (
         SELECT k.id_penghuni FROM `kamar_kos` k WHERE k.status = 'terisi' AND k.id_penghuni IS NOT NULL
     )
     ORDER BY p.nama_lengkap ASC"
);
$daftarPenyewa = $stmtPenyewa->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif ($selectedKamar === '' || $tglMasuk === '' || $tglKeluar === '') {
        $error = 'Kamar, tanggal masuk, dan tanggal keluar wajib diisi.';
    } elseif (!in_array($selectedTipe, ['bulanan', 'tahunan'], true)) {
        $error = 'Tipe sewa tidak valid.';
    } elseif ($tglKeluar <= $tglMasuk) {
        $error = 'Tanggal keluar harus lebih besar dari tanggal masuk.';
    } else {
        // Ambil data kamar target
        $stmtCekKamar = $pdo->prepare('SELECT nomor_kamar, zona_gender, status FROM `kamar_kos` WHERE nomor_kamar = ? LIMIT 1');
        $stmtCekKamar->execute([$selectedKamar]);
        $kamar = $stmtCekKamar->fetch();

        if (!$kamar || $kamar['status'] !== 'kosong') {
            $error = 'Kamar yang dipilih tidak tersedia atau sudah terisi.';
        } else {
            $idPenghuniInsert = null;
            $namaInsert = '';
            $noHpInsert = '';
            $genderPenghuni = '';

            if ($modeInput === 'member') {
                if ($selectedPenghuni <= 0) {
                    $error = 'Silakan pilih akun penyewa terdaftar.';
                } else {
                    $stmtCekPenyewa = $pdo->prepare('SELECT id_penghuni, nama_lengkap, no_hp, jenis_kelamin FROM `penyewa` WHERE id_penghuni = ? LIMIT 1');
                    $stmtCekPenyewa->execute([$selectedPenghuni]);
                    $penyewa = $stmtCekPenyewa->fetch();

                    if (!$penyewa) {
                        $error = 'Data akun penyewa tidak ditemukan.';
                    } else {
                        $stmtCekDuplikat = $pdo->prepare("SELECT nomor_kamar FROM `kamar_kos` WHERE id_penghuni = ? AND status = 'terisi' LIMIT 1");
                        $stmtCekDuplikat->execute([$penyewa['id_penghuni']]);
                        $kamarAktif = $stmtCekDuplikat->fetch();

                        if ($kamarAktif) {
                            $error = 'Penghuni ' . $penyewa['nama_lengkap'] . ' sudah menempati kamar ' . $kamarAktif['nomor_kamar'] . '.';
                        } else {
                            $idPenghuniInsert = (int) $penyewa['id_penghuni'];
                            $namaInsert = $penyewa['nama_lengkap'];
                            $noHpInsert = $penyewa['no_hp'];
                            $genderPenghuni = $penyewa['jenis_kelamin'];
                        }
                    }
                }
            } else {
                // Mode Non-Member (Walk-in tanpa akun)
                $noHpClean = normalisasiNoHp($noHpNonMember);
                if ($namaNonMember === '' || $noHpClean === '' || !in_array($genderNonMember, ['pria', 'wanita'], true)) {
                    $error = 'Nama lengkap, nomor HP, dan jenis kelamin penyewa Non-Member wajib diisi.';
                } elseif (!preg_match('/^[0-9]{8,15}$/', $noHpClean)) {
                    $error = 'Nomor handphone tidak valid (gunakan 8-15 digit angka).';
                } else {
                    $idPenghuniInsert = null;
                    $namaInsert = $namaNonMember;
                    $noHpInsert = $noHpClean;
                    $genderPenghuni = $genderNonMember;
                }
            }

            // BR-04: Validasi Mutlak Zonasi Gender
            if ($error === '' && $genderPenghuni !== $kamar['zona_gender']) {
                $labelGender = $genderPenghuni === 'pria' ? 'Pria' : 'Wanita';
                $kodeZona = $kamar['zona_gender'] === 'pria' ? 'A' : 'B';
                $labelZona = $kamar['zona_gender'] === 'pria' ? 'Pria' : 'Wanita';
                $error = "Peringatan: Penghuni {$labelGender} tidak dapat ditempatkan di Zona {$kodeZona} (Khusus {$labelZona}).";
            }

            if ($error === '') {
                $harga = ($selectedTipe === 'tahunan') ? TARIF_TAHUNAN : TARIF_BULANAN;

                $stmtUpdate = $pdo->prepare(
                    "UPDATE `kamar_kos`
                     SET status = 'terisi',
                         id_penghuni = ?,
                         nama_penghuni = ?,
                         no_hp_penghuni = ?,
                         tipe_sewa = ?,
                         harga = ?,
                         tgl_masuk = ?,
                         tgl_keluar = ?,
                         status_bayar = 'pending'
                     WHERE nomor_kamar = ? AND status = 'kosong'"
                );
                $stmtUpdate->execute([
                    $idPenghuniInsert,
                    $namaInsert,
                    $noHpInsert,
                    $selectedTipe,
                    $harga,
                    $tglMasuk,
                    $tglKeluar,
                    $kamar['nomor_kamar'],
                ]);

                $labelTipePenghuni = $idPenghuniInsert === null ? ' (Non-Member)' : '';
                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Penghuni ' . $namaInsert . $labelTipePenghuni . ' berhasil ditempatkan di Kamar ' . $kamar['nomor_kamar'] . '.',
                ];
                header('Location: dashboard.php');
                exit;
            }
        }
    }
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plotting Penghuni Baru — KosKu</title>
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
        <div class="card">
            <div class="card-header">
                <div>
                    <h1 style="font-size: 1.125rem;">Plotting &amp; Check-in Penghuni</h1>
                    <p style="font-size: 0.8125rem; color: var(--ink-secondary); margin-top: 2px;">
                        Pilih akun terdaftar atau input langsung penyewa Non-Member sesuai zonasi Sayap A (Pria) &amp; Sayap B (Wanita).
                    </p>
                </div>
            </div>

            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= lucideIcon('shield-alert', 18) ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (empty($kamarKosong)): ?>
                    <div class="alert alert-warning">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span>Seluruh 20 unit kamar saat ini sedang terisi.</span>
                    </div>
                <?php else: ?>
                    <form method="POST" action="tambah.php">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="mode_penghuni" id="modePenghuniInput" value="<?= e($modeInput) ?>">

                        <div class="mode-switch" role="tablist" aria-label="Tipe Penghuni">
                            <button type="button" class="mode-switch-btn <?= $modeInput === 'member' ? 'is-active' : '' ?>" data-mode="member">
                                Akun Terdaftar (Member)
                            </button>
                            <button type="button" class="mode-switch-btn <?= $modeInput === 'non_member' ? 'is-active' : '' ?>" data-mode="non_member">
                                Input Non-Member
                            </button>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="nomor_kamar">Pilih Kamar Kosong</label>
                            <select id="nomor_kamar" name="nomor_kamar" class="form-select" required>
                                <option value="" disabled <?= $selectedKamar === '' ? 'selected' : '' ?>>-- Pilih Kamar --</option>
                                <?php foreach ($kamarKosong as $k): ?>
                                    <option
                                        value="<?= e($k['nomor_kamar']) ?>"
                                        data-zona="<?= e($k['zona_gender']) ?>"
                                        <?= $selectedKamar === $k['nomor_kamar'] ? 'selected' : '' ?>
                                    >
                                        Kamar <?= e($k['nomor_kamar']) ?> — Zona <?= $k['zona_gender'] === 'pria' ? 'A (Khusus Pria)' : 'B (Khusus Wanita)' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Section Member -->
                        <div id="sectionMember" class="<?= $modeInput === 'member' ? '' : 'is-hidden' ?>">
                            <div class="form-group">
                                <label class="form-label" for="id_penghuni">Pilih Akun Penyewa</label>
                                <?php if (empty($daftarPenyewa)): ?>
                                    <div class="alert alert-info" style="margin-bottom: 0;">
                                        <?= lucideIcon('user', 16) ?>
                                        <span>Tidak ada akun penyewa yang belum memiliki kamar. Gunakan tab <strong>Input Non-Member</strong> untuk memasukkan penghuni baru.</span>
                                    </div>
                                <?php else: ?>
                                    <select id="id_penghuni" name="id_penghuni" class="form-select">
                                        <option value="" disabled <?= $selectedPenghuni === 0 ? 'selected' : '' ?>>-- Pilih Penyewa --</option>
                                        <?php foreach ($daftarPenyewa as $p): ?>
                                            <option
                                                value="<?= (int) $p['id_penghuni'] ?>"
                                                data-gender="<?= e($p['jenis_kelamin']) ?>"
                                                <?= $selectedPenghuni === (int) $p['id_penghuni'] ? 'selected' : '' ?>
                                            >
                                                <?= e($p['nama_lengkap']) ?> (<?= $p['jenis_kelamin'] === 'pria' ? 'Pria' : 'Wanita' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Section Non-Member -->
                        <div id="sectionNonMember" class="<?= $modeInput === 'non_member' ? '' : 'is-hidden' ?>">
                            <div class="form-group">
                                <label class="form-label" for="nama_non_member">Nama Lengkap Penghuni</label>
                                <input
                                    type="text"
                                    id="nama_non_member"
                                    name="nama_non_member"
                                    class="form-control"
                                    placeholder="Masukkan nama lengkap penghuni"
                                    value="<?= e($namaNonMember) ?>"
                                >
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label" for="no_hp_non_member">No. Handphone</label>
                                    <input
                                        type="tel"
                                        id="no_hp_non_member"
                                        name="no_hp_non_member"
                                        class="form-control mono"
                                        placeholder="081234567890"
                                        value="<?= e($noHpNonMember) ?>"
                                    >
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="gender_non_member">Jenis Kelamin</label>
                                    <select id="gender_non_member" name="gender_non_member" class="form-select">
                                        <option value="" disabled <?= $genderNonMember === '' ? 'selected' : '' ?>>-- Pilih --</option>
                                        <option value="pria" <?= $genderNonMember === 'pria' ? 'selected' : '' ?>>Pria (Zona A)</option>
                                        <option value="wanita" <?= $genderNonMember === 'wanita' ? 'selected' : '' ?>>Wanita (Zona B)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="tipe_sewa">Tipe Sewa (Tarif Baku)</label>
                            <select id="tipe_sewa" name="tipe_sewa" class="form-select" required>
                                <option value="bulanan" <?= $selectedTipe === 'bulanan' ? 'selected' : '' ?>>Bulanan — <?= e(formatRupiah(TARIF_BULANAN)) ?></option>
                                <option value="tahunan" <?= $selectedTipe === 'tahunan' ? 'selected' : '' ?>>Tahunan — <?= e(formatRupiah(TARIF_TAHUNAN)) ?></option>
                            </select>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="tgl_masuk">Tanggal Masuk</label>
                                <input type="date" id="tgl_masuk" name="tgl_masuk" class="form-control mono" value="<?= e($tglMasuk) ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="tgl_keluar">Tanggal Jatuh Tempo / Keluar</label>
                                <input type="date" id="tgl_keluar" name="tgl_keluar" class="form-control mono" value="<?= e($tglKeluar) ?>" required>
                            </div>
                        </div>

                        <div style="display: flex; gap: 10px; margin-top: 8px;">
                            <a href="dashboard.php" class="btn btn-secondary" style="flex: 1;">Batal</a>
                            <button type="submit" name="submit" value="1" class="btn btn-primary" style="flex: 2;">
                                <?= lucideIcon('check', 16) ?>
                                <span>Simpan &amp; Plot Kamar</span>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        (function () {
            // Switch Mode Member vs Non-Member
            const modeInput = document.getElementById('modePenghuniInput');
            const modeBtns = document.querySelectorAll('.mode-switch-btn');
            const secMember = document.getElementById('sectionMember');
            const secNonMember = document.getElementById('sectionNonMember');

            modeBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const mode = btn.getAttribute('data-mode');
                    modeInput.value = mode;
                    modeBtns.forEach(b => b.classList.remove('is-active'));
                    btn.classList.add('is-active');
                    secMember.classList.toggle('is-hidden', mode !== 'member');
                    secNonMember.classList.toggle('is-hidden', mode !== 'non_member');
                });
            });

            // Sinkronisasi Tanggal Masuk -> Tanggal Keluar (+1 bulan / +1 tahun)
            const tipeSelect = document.getElementById('tipe_sewa');
            const masukInput = document.getElementById('tgl_masuk');
            const keluarInput = document.getElementById('tgl_keluar');

            function syncEndDate() {
                if (!masukInput || !keluarInput || !masukInput.value) return;
                const parts = masukInput.value.split('-').map(Number);
                if (parts.length !== 3) return;
                const year = parts[0];
                const month = parts[1] - 1;
                const day = parts[2];

                const target = new Date(year, month, day);
                if (isNaN(target.getTime())) return;

                if (tipeSelect.value === 'tahunan') {
                    target.setFullYear(target.getFullYear() + 1);
                } else {
                    const expectedMonth = (month + 1) % 12;
                    target.setMonth(target.getMonth() + 1);
                    if (target.getMonth() !== expectedMonth) {
                        target.setDate(0);
                    }
                }

                const yyyy = target.getFullYear();
                const mm = String(target.getMonth() + 1).padStart(2, '0');
                const dd = String(target.getDate()).padStart(2, '0');
                keluarInput.value = `${yyyy}-${mm}-${dd}`;
            }

            if (tipeSelect && masukInput) {
                tipeSelect.addEventListener('change', syncEndDate);
                masukInput.addEventListener('change', syncEndDate);
            }
        })();
    </script>
</body>
</html>
