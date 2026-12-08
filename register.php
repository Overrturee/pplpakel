<?php
require_once 'koneksi.php';

cekSessionTimeout(false);

if (isset($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'dashboard.php' : 'dashboard_penyewa.php'));
    exit;
}

$error = '';
$old = [
    'nama_lengkap'  => '',
    'no_hp'         => '',
    'jenis_kelamin' => '',
    'username'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $old['nama_lengkap']  = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $old['no_hp']         = normalisasiNoHp((string) ($_POST['no_hp'] ?? ''));
    $old['jenis_kelamin'] = trim((string) ($_POST['jenis_kelamin'] ?? ''));
    $old['username']      = trim((string) ($_POST['username'] ?? ''));
    $password             = (string) ($_POST['password'] ?? '');
    $konfirmasi           = (string) ($_POST['konfirmasi'] ?? '');

    if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif ($old['nama_lengkap'] === '' || $old['no_hp'] === '' || $old['username'] === '' || $password === '') {
        $error = 'Seluruh kolom wajib diisi.';
    } elseif (!preg_match('/^[0-9]{8,15}$/', $old['no_hp'])) {
        $error = 'Nomor handphone tidak valid (gunakan 8-15 digit angka).';
    } elseif (!in_array($old['jenis_kelamin'], ['pria', 'wanita'], true)) {
        $error = 'Silakan pilih jenis kelamin (Pria atau Wanita).';
    } elseif (strlen($password) < 6) {
        $error = 'Kata sandi minimal 6 karakter.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        // Cek keunikan username pada tabel penyewa maupun user
        $stmtCekPenyewa = $pdo->prepare('SELECT id_penghuni FROM `penyewa` WHERE username = ? LIMIT 1');
        $stmtCekPenyewa->execute([$old['username']]);

        $stmtCekAdmin = $pdo->prepare('SELECT id_user FROM `user` WHERE username = ? LIMIT 1');
        $stmtCekAdmin->execute([$old['username']]);

        if ($stmtCekPenyewa->fetch() || $stmtCekAdmin->fetch()) {
            $error = 'Username sudah terdaftar. Gunakan username lain.';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            $stmtInsert = $pdo->prepare(
                'INSERT INTO `penyewa` (nama_lengkap, no_hp, jenis_kelamin, username, password) VALUES (?, ?, ?, ?, ?)'
            );
            $stmtInsert->execute([
                $old['nama_lengkap'],
                $old['no_hp'],
                $old['jenis_kelamin'],
                $old['username'],
                $hash,
            ]);

            header('Location: login.php?registered=1');
            exit;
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
    <title>Daftar Akun Penyewa — KosKu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="auth-shell">
        <aside class="auth-aside">
            <div>
                <a href="index.php" class="auth-aside-brand">
                    <span class="brand-monogram">KK</span>
                    <span>KosKu</span>
                </a>
            </div>

            <div class="auth-aside-body">
                <h1>Registrasi Penghuni Kos</h1>
                <p>Data jenis kelamin digunakan sistem untuk memastikan penempatan kamar sesuai zonasi Sayap A (Pria) atau Sayap B (Wanita).</p>
            </div>

            <div class="auth-aside-specs">
                <div class="auth-aside-spec-item">
                    <span>Zona A</span>
                    <span>Kamar A01 &ndash; A10 (Pria)</span>
                </div>
                <div class="auth-aside-spec-item">
                    <span>Zona B</span>
                    <span>Kamar B01 &ndash; B10 (Wanita)</span>
                </div>
            </div>
        </aside>

        <main class="auth-main">
            <div class="auth-card">
                <h2 class="auth-card-title">Buat Akun Penyewa</h2>
                <p class="auth-card-subtitle">Lengkapi data diri sesuai identitas resmi.</p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="nama_lengkap">Nama Lengkap</label>
                            <input
                                type="text"
                                id="nama_lengkap"
                                name="nama_lengkap"
                                class="form-control"
                                placeholder="Nama sesuai KTP"
                                value="<?= e($old['nama_lengkap']) ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="no_hp">No. Handphone</label>
                            <input
                                type="tel"
                                id="no_hp"
                                name="no_hp"
                                class="form-control mono"
                                placeholder="081234567890"
                                value="<?= e($old['no_hp']) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="jenis_kelamin">Jenis Kelamin</label>
                            <select id="jenis_kelamin" name="jenis_kelamin" class="form-select" required>
                                <option value="" disabled <?= $old['jenis_kelamin'] === '' ? 'selected' : '' ?>>-- Pilih --</option>
                                <option value="pria" <?= $old['jenis_kelamin'] === 'pria' ? 'selected' : '' ?>>Pria (Zona A)</option>
                                <option value="wanita" <?= $old['jenis_kelamin'] === 'wanita' ? 'selected' : '' ?>>Wanita (Zona B)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="username">Username</label>
                            <input
                                type="text"
                                id="username"
                                name="username"
                                class="form-control"
                                placeholder="Username login"
                                value="<?= e($old['username']) ?>"
                                autocomplete="username"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="password">Kata Sandi</label>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control"
                                placeholder="Minimal 6 karakter"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="konfirmasi">Konfirmasi Sandi</label>
                            <input
                                type="password"
                                id="konfirmasi"
                                name="konfirmasi"
                                class="form-control"
                                placeholder="Ulangi kata sandi"
                                autocomplete="new-password"
                                required
                            >
                        </div>
                    </div>

                    <button type="submit" name="register" value="1" class="btn btn-primary btn-block btn-lg">
                        <?= lucideIcon('user-plus', 17) ?>
                        <span>Daftar Sekarang</span>
                    </button>
                </form>

                <div class="auth-footer">
                    Sudah punya akun penyewa? <a href="login.php">Masuk di sini</a>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
