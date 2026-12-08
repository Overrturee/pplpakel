# DESIGN.md — KosKu (Sistem Manajemen Kos)

## 1. Aesthetic Direction: "Architectural Ledger"
KosKu adalah aplikasi manajemen properti kos 20 unit di Medan. Desain harus terasa seperti alat operasional nyata buatan engineer & desainer senior — bukan template dashboard AI generik.

### STRICT ANTI-SLOP BAN LIST (DILARANG KERAS)
- DILARANG menggunakan gradasi ungu/biru/neon (`linear-gradient(135deg, #667eea, #764ba2)`).
- DILARANG menggunakan glassmorphism (`backdrop-filter: blur`) pada kartu dashboard atau tabel.
- DILARANG menggunakan drop-shadow tebal atau berwarna (`box-shadow: 0 20px 40px rgba(0,0,255,0.2)`).
- DILARANG menggunakan emoji di tombol, heading, atau badge (contoh: 🏠, ✅, 👋, 💾). Wajib gunakan ikon SVG **Lucide Icons** (stroke-width: 1.75px) yang konsisten.
- DILARANG menggunakan copywriting klise AI ("Selamat datang di solusi manajemen kos masa depan yang inovatif!"). Gunakan bahasa operasional Indonesia yang singkat, natural, dan langsung ke inti.
- DILARANG menggunakan font generik Inter/Roboto/Poppins dengan bobot seragam.

## 2. Typography System
Load via Google Fonts di `<head>` (hanya 2 font, tanpa font monospace):
- **UI, Headings, & Seluruh Teks:** `Plus Jakarta Sans` & `Inter` (Weights: 400, 500, 600, 700). Heading menggunakan tight tracking (`letter-spacing: -0.025em`).
- **Angka, Kode Kamar, Nominal Rupiah, & Tanggal:** Tetap menggunakan `Plus Jakarta Sans` / `Inter` dengan `font-variant-numeric: tabular-nums;` agar lebar angka sejajar tanpa terasa seperti terminal CLI.
  - Terapkan pada: `A01`–`B10`, `Rp1.000.000`, `Rp50.000`, `21/06/2026`, nomor rekening, dan countdown `H-3`.

## 3. Color Palette (Elevated SRS Section 5.1)
Mengikuti skema warna pembeda wajib SRS Bab 5.1 namun dikemas dengan kontras editorial yang hangat dan berkarakter:
- **Canvas Background:** `#EAE5DC` (Warm Sandstone dengan pola titik halus `radial-gradient(#D4CDC0 1px, transparent 1px)` `20px × 20px`)
- **Surface / Card:** `#FAF8F5` (Warm Ivory) dengan hairline border `1px solid #D8D1C5` (radius `8px`–`12px`)
- **Subtle Surface (Table Header / Well):** `#EFECE5` (Warm Clay header `#E4DDD2`, Soft Linen hero `#F4F1EA`)
- **Dark Editorial Band & Navbar:** `#1E2923` (Deep Forest Slate, border `#2E3B34`, card gelap `#27352E`, teks `#F8F7F4`)
- **Primary Ink:** `#18181B` (Zinc 900)
- **Secondary Ink:** `#52525B` (Zinc 600)
- **Muted Ink:** `#71717A` (Zinc 500)
- **Primary Accent (Terracotta):** `#C85A32` | Hover `#AE4924` | Soft Tint `#FDF1EC` | Highlight Terang `#F4A27E` (untuk seluruh tombol CTA utama, tab aktif, dan focus ring input)
- **Semantic Tokens (SRS 5.1 Compliant):**
  - **Zona A (Pria):** Accent `#0D6EFD` | Soft BG `#EFF6FF` | Border `#BFDBFE` | Text `#1D4ED8`
  - **Zona B (Wanita):** Accent `#D63384` | Soft BG `#FDF2F8` | Border `#FBCFE8` | Text `#BE185D`
  - **Kosong / Lunas / Aman:** Accent `#198754` | Soft BG `#ECFDF5` | Border `#A7F3D0` | Text `#047857`
  - **Terisi / Tunggakan / Denda:** Accent `#DC3545` | Soft BG `#FEF2F2` | Border `#FECACA` | Text `#B91C1C`
  - **Peringatan H-3 / Grace Period:** Accent `#D97706` | Soft BG `#FFFBEB` | Border `#FDE68A` | Text `#B45309`

## 4. Layout & Signature Components
1. **Admin Dashboard (`dashboard.php` — Optimized Desktop >= 1280px):**
   - Top bar tipis (`56px`, `#FFFFFF`, border-bottom `1px solid #E4E2DA`) dengan logo monogram `KosKu` (kotak tajam `#18181B`), indikator sesi, dan tombol logout.
   - **KPI Strip Kompak (4 metrik tanpa fluff):** Okupansi (`X/20 Kamar`), Kamar Kosong, Tagihan Pending/Denda, Tiket Kendala Aktif.
   - **Dual-View Toggle:** Admin bisa pindah antara **Denah Visual 20 Kamar** (2 blok sejajar: Sayap A Pria `A01–A10` & Sayap B Wanita `B01–B10` berbentuk grid 5×2 yang rapi, masing-masing kartu punya strip warna kiri 3px sesuai zona, kode kamar besar dengan `tabular-nums`, status pill, dan tombol aksi cepat) dan **Tampilan Tabel Operasional**.
   - **Filter Bar:** Semua | Zona Pria | Zona Wanita | Kosong | Terisi | Kena Denda.
   - **Tab / Drawer Tiket Kendala (UC-07):** Daftar laporan kerusakan dari penghuni dengan dropdown ubah status (`Menunggu Penanganan`, `Sedang Dikerjakan Teknisi`, `Selesai Diperbaiki`).
2. **Tenant Portal (`dashboard_penyewa.php` — Mobile-First >= 360px):**
   - Layout terpusat `max-width: 720px` agar terasa seperti aplikasi mobile native yang nyaman di HP.
   - **Boarding-Pass Style Room Card:** Menampilkan nomor kamar besar (`A01`), badge zona, badge sisa hari dinamis (Hijau aman, Kuning H-3, Merah lewat tempo), serta rincian tabel biaya pokok + denda 5% + total tagihan.
   - **Panduan Rekening Resmi:** Kartu rekening BCA & Mandiri a.n. Admin KosKu lengkap dengan tombol **Salin No. Rekening** (1 klik + feedback toast halus).
   - **State Belum Di-plot (UC-05 Alt 2a):** Empty state yang tenang & jelas jika penghuni belum dialokasikan kamar, menyembunyikan rincian tagihan & form kendala.
   - **Form Lapor Kendala (UC-06):** Custom checkbox tiles yang enak disentuh di layar HP + riwayat tiket laporan miliknya beserta status terkini.
3. **Auth Pages (`login.php`, `register.php`):**
   - Split-screen di desktop (kiri: panel editorial gelap `#18181B` dengan background `assets/img/auth-bg.jpg` dan overlay `rgba(24, 24, 27, 0.72)` dengan tipografi tajam info KosKu; kanan: form bersih di atas `#F7F6F2`), otomatis stack rapi jadi 1 kolom di HP.
4. **Modals & Konfirmasi (SRS 5.1):**
   - Aksi kritis (`Checkout Kamar` dan `Konfirmasi Lunas`) wajib menggunakan custom confirmation modal yang jelas (bukan `window.confirm()` bawaan browser).