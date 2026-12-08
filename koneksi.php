<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'manajemen_kos');

define('TARIF_BULANAN', 1000000);
define('TARIF_TAHUNAN', 10000000);
define('GRACE_PERIOD_HARI', 3);
define('PERSENTASE_DENDA', 0.05);
define('SESSION_TIMEOUT_DETIK', 1800);

try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die('Koneksi basis data gagal. Pastikan layanan MySQL aktif.');
}

/**
 * Escape HTML output untuk mencegah XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Normalisasi nomor handphone ke format 08... yang rapi dan valid.
 */
function normalisasiNoHp(string $hp): string
{
    $bersih = preg_replace('/[^0-9+]/', '', trim($hp)) ?? '';
    if (str_starts_with($bersih, '+62')) {
        $bersih = '0' . substr($bersih, 3);
    } elseif (str_starts_with($bersih, '62')) {
        $bersih = '0' . substr($bersih, 2);
    }
    return $bersih;
}

/**
 * Format angka menjadi nominal Rupiah baku (contoh: Rp1.000.000).
 */
function formatRupiah(int|float|string|null $angka): string
{
    $nilai = (int) $angka;
    return 'Rp' . number_format($nilai, 0, ',', '.');
}

/**
 * Format tanggal SQL (Y-m-d / Y-m-d H:i:s) ke format dd/mm/yyyy.
 */
function formatTanggal(?string $tanggal): string
{
    if (empty($tanggal) || $tanggal === '0000-00-00' || str_starts_with($tanggal, '0000-00-00')) {
        return '-';
    }
    try {
        $dt = new DateTimeImmutable($tanggal);
        return $dt->format('d/m/Y');
    } catch (Exception $e) {
        return '-';
    }
}

/**
 * Kalkulasi status jatuh tempo dan denda keterlambatan 5% setelah grace period 3 hari (BR-05 & BR-06).
 *
 * @return array{
 *     sisa_hari: int,
 *     hari_terlambat: int,
 *     kena_denda: bool,
 *     dalam_grace_period: bool,
 *     mendekati_jatuh_tempo: bool,
 *     denda: int,
 *     total_tagihan: int
 * }
 */
function hitungDenda(?string $tglKeluar, ?string $statusBayar, int $harga): array
{
    $hasil = [
        'sisa_hari'             => 0,
        'hari_terlambat'        => 0,
        'kena_denda'            => false,
        'dalam_grace_period'    => false,
        'mendekati_jatuh_tempo' => false,
        'denda'                 => 0,
        'total_tagihan'         => $harga,
    ];

    if (empty($tglKeluar) || $tglKeluar === '0000-00-00') {
        return $hasil;
    }

    try {
        $hariIni = new DateTimeImmutable('today');
        $jatuhTempo = (new DateTimeImmutable($tglKeluar))->setTime(0, 0, 0);
        $selisih = (int) $hariIni->diff($jatuhTempo)->format('%r%a');

        $hasil['sisa_hari'] = $selisih;

        if ($selisih < 0) {
            $hariTerlambat = abs($selisih);
            $hasil['hari_terlambat'] = $hariTerlambat;

            if ($statusBayar === 'pending') {
                if ($hariTerlambat > GRACE_PERIOD_HARI) {
                    $hasil['kena_denda'] = true;
                    $hasil['denda'] = (int) round($harga * PERSENTASE_DENDA);
                    $hasil['total_tagihan'] = $harga + $hasil['denda'];
                } else {
                    $hasil['dalam_grace_period'] = true;
                }
            }
        } elseif ($selisih <= 3 && $statusBayar === 'pending') {
            $hasil['mendekati_jatuh_tempo'] = true;
        }
    } catch (Exception $e) {
        return $hasil;
    }

    return $hasil;
}

/**
 * Memulai sesi dan memeriksa idle timeout 30 menit (KNF-01).
 */
function cekSessionTimeout(bool $wajibLogin = true): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (isset($_SESSION['user_id'])) {
        if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT_DETIK) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }
            session_destroy();
            header('Location: login.php?timeout=1');
            exit;
        }
        $_SESSION['last_activity'] = time();
    } elseif ($wajibLogin) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Memastikan pengguna memiliki role yang sesuai untuk mengakses halaman.
 */
function wajibRole(string $roleWajib): void
{
    cekSessionTimeout(true);

    $roleSaatIni = $_SESSION['role'] ?? '';
    if ($roleSaatIni !== $roleWajib) {
        if ($roleSaatIni === 'admin') {
            header('Location: dashboard.php');
            exit;
        }
        if ($roleSaatIni === 'penghuni') {
            header('Location: dashboard_penyewa.php');
            exit;
        }
        header('Location: login.php');
        exit;
    }
}

/**
 * Menghasilkan atau mengambil CSRF token sesi.
 */
function getCsrfToken(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Memvalidasi CSRF token dari form POST.
 */
function validasiCsrfToken(?string $token): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Mengembalikan SVG Lucide Icon (stroke-width: 1.75px) tanpa emoji.
 */
function lucideIcon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'building'       => '<rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/>',
        'log-out'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'log-in'         => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/>',
        'user-plus'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/>',
        'plus'           => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'layout-grid'    => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
        'table'          => '<path d="M12 3v18"/><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/>',
        'wrench'         => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'alert-triangle' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'check-circle'   => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'clock'          => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'copy'           => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'check'          => '<polyline points="20 6 9 17 4 12"/>',
        'arrow-left'     => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'arrow-right'    => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'credit-card'    => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'shield-alert'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
        'bed-double'     => '<path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8"/><path d="M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4"/><path d="M12 4v6"/><path d="M2 18h20"/>',
        'user'           => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'door-open'      => '<path d="M13 4h3a2 2 0 0 1 2 2v14"/><path d="M2 20h3"/><path d="M13 20h9"/><path d="M10 12v.01"/><path d="M13 4.562v16.157a1 1 0 0 1-1.242.97L5 20V5.562a2 2 0 0 1 1.515-1.94l4-1A2 2 0 0 1 13 4.561Z"/>',
        'calendar'       => '<rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/>',
    ];

    $inner = $paths[$name] ?? '';
    $cls = $class !== '' ? ' class="' . e($class) . '"' : '';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"' . $cls . ' aria-hidden="true">' . $inner . '</svg>';
}
