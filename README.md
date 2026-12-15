# TransKinerja — Aplikasi Kinerja ASN Kementerian Transmigrasi RI

Aplikasi **pencatatan aktivitas harian (Log Book), pemantauan jam kerja, dan rekapitulasi kinerja ASN** Kementerian Transmigrasi Republik Indonesia, dibangun sesuai dokumen *Workflow Aplikasi TransKinerja*.

> **Tagline:** *Kinerja tercatat, pelayanan meningkat.*

---

## Teknologi

| Komponen | Teknologi |
|---|---|
| Backend | Laravel 11 · PHP 8.2+ |
| Frontend | Blade + Tailwind CSS (aset sudah di-build, hosting tidak wajib menjalankan build) |
| Database | MySQL / MariaDB (dapat juga SQLite untuk pengujian) |
| Ekspor Excel | PhpSpreadsheet (format **Formulir Laporan Bulanan** sesuai lampiran Lapkin) |
| Cetak PDF | Tampilan cetak siap-print (browser → Simpan sebagai PDF) |

## Fitur Utama (sesuai Workflow)

1. **Login modern** — branding Kementerian di kiri, form di kanan, tombol intip password, **CAPTCHA 5 karakter sisi server** (berlaku 10 menit, sekali pakai), throttling percobaan login, login via **username atau NIP**. **Verifikasi dua langkah (OTP)** opsional: setelah password benar, kode OTP dikirim ke email — bisa **ON/OFF** oleh Superadmin di *Pengaturan → OTP & Keamanan* (panjang kode, masa berlaku, dan batas percobaan dapat diatur; kode disimpan hanya sebagai hash SHA-256).
2. **Dashboard per peran** — Pegawai · Atasan · Admin Unit · Superadmin dengan ringkasan, tren aktivitas, dan status pelaporan.
3. **Log Book harian** — tanggal, **status kehadiran Masuk / Dinas / Sakit / Cuti** (Sakit/Cuti tidak perlu mengisi rincian kegiatan — Update 12 Des 2026), kegiatan, output, pengguna/penerima, **jenis tugas KS/KP/KT** (centang, **hanya satu kategori per kegiatan**), jam mulai–selesai (durasi otomatis), **bukti dukung** (lampiran berkas), riwayat pengajuan, **filter Tanggal/Rentang Tanggal** di samping filter bulan.
4. **Alur persetujuan** — `Draft → Diajukan → Disetujui`, dengan `Perlu Revisi` + catatan atasan. **Laporan disetujui tidak dapat diedit langsung** — hanya melalui mekanisme *buka kembali* oleh Superadmin (pejabat berwenang), lengkap dengan **audit trail**.
5. **Presensi & jam kerja** — clock-in/clock-out harian + rekap total jam kerja.
6. **Rekapitulasi & laporan** — harian/bulanan, filter pegawai/jenis tugas/output/status, **cetak Formulir Laporan Bulanan** identik file Excel Lapkin, **ekspor Excel (.xlsx)** — **identitas pegawai lengkap** (NIP terformat, pangkat, jabatan, status kepegawaian, TTL, agama, pendidikan, kontak) + **Ringkasan Produktivitas Bulanan** (total kegiatan, kehadiran hari terisi, total durasi jam kerja, rekap kategori).
7. **Monitoring & analitik** — perbandingan kinerja antar pegawai & antar unit, kelengkapan pelaporan (% hari terisi), rekap jam kerja.
8. **Pengelolaan data** — pegawai ASN (NIP, pangkat/golongan, jabatan, atasan, unit), unit kerja berjenjang, hak akses 4 level, **filter dropdown multi-centang** (unit kerja, status, peran, jenis kelamin, pendidikan, kemampuan renang & bahasa Inggris).
9. **Import Excel format Data Dashboard** — berkas *Data Dashboard.xlsx* instansi diunggah langsung tanpa template; NIP ada → diperbarui, NIP baru → ditambahkan; unit kerja (Es. II/I) otomatis dibuat; tanggal fleksibel (`12/1/2029`, `01 April 2028`, `2024-01-31`); **BUP kosong dihitung otomatis** (60 th Eselon I/II & Fungsional Madya, selain itu 58 th); kolom tambahan **Kemampuan Renang** & **Kemampuan Bahasa Inggris**; baris tidak valid dilewati & dilaporkan.
10. **Pengaturan** — periode pelaporan (buka/tutup pengajuan), referensi jenis tugas & output, **audit log**, profil & ganti password.
11. **Manajemen User (menu khusus Superadmin)** — lihat siapa saja yang **punya akses login** (aktif/nonaktif, login terakhir, tanpa email), **mapping akses login** (username, email tujuan OTP, password, peran/level akses), serta cabut/aktifkan akses dengan pengaman anti-lockout superadmin terakhir.
11. **UX pemerintahan modern** — sidebar dapat diciutkan jadi ikon (persisten) & drawer di mobile, header dengan pencarian global + notifikasi + profil + pemilih periode, tabel dengan filter/pagination, toast, empty state, konfirmasi aksi, mode terang, **PWA-ready** (dapat dipasang di layar utama).
12. **Keamanan** — validasi server, pembatasan percobaan login, hak akses diperiksa di backend (middleware `role:` + Policy), sesi aman.

## Pembagian Hak Akses

| Level | Peran | Ringkasan Kewenangan |
|---|---|---|
| 1 | **Pegawai ASN** | Mengelola Log Book sendiri, bukti dukung, mengajukan & memperbaiki revisi, unduh laporan pribadi; **melihat kalkulasi tunjangan kinerja & uang makan atas nama sendiri** (Update 12 Des 2026) |
| 2 | **Atasan / Pejabat Penilai** | Memeriksa, merevisi, menyetujui laporan bawahan; memantau tim |
| 3 | **Admin Bagian / Unit Kerja** | Kelola pegawai unit, status pelaporan & rekap unit |
| 4 | **Pimpinan** | **Melihat laporan kinerja seluruh pegawai** + monitoring lintas unit, **memantau antrean persetujuan & data pegawai lintas unit (read-only)** (tanpa menyetujui/mengelola) |
| 5 | **Superadmin** | Referensi organisasi, hak akses, **manajemen user & akses login**, periode & format pelaporan, data lintas unit, audit log, buka kembali laporan |

## Menjalankan Aplikasi

```bash
# 1. Konfigurasi .env (default: MySQL database "transkinerja")
DB_CONNECTION=mysql
DB_DATABASE=transkinerja
DB_USERNAME=root
DB_PASSWORD=

# 2. Migrasi + data contoh (unit kerja, pegawai, log Agustus 2026 dari file Excel)
php artisan migrate --seed

# 3. Jalankan
php artisan serve
# buka http://127.0.0.1:8000
```

> Aset frontend **sudah ter-build** di `public/build`. Jika mengubah CSS/JS: `npm install && npm run build`.


## Struktur Penting

```
app/
├── Http/Controllers/     # Login (+OTP), Dashboard, LogBook, Presensi, Persetujuan,
│                         # Laporan (cetak & ekspor Excel), Monitoring, Pegawai,
│                         # UnitKerja, ManajemenUser, Pengaturan, Notifikasi,
│                         # Pencarian, Captcha, Integrasi (E-Presensi & DGT)
├── Http/Middleware/      # EnsureRole (RBAC backend)
├── Models/               # User, UnitKerja, LogKegiatan, LogLampiran, ApprovalLog,
│                         # Presensi, AuditLog, AppNotification, TaskType, OutputRef,
│                         # PeriodeLaporan, OtpCode
├── Policies/             # LogKegiatanPolicy (cakupan akses + penguncian status)
└── Services/             # CaptchaService (GD), OtpService (verifikasi 2 langkah),
                          # AuditService, NotifikasiService
database/migrations/      # skema lengkap
database/seeders/         # data contoh realistis (termasuk log dari file Excel)
resources/views/          # Blade UI (layout, auth, 8 modul, komponen)
public/images/            # logo & favicon Kementerian Transmigrasi
public/manifest.json      # PWA manifest
tests/Feature/            # 12 uji otomatis (login+captcha, alur persetujuan, RBAC, jenis akun, dll)
```

## Pengujian

```bash
php artisan test   # 82 test, 531 assertions
```

### Pembaruan 12 Desember 2026 — dokumen "Catatan Masukan 12 Des"

1. **Menu penghitungan tukin & uang makan dapat diedit manual** — dialog
   "Ubah Manual" pada tabel Kalkulasi Tunjangan Kinerja & Uang Makan kini
   meliputi: tunkin bruto/bulan, potongan tunkin, uang makan per hari, hari
   uang makan, dan potongan uang makan. Nilai yang diubah ditandai **✎ manual**
   dan **dipertahankan** saat kalkulasi dihitung ulang; kolom yang dikosongkan
   dihitung ulang otomatis dari data kehadiran (pengelola: Admin Bagian &
   Superadmin; tercatat di audit log).
2. **Catatan kegiatan baru memakai Status Kehadiran "Masuk, Dinas, Sakit, Cuti"** —
   pilihan status di atas form Log Book. Bila memilih **Sakit / Cuti**, rincian
   kegiatan (output, nama kegiatan, pengguna, jam, jenis tugas) **tidak perlu
   diisi** — otomatis disembunyikan di form, nama kegiatan mengikuti status,
   dan pengajuan tanpa jenis tugas pun diterima. Status ditampilkan sebagai
   badge berwarna pada daftar & detail Log Book/Persetujuan. Kegiatan biasa
   (Masuk/Dinas) tetap wajib melengkapi rincian seperti sebelumnya.
3. **Menu Penghitungan Tunjangan Kinerja muncul pada akun pegawai** — kini semua
   peran (termasuk **Pegawai ASN**) melihat menu "Tunjangan & Uang Makan";
   akun pegawai menampilkan **kalkulasi atas nama pegawai tersebut sendiri**
   (dapat mengekspor Excel & cetak, tanpa hak kelola/ubah).
4. **Menu Buku Saku menampilkan Jenis-Jenis Buku Saku** — panel warna baku
   **Merah, Kuning, Hijau, Biru, dan Hitam** dengan jumlah catatan per jenis
   (sesuai cakupan peran), tampil untuk semua pengguna. Warna kategori
   penerapan dibakukan ke lima jenis tsb (kategori lama dimigrasikan
   otomatis; Superadmin memilih warna dari lima jenis ini).
5. Uji otomatis baru: `Update12DesTest` (menu tunjangan pada akun pegawai sesuai
   namanya, edit manual + ketahanan saat hitung ulang, Sakit/Cuti tanpa rincian
   kegiatan, jenis-jenis buku saku), penyesuaian `Update21NovTest`.

### Pembaruan 8 Desember 2026 — perbaikan temuan pentest 6–7 Des (laporan Tambak7 scan-1796526924174 + Laporan Scan Trijaya SCN-000007)

1. **Enam security header ditambahkan di semua respons** via middleware global
   `App\Http\Middleware\SecurityHeaders` (terdaftar di `bootstrap/app.php`) — menutup
   temuan #1–#3, #5, #6 Tambak7 dan 6 temuan "Missing Security Header" scanner Trijaya:
   - `Content-Security-Policy` (temuan #2, High) — `default-src 'self'` + script/style inline
     untuk Blade & Google Fonts sesuai rekomendasi scanner;
   - `X-Frame-Options: SAMEORIGIN` (temuan #3, Medium) — anti-clickjacking;
   - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (temuan #1, Medium);
   - `X-Content-Type-Options: nosniff` (temuan #5, Low);
   - `Referrer-Policy: strict-origin-when-cross-origin` (temuan #6, Low);
   - `Permissions-Policy: camera=(), microphone=(), geolocation=()` (temuan Trijaya).
2. **`robots.txt` diganti** (temuan #10, Low) — sebelumnya `Disallow:` kosong yang
   memperbolehkan seluruh situs diindeks; kini aplikasi internal memblok semua crawler (`Disallow: /`).
3. **`/.well-known/security.txt` dibuat** (temuan #9, Low) — kanal pelaporan kerentanan
   standar RFC 9116.
4. **`public/.htaccess`** — `X-Powered-By` dihapus dari respons (temuan #4, Server Info
   Leakage). *Catatan: header `Server: LiteSpeed` hanya bisa digeneralisasi lewat konfigurasi
   server (httpd.conf/panel hosting), bukan dari aplikasi.*
5. **Tidak bisa diperbaiki dari aplikasi (tindakan jaringan/DNS, diluar kode):**
   - temuan #7 SPF & #8 DMARC — tambahkan record TXT di DNS domain:
     `v=spf1 mx -all` dan `_dmarc` → `v=DMARC1; p=none; rua=mailto:...`;
   - port management (21 FTP, 3306 MySQL, dll. terbuka publik) — sebaiknya dibatasi firewall.
6. **Verifikasi** — 74 test otomatis lulus; header terkonfirmasi via curl pada `/login`,
   `/robots.txt`, dan `/.well-known/security.txt` (HTTP 200).

### Pembaruan 27 November 2026 — dokumen "Catatan Masukan 26 Nov - transkinerja"

Dokumen menegaskan cakupan pengembangan 7 modul sesuai KAK. Kelengkapan menu ↔ modul kini 7/7:

| Modul (KAK) | Menu aplikasi |
|---|---|
| Log Book/Catatan Kinerja Harian | Log Book |
| Dashboard dan Pemantauan Pimpinan | Dashboard + Monitoring |
| **Integrasi E-Presensi dan DGT** | **Integrasi E-Presensi & DGT (menu/modul baru)** |
| Rekapitulasi Kehadiran dan Kinerja Bulanan | Rekap Kehadiran + Laporan Kinerja |
| Kalkulasi Tunjangan Kinerja dan Uang Makan | Tunjangan & Uang Makan |
| Kategori Penerapan Buku Saku Pegawai | Buku Saku |
| Manajemen Pengguna dan Hak Akses | Manajemen User |

1. **Modul & menu baru "Integrasi E-Presensi & DGT"** (`/integrasi`) — sebelumnya hanya berupa tab
   status di Pengaturan (superadmin) kini menjadi modul utuh: kartu status kedua integrasi
   (E-Presensi & DGT: terhubung/aktif/koneksi gagal), statistik (pegawai terdata, baris harian,
   akun bertaut DigiTrans), **form import rekap E-Presensi lengkap dengan pilihan periode**,
   tabel **Periode Terdata** (per bulan/tahun: pegawai & baris + tautan rekap), tombol
   **Sinkron DGT** (manual — selain otomatis tiap 15 menit), dan **Riwayat Integrasi**
   (audit log import & sinkron).
2. **Hak akses modul integrasi** — Admin Bagian & Superadmin mengelola (import/sinkron);
   **Pimpinan memantau status & riwayat read-only**; Pegawai/Atasan tanpa akses.
   Dikunci di backend via middleware `role:` + Gate `kelola-integrasi`.
3. Tab Pengaturan → Integrasi kini mengarahkan ke modul baru (tombol "Buka Modul Integrasi").
4. Uji otomatis baru: `Update26NovTest` (menu per peran, halaman & RBAC, import via modul,
   sinkron DGT nonaktif → pesan gagal).

### Pembaruan 25 November 2026 (dokumen "temuan-transkinerja-24-Nov" + data absensi Oktober per unit kerja)

1. **Tombol "Kelola Periode" dibatasi peran** (temuan 1) — tombol pada dashboard kini hanya tampil
   untuk **admin bagian (admin unit) & superadmin**; Pegawai/Atasan/Pimpinan tetap melihat info periode
   aktif tanpa tombol. Admin bagian dapat membuka tab Pengaturan → Periode Pelaporan secara **hanya lihat**
   (tombol tambah/aktifkan periode tetap otoritas Superadmin).
2. **Jam presensi WIB (UTC+7)** (temuan 2) — jam besar halaman `/presensi` dihitung ulang di browser dengan
   zona waktu **dipatok `Asia/Jakarta`** (detik berjalan), sehingga selalu GMT+7 berapa pun konfigurasi
   server/zona pengunjung. Ditambah jaring pengaman di `AppServiceProvider`: bila konfigurasi ter-cache
   lama masih `UTC` dan `.env` tidak menetapkan `APP_TIMEZONE`, aplikasi memaksa `Asia/Jakarta`.
   > Pasca-deploy: jalankan `php artisan optimize:clear && php artisan config:cache` agar konfigurasi
   > zona waktu baru diambil server (penyebab jam UTC di produksi adalah config cache lama).
3. **Import kehadiran makin toleran terhadap format rekap unit kerja** —
   - membaca **semua sheet** (contoh berkas Banjarmasin berisi sheet PNS + PPPK);
   - baris lanjutan sel gabungan tanpa Nama/NIP (format BPPMT Pekanbaru) mewarisi pegawai baris sebelumnya;
   - filter **bulan/tahun periode** dari halaman (form import mengirim bulan/tahun) — blok sisa bulan lain
     pada berkas kerja unit (Januari/September/2024-2025) otomatis dibuang;
   - dedup baris ganda satu tanggal (blok salin-tempel) — dipilih baris paling informatif;
   - batas memori dinaikkan otomatis (berkas .xlsx banyak-format);
   - pemetaan unit memakai **kata utuh** (bugfix: unit "Itjen" pernah nyasar ke "Ditjen PEMK"
     karena substring), plus alias: Setjen → Sekretariat Jenderal Kementerian Transmigrasi,
     Balai Denpasar → BPPMT Denpasar, BPPMT PKU' → BPPMT Pekanbaru;
   - kolom KET berisi angka potongan ("0,5") tidak lagi tercatat sebagai keterangan.
4. **Bugfix migrasi zona waktu** — nama tabel `kehadiran_tpp`/`perhitungan_tpp` (sebelumnya salah tik
   `kehadiran_tpps`/`perhitungan_tpps` sehingga kolom timestamps kedua tabel tak ikut digeser).
5. **Data absensi Oktober 2026 dimuat** dari 8 berkas rekap unit kerja (Setjen, Ditjen PPKTrans, Itjen,
   Ditjen PEMT, BPPMT Denpasar/Pekanbaru, BBPPMT Yogyakarta, BPPMT Banjarmasin): **651 pegawai,
   14.322 baris harian**, 8 unit terpetakan; kalkulasi tunjangan & uang makan Oktober ikut dihitung.

### Pembaruan 23 November 2026 (keluhan WhatsApp + dokumen "temuan transkinerja 23 Nov 2026")

1. **Perbaikan 403 untuk Pimpinan** — dari dashboard, tautan Pegawai & Persetujuan kini dapat dibuka
   akun Pimpinan (sebelumnya 403 Forbidden). Pimpinan membaca daftar pegawai lintas unit & memantau
   antrean/riwayat persetujuan secara read-only; aksi setujui/revisi/buka-kembali serta kelola pegawai
   (tambah/ubah/nonaktifkan/import/reset password) tetap dibatasi admin unit & superadmin.
   Sidebar pimpinan kini memuat menu Persetujuan & Pegawai.
2. **Lupa password kini berupa tautan & halaman pemulihan** — `/lupa-password`: masukkan
   username/NIP/email → kode OTP dikirim ke email terdaftar → atur password baru (throttle,
   sekali pakai; akun terintegrasi DigiTrans diarahkan mengubah password di DigiTrans).
3. **Zona waktu WIB (GMT+7)** — `APP_TIMEZONE` default kini `Asia/Jakarta` (config, .env, .env.production);
   migrasi `2026_11_23_000001` menggeser data datetime lama (presensi clock-in/out, riwayat, dsb.)
   +7 jam agar riwayat tetap konsisten. Jam presensi/dashboard kini menampilkan waktu WIB.
4. **Halaman login** — logo diberi padding atas agar tidak mepet; muncul notifikasi sukses setelah reset password.
5. **Modal Import Excel (Pegawai)** — desain ulang: header berwarna, langkah 1-2-3 ringkas,
   zona unggah drag & drop + tampil nama berkas, tombol template & catatan akun baru.
6. **Pengaturan** — perbaiki teks `&amp;` yang tampil mentah pada subjudul (double-escape Blade)
   dan tab bar kini membungkus rapi (wrap) alih-alih scroll horizontal yang tampak kacau.

### Pembaruan 21 November 2026 (dokumen "Update TRANSKINERJA 21 Nov 2026" + rekap E-Presensi)

Modul baru sesuai KAK (basis data boleh kosong/simulasi) — kini lengkap 7 modul pengembangan:

1. **Modul Log Book / Catatan Kinerja Harian** — sudah tersedia (sejak awal).
2. **Modul Dashboard & Pemantauan Pimpinan** — sudah tersedia (Dashboard per peran + Monitoring).
3. **Modul Integrasi E-Presensi & DGT** — DGT (DigiTrans) via sinkronisasi database; **E-Presensi via import file Excel rekapitulasi kehadiran** (.xls/.xlsx) langsung dari menu **Rekap Kehadiran** tanpa template. Status kedua integrasi dipantau di menu khusus **Integrasi E-Presensi & DGT** (sejak 26 Nov 2026) serta ringkasan di *Pengaturan → Integrasi*.
4. **Modul Rekapitulasi Kehadiran & Kinerja Bulanan** — menu **Rekap Kehadiran**: rekap per pegawai (HK · H · D · CT/CB/CM/CAP · S · A · TB · hari terlambat · total menit potongan), rincian harian per pegawai, filter bulan/tahun/unit + pencarian, ekspor Excel & cetak. Cakupan data mengikuti peran (pegawai = NIP sendiri, admin unit = satu unit, pimpinan & superadmin = semua).
5. **Modul Kalkulasi Tunjangan Kinerja & Uang Makan** — menu **Tunjangan & Uang Makan**: hitung otomatis dari rekap kehadiran; potongan tunkin per hari bertingkat menurut menit keterlambatan/pulang cepat (≤30′ 0,5% · ≤60′ 1% · ≤90′ 1,5% · >90′ 2% — sesuai legenda file rekap), alpa memotong tunkin (default 5%) & uang makan; besaran bruto & uang makan/hari dikelola Superadmin (*Pengaturan → Tunjangan & Uang Makan*) dan tetap dapat diubah per pegawai; ekspor Excel + format cetak tanda tangan PPK.
6. **Modul Kategori Penerapan Buku Saku Pegawai** — menu **Buku Saku**: setiap pegawai mencatat hal penting pekerjaan dan mengelompokkannya per **kategori penerapan** (SOP, Kinerja & Pelaporan, Kehadiran, Tunjangan & Kesejahteraan, Disiplin & Etika, Informasi Umum — kategori dikembangkan/diaktifkan oleh Superadmin).
7. **Modul Manajemen Pengguna & Hak Akses** — sudah tersedia (menu Manajemen User + hak akses 4 level + RBAC middleware).

**Format file rekap E-Presensi yang didukung** (contoh realisasi: *REKAPITULASI KEHADIRAN TPP BULAN OKTOBER TAHUN 2026.xls*): kolom Nama · NIP/NIK · Tanggal · Jam Masuk · Jam Pulang · Check in · Check out · KET · Terlambat · Plg, Cepat · Unit Kerja. Pecahan waktu Excel (`0,3125` = 07.30) & tanggal serial (46296 = 2026-10-01) dikonversi otomatis; kode **D/CT/S/A/TB/CB/CM/CAP** pada kolom check-in/out dikenali sebagai status; **R** (rapat) menjadi keterangan; header per blok pegawai boleh berulang; NIP salah ketik pada satu pegawai (nama+unit sama, beda digit akhir) dirapikan otomatis ke NIP yang paling sering muncul; import ulang periode sama bersifat idempoten (mengganti data lama). Terlambat/pulang cepat/menit potongan dihitung ulang aplikasi dari jadwal vs realisasi. Unit kerja baru pada file dibuat otomatis.

Data contoh Oktober 2026 (7 pegawai TPP: Setjen, Setditjen, PPKTrans, Ditjen PEMK — 22 hari kerja, 154 baris) tersedia lewat `php artisan migrate:fresh --seed` atau seeder `TppOkt2026Seeder`.

### Pembaruan 6 November 2026 — jenis akun (poin 12)

1. **Empat jenis akun dipertegas** — pegawai, **admin bagian** (label peran kini "Admin Bagian / Unit Kerja" sesuai istilah dokumen), pimpinan & super admin.
2. **Pimpinan & superadmin melihat data SEMUA pegawai** di seluruh modul — diperbaiki: pencarian global sebelumnya hanya menampilkan kegiatan milik sendiri bagi pimpinan.
3. **Semua jenis akun dapat mencatat presensi** — termasuk pimpinan yang sebelumnya tidak bisa mengakses menu Presensi.
4. Uji otomatis baru: `JenisAkunTest` (cakupan laporan, pencarian global & presensi untuk tiap jenis akun).

### Pembaruan 23 Oktober 2026 (dokumen "Update tgl 23 Oktober 2026")

1. **Kategori pekerjaan KS/KP/KT hanya satu pilihan** per kegiatan (checkbox satu centang; data lama yang ganda dirapikan otomatis via migrasi).
2. **Role baru: Pimpinan** — dapat melihat laporan kinerja & monitoring seluruh pegawai; akun pegawai/admin bagian/superadmin tetap sesuai kewenangan.
3. **Judul aplikasi** di samping logo menjadi **TRANSKINERJA** ⏎ **Kementerian Transmigrasi RI** (sidebar & halaman login).
4. **Filter Log Book Tanggal/Rentang Tanggal** (Dari–Sampai) di samping filter bulan.
5. **Perbaikan unduhan laporan**: tanda "√" pada PDF kini ter-render benar (font DejaVu), ekspor Excel identitas pegawai dilengkapi (NIP terformat 8-6-1-3, status kepegawaian, TTL, agama, pendidikan, kontak) + blok **Ringkasan Produktivitas Bulanan** (produktivitas, kehadiran, target kerja), dan kompatibilitas PHP 8.5 pada penulisan kolom Excel.

### Integrasi DigiTrans — akses login & data pegawai mengikuti DigiTrans

Sesuai dokumen update: *"akses login dan data pegawai sama dengan DIGITRANS"*. TransKinerja **hanya membaca** (SELECT) database DigiTrans di server yang sama:

- **Login**: password diverifikasi langsung dari DigiTrans (`users` JOIN `employees`). Pegawai DigiTrans cukup masuk dengan **email / NIP + password DigiTrans** — akun TransKinerja dibuat otomatis (auto-provision) dan password kedua aplikasi selalu identik. Login lokal tetap berlaku bila integrasi dimatikan.
- **Data pegawai tersinkron lengkap**: NIP, nama, jabatan, unit kerja (dibuat otomatis bila belum ada), pangkat, status kepegawaian (PNS/CPNS/PPPK), jenis kelamin, tempat/tanggal lahir, agama, alamat, telepon, pendidikan, TMT jabatan, kenaikan pangkat, dan batas usia pensiun — semuanya dari tabel `employees` + referensi DigiTrans.
- **Status aktif akun** mengikuti `users.is_active` DigiTrans (master tunggal); akun yang dihapus di DigiTrans otomatis dinonaktifkan (riwayat kinerja tetap utuh).
- **Role, atasan, dan OTP** tetap dikelola Superadmin TransKinerja (akun baru otomatis berperan Pegawai).
- **Sinkronisasi otomatis tiap 15 menit** (Laravel scheduler), tombol **Sinkron DigiTrans** di halaman Pegawai, atau `php artisan digitrans:sync`. Cek koneksi & mapping: `php artisan digitrans:cek`.
- Mapping tabel/kolom dikelola di `config/digitrans.php` + `.env` (format `tabel.kolom`); kolom/tabel yang tidak ada otomatis dilewati tanpa error.

Mencakup: CAPTCHA salah/dibenarkan, login username & NIP, **alur OTP lengkap (ON/OFF, kode salah/kedaluwarsa, kirim ulang, hash tersimpan)**, **menu Manajemen User (halaman, mapping peran, cabut/aktifkan akses, anti-lockout superadmin, hanya superadmin)**, alur lengkap Log Book (draft → diajukan → revisi → setujui), larangan edit laporan disetujui/diajukan, RBAC semua modul, seluruh halaman, ekspor Excel, presensi.

## Catatan Kebijakan (dari dokumen workflow)

- **Definisi resmi kode KS, KP, KT** menunggu konfirmasi Biro SDM — saat ini ditandai di *Pengaturan → Referensi* dan dapat disesuaikan tanpa memengaruhi data.
- Keputusan bisnis **clock-in/out vs durasi mandiri** masih dibahas dengan Biro SDM — aplikasi mengakomodasi **keduanya** (presensi clock-in/out + durasi jam kerja pada Log Book), dan menu Presensi mudah dinonaktifkan bila kebijakan memilih durasi mandiri.
- Periode pelaporan mengatur jendela pengajuan; pengajuan ditolak otomatis saat periode ditutup (kecuali koreksi Superadmin).

### Catatan teknis PHP 8.5
File `vendor/laravel/framework/config/database.php` pada Laravel 11 masih memuat konstanta `PDO::MYSQL_ATTR_SSL_CA` yang *deprecated* di PHP 8.5. Patch kecil sudah diterapkan pada file vendor tersebut; jika menjalankan `composer install` ulang dan muncul notice deprecation, terapkan kembali (atau jalankan di PHP 8.2–8.4 yang resmi didukung).
# transkinerja
