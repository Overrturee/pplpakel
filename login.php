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

$error = '';
$info = '';

if (isset($_GET['timeout']) && $_GET['timeout'] === '1') {
    $info = 'Sesi Anda telah berakhir karena tidak aktif selama 30 menit. Silakan masuk kembali.';
} elseif (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $info = 'Registrasi akun penyewa berhasil. Silakan masuk menggunakan username dan kata sandi Anda.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!validasiCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Username dan kata sandi wajib diisi.';
        } else {
            // 1. Cek login sebagai Admin (tabel user)
            $stmtAdmin = $pdo->prepare('SELECT id_user, username, password, nama_lengkap FROM `user` WHERE username = ? LIMIT 1');
            $stmtAdmin->execute([$username]);
            $admin = $stmtAdmin->fetch();

            if ($admin && password_verify($password, $admin['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $admin['id_user'];
                $_SESSION['user'] = $admin['username'];
                $_SESSION['nama_lengkap'] = $admin['nama_lengkap'];
                $_SESSION['role'] = 'admin';
                $_SESSION['last_activity'] = time();

                header('Location: dashboard.php');
                exit;
            }

            // 2. Cek login sebagai Penyewa (tabel penyewa)
            $stmtPenyewa = $pdo->prepare('SELECT id_penghuni, username, password, nama_lengkap, jenis_kelamin FROM `penyewa` WHERE username = ? LIMIT 1');
            $stmtPenyewa->execute([$username]);
            $penyewa = $stmtPenyewa->fetch();

            if ($penyewa && password_verify($password, $penyewa['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $penyewa['id_penghuni'];
                $_SESSION['user'] = $penyewa['username'];
                $_SESSION['nama_lengkap'] = $penyewa['nama_lengkap'];
                $_SESSION['jenis_kelamin'] = $penyewa['jenis_kelamin'];
                $_SESSION['role'] = 'penghuni';
                $_SESSION['last_activity'] = time();

                header('Location: dashboard_penyewa.php');
                exit;
            }

            $error = 'Username atau kata sandi salah.';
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
    <title>Masuk — KosKu</title>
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
                <h1>KosKu</h1>
                <p>Portal operasional pengelola dan penghuni untuk 20 unit kamar di Sayap A (Pria) dan Sayap B (Wanita).</p>
            </div>

            <div class="auth-aside-specs">
                <div class="auth-aside-spec-item">
                    <span>Total Unit</span>
                    <span>20 Kamar</span>
                </div>
                <div class="auth-aside-spec-item">
                    <span>Tarif Bulanan</span>
                    <span><?= e(formatRupiah(TARIF_BULANAN)) ?></span>
                </div>
                <div class="auth-aside-spec-item">
                    <span>Tarif Tahunan</span>
                    <span><?= e(formatRupiah(TARIF_TAHUNAN)) ?></span>
                </div>
            </div>
        </aside>

        <main class="auth-main">
            <div class="auth-card">
                <h2 class="auth-card-title">Masuk ke Sistem</h2>
                <p class="auth-card-subtitle">Gunakan akun pengelola atau akun penyewa Anda.</p>

                <?php if ($info !== ''): ?>
                    <div class="alert alert-success" role="status">
                        <?= lucideIcon('check-circle', 18) ?>
                        <span><?= e($info) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= lucideIcon('alert-triangle', 18) ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group">
                        <label class="form-label" for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-control"
                            placeholder="Masukkan username"
                            value="<?= e($_POST['username'] ?? '') ?>"
                            autocomplete="username"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Kata Sandi</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Masukkan kata sandi"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <button type="submit" name="login" value="1" class="btn btn-primary btn-block btn-lg">
                        <?= lucideIcon('log-in', 17) ?>
                        <span>Masuk</span>
                    </button>
                </form>

                <div class="auth-footer">
                    Belum memiliki akun penyewa? <a href="register.php">Daftar di sini</a>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
