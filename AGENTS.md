---

# Project Rules: KosKu (Sistem Manajemen Kos Modern Berbasis Web)

## 1. Referensi Wajib
- Selalu patuhi seluruh aturan visual, tipografi, dan larangan anti-slop di `DESIGN.md`.
- Selalu patuhi aturan bisnis (BR-01 s.d. BR-08), kebutuhan fungsional (KF-01 s.d. KF-08), dan non-fungsional (KNF-01 s.d. KNF-06, KD-01, KD-02).

## 2. Stack & Batasan File
- Backend: PHP Native (8.1/8.2) + MySQLi/PDO **Prepared Statements** (dilarang keras raw string interpolation SQL).
- Frontend: HTML5 + CSS3 custom (`assets/css/style.css`) + minimal vanilla JS. Tidak pakai framework SPA berat.
- Pertahankan struktur file PHP yang sudah ada (`index.php`, `koneksi.php`, `login.php`, `register.php`, `logout.php`, `dashboard.php`, `dashboard_penyewa.php`, `tambah.php`, `edit.php`, `hapus.php`). Tambahan file maksimal hanya `assets/css/style.css`, `database.sql`, dan `kendala.php`.

## 3. Aturan Bisnis Mutlak (Zero Tolerance)
- **BR-01 & BR-04 & KD-01:** Total 20 kamar tetap (`A01`–`A10` khusus `pria`, `B01`–`B10` khusus `wanita`). Sistem WAJIB menolak penempatan jika `penyewa.jenis_kelamin !== kamar_kos.zona_gender` dengan pesan: *"Peringatan: Penghuni [Pria/Wanita] tidak dapat ditempatkan di Zona [B/A] (Khusus [Wanita/Pria])."*
- **BR-02:** Tarif baku Bulanan = `1000000`, Tahunan = `10000000`.
- **BR-05 & BR-06:** Grace period = 3 hari kalender setelah `tgl_keluar`. Jika `status_bayar === 'pending'` dan hari ini > `tgl_keluar + 3 hari`, denda otomatis = `5%` dari `harga` (Bulanan: `Rp50.000`, Tahunan: `Rp500.000`).
- **BR-07:** Checkout (`hapus.php` atau aksi checkout di `edit.php`) melepaskan relasi penghuni (`nama_penghuni = NULL`, `id_penghuni = NULL`), mereset `harga = 0`, `tgl_masuk = NULL`, `tgl_keluar = NULL`, `status_bayar = 'pending'`, dan mengubah `status = 'kosong'`.
- **BR-08 & UC-06:** Penghuni hanya bisa melihat data kamarnya sendiri. Form laporan kendala wajib memvalidasi minimal 1 checkbox dicentang; jika opsi "Lainnya" dicentang, kolom deskripsi wajib diisi minimal 5 karakter.
- **KNF-01:** Password wajib di-hash dengan `PASSWORD_BCRYPT` (`cost => 10`). Wajib `session_regenerate_id(true)` saat login dan session idle timeout 30 menit (1800 detik).
- **Format:** Tanggal tampil `dd/mm/yyyy`, nominal `Rp1.000.000`, output HTML wajib di-escape dengan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.