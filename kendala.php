<?php
require_once 'koneksi.php';

cekSessionTimeout(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.',
    ];
    header('Location: index.php');
    exit;
}

$aksi = trim((string) ($_POST['aksi'] ?? ''));

// 1. Penghuni Mengirim Laporan Kendala (UC-06 & BR-08)
if ($aksi === 'lapor') {
    wajibRole('penghuni');
    $idPenghuni = (int) $_SESSION['user_id'];

    // Pastikan penghuni menempati kamar aktif
    $stmtKamar = $pdo->prepare("SELECT nomor_kamar FROM `kamar_kos` WHERE id_penghuni = ? AND status = 'terisi' LIMIT 1");
    $stmtKamar->execute([$idPenghuni]);
    $kamar = $stmtKamar->fetch();

    if (!$kamar) {
        $_SESSION['flash'] = [
            'type'    => 'error',
            'message' => 'Anda belum menempati kamar aktif sehingga tidak dapat mengirim laporan kendala.',
        ];
        header('Location: dashboard_penyewa.php');
        exit;
    }

    $opsiValid = ['Lampu Mati', 'Air Macet', 'AC Bocor', 'Kunci Rusak', 'Lainnya'];
    $inputKendala = $_POST['jenis_kendala'] ?? [];
    if (!is_array($inputKendala)) {
        $inputKendala = [];
    }

    $kendalaTerpilih = array_values(array_intersect($opsiValid, $inputKendala));
    $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));

    if (empty($kendalaTerpilih)) {
        $_SESSION['flash'] = [
            'type'    => 'error',
            'message' => 'Pilih minimal 1 jenis kendala fasilitas sebelum mengirim laporan.',
        ];
        header('Location: dashboard_penyewa.php');
        exit;
    }

    if (in_array('Lainnya', $kendalaTerpilih, true) && mb_strlen($deskripsi) < 5) {
        $_SESSION['flash'] = [
            'type'    => 'error',
            'message' => 'Jika memilih opsi Lainnya, keterangan wajib diisi minimal 5 karakter.',
        ];
        header('Location: dashboard_penyewa.php');
        exit;
    }

    $jenisKendalaStr = implode(', ', $kendalaTerpilih);

    $stmtInsert = $pdo->prepare(
        'INSERT INTO `laporan_kendala` (id_penghuni, no_kamar, jenis_kendala, deskripsi, status_laporan)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmtInsert->execute([
        $idPenghuni,
        $kamar['nomor_kamar'],
        $jenisKendalaStr,
        $deskripsi !== '' ? $deskripsi : null,
        'Menunggu Penanganan',
    ]);

    $_SESSION['flash'] = [
        'type'    => 'success',
        'message' => 'Laporan kendala untuk Kamar ' . $kamar['nomor_kamar'] . ' berhasil dikirim ke pengelola.',
    ];
    header('Location: dashboard_penyewa.php');
    exit;
}

// 2. Admin Memperbarui Status Tiket Kendala (UC-07)
if ($aksi === 'update_status') {
    wajibRole('admin');

    $idLaporan = (int) ($_POST['id_laporan'] ?? 0);
    $statusBaru = trim((string) ($_POST['status_laporan'] ?? ''));
    $statusValid = ['Menunggu Penanganan', 'Sedang Dikerjakan Teknisi', 'Selesai Diperbaiki'];

    if ($idLaporan <= 0 || !in_array($statusBaru, $statusValid, true)) {
        $_SESSION['flash'] = [
            'type'    => 'error',
            'message' => 'Data status laporan kendala tidak valid.',
        ];
        header('Location: dashboard.php?tab=kendala');
        exit;
    }

    $stmtUpdate = $pdo->prepare('UPDATE `laporan_kendala` SET status_laporan = ? WHERE id = ?');
    $stmtUpdate->execute([$statusBaru, $idLaporan]);

    $_SESSION['flash'] = [
        'type'    => 'success',
        'message' => 'Status tiket kendala #' . $idLaporan . ' diperbarui menjadi "' . $statusBaru . '".',
    ];
    header('Location: dashboard.php?tab=kendala');
    exit;
}

header('Location: index.php');
exit;
