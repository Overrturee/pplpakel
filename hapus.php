<?php
require_once 'koneksi.php';

wajibRole('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Token keamanan tidak valid saat proses checkout.',
    ];
    header('Location: dashboard.php');
    exit;
}

$nomorKamar = trim((string) ($_POST['nomor_kamar'] ?? ''));

if ($nomorKamar === '') {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Nomor kamar tidak valid.',
    ];
    header('Location: dashboard.php');
    exit;
}

// BR-07: Checkout melepaskan relasi penghuni dan mereset seluruh atribut sewa kamar
$stmtCheckout = $pdo->prepare(
    "UPDATE `kamar_kos`
     SET status = 'kosong',
         id_penghuni = NULL,
         nama_penghuni = NULL,
         no_hp_penghuni = NULL,
         tipe_sewa = NULL,
         harga = 0,
         tgl_masuk = NULL,
         tgl_keluar = NULL,
         status_bayar = 'pending'
     WHERE nomor_kamar = ? AND status = 'terisi'"
);
$stmtCheckout->execute([$nomorKamar]);

if ($stmtCheckout->rowCount() > 0) {
    $_SESSION['flash'] = [
        'type'    => 'success',
        'message' => 'Checkout berhasil. Kamar ' . $nomorKamar . ' kini berstatus Kosong dan siap ditempati.',
    ];
} else {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Kamar ' . $nomorKamar . ' sudah kosong atau tidak ditemukan.',
    ];
}

header('Location: dashboard.php');
exit;
