# FortiLearn — Modern Multi-Category E-Learning Platform

**FortiLearn** adalah platform pembelajaran daring (*e-learning marketplace & learning management system*) berbasis web yang mempertemukan instruktur profesional dengan pembelajar di berbagai bidang industri—mulai dari pengembangan web (*Frontend & Backend*), *UI/UX Design*, *Data & AI*, *Bisnis Digital*, hingga *Cyber Security*.

Aplikasi ini dibangun menggunakan **Native PHP 8.2**, **HTML5**, **CSS (Tailwind CSS)**, **JavaScript murni (Vanilla JS)**, **MySQL 8.0**, dan **Apache Web Server**, serta dikemas secara utuh menggunakan **Docker & Docker Compose**.

---

## 🛠️ Spesifikasi Teknologi (*Tech Stack*)

- **Backend**: Native PHP 8.2 (Arsitektur MVC murni tanpa framework pihak ketiga, `PDO` Prepared Statements)
- **Frontend**: HTML5, Tailwind CSS, & Vanilla JavaScript (Tanpa Node.js)
- **Database**: MySQL 8.0 (InnoDB dengan dukungan *Row-Level Locking* & *Foreign Key Constraints*)
- **Web Server**: Apache 2.4 (`mod_rewrite`, `mod_headers`, isolasi `DocumentRoot` ke `/public`)
- **Containerization**: `Dockerfile` & `docker-compose.yml`

---

## ✨ Fitur yang Tersedia

### 1. Katalog & Eksplorasi Pembelajaran
- **Multi-Kategori & Pencarian**: Filter kursus berdasarkan kategori bidang (*Frontend*, *Backend*, *UI/UX Design*, *Data & AI*, *Bisnis*, *Cyber Security*), pengurutan harga/terbaru, serta pencarian kata kunci.
- **Halaman Detail & Pratinjau Silabus**: Informasi lengkap mengenai instruktur, daftar bab, modul video/PDF, serta ulasan dan rating dari siswa terdaftar.
- **Wishlist Interaktif**: Simpan kursus pilihan untuk dipelajari atau dibeli kemudian.

### 2. Ruang Belajar Interaktif (*Classroom Player*)
- **Pemutar Video HD & Streaming Privat**: Pemutar kelas interaktif 16:9 dengan pengaturan kecepatan (`1.0x` – `2.0x`), *timeline scrubbing*, indikator bagian materi, mode layar penuh, serta dukungan *HTTP Range (`206 Partial Content`)* untuk *video seeking*.
- **Pembaca Dokumen PDF Terintegrasi**: Akses materi bacaan PDF secara langsung di browser maupun pengunduhan berkas dari ruang penyimpanan terisolasi bagi peserta terdaftar.

### 3. Saldo Selamat Datang & Dompet Belajar
- **Saldo Awal Pengguna Baru**: Setiap akun pembelajar (`student`) yang baru mendaftar memperoleh saldo awal **Rp 200.000** yang tercatat otomatis di buku besar transaksi.
- **Simulasi Top-Up & Checkout Atomik**: Halaman pengisian saldo dengan simulasi menu pembayaran (*Virtual Account* & QRIS), pemrosesan pembelian kelas secara atomik dengan penguncian baris database, serta penerbitan kwitansi digital (*invoice*) pada menu Riwayat Transaksi.

### 4. Studio Instruktur (*Instructor Workspace*)
- **Portal Login & Registrasi Khusus Instruktur**: Jalur autentikasi dan pendaftaran tersendiri bagi pengajar (`/instructor/login` & `/register/instructor`).
- **Manajemen Kursus & Curriculum Builder**: Pembuatan kursus baru, penyusunan bab (*sections*), pengunggahan materi video MP4, dokumen PDF, dan *thumbnail* ke penyimpanan privat, serta pengajuan publikasi kursus ke Admin.
- **Analitik Penjualan & Ulasan**: Pemantauan pendapatan 6 bulan terakhir, daftar pembeli per kursus, dan distribusi rating ulasan siswa.

### 5. Panel Administrasi (*Admin Console*)
- **Navigasi Terfokus Admin**: Antarmuka khusus pengelolaan sistem yang terpisah dari menu katalog siswa.
- **Manajemen Pengguna**: Pencarian akun berdasarkan peran/status, penonaktifan akun beserta pencabutan seluruh sesi aktif pengguna secara instan, dan pengaktifan kembali akun.
- **Moderasi & Re-Moderasi Kursus**: Peninjauan materi kursus yang diajukan instruktur (*approve* / *reject* disertai alasan), termasuk pengiriman ulang otomatis ke antrean review apabila kursus yang sudah terbit diubah oleh instruktur.
- **Audit Log Aktivitas**: Pencatatan dan pemfilteran peristiwa penting keamanan dan administrasi sistem.

---

## 👥 Pengguna, Peran, dan Hak Akses (*Users & Roles*)

| Peran | Deskripsi | Hak Akses & Ruang Kerja |
| :--- | :--- | :--- |
| **Admin** (`admin`) | Pengelola utama dan moderator sistem. | • Mengakses **Admin Console** (`/admin/dashboard`)<br>• Mengelola status aktif/nonaktif akun pengguna (`/admin/users`)<br>• Meninjau, menyetujui, atau menolak pengajuan kursus instruktur (`/admin/courses`)<br>• Memantau **Audit Log** aktivitas sistem (`/admin/audit-logs`) |
| **Instructor** (`instructor`) | Pengajar dan penyusun materi kursus. | • Masuk melalui portal khusus (`/instructor/login`) ke **Studio Instruktur** (`/instructor/dashboard`)<br>• Membuat, mengubah, dan menghapus kursus miliknya sendiri (`/instructor/courses`)<br>• Menyusun bab (*sections*) dan mengunggah materi video MP4 / modul PDF<br>• Mengajukan kursus ke antrean moderasi Admin<br>• Memantau laporan penjualan dan ulasan kursusnya (`/instructor/students`, `/instructor/reviews`) |
| **Users / Students** (`student`) | Pembelajar dan peserta kursus. | • Menjelajahi katalog, kategori, wishlist, dan pusat bantuan<br>• Memperoleh saldo selamat datang **Rp 200.000** saat registrasi akun baru<br>• Mengakses **Dompet Belajar** (`/wallet`), simulasi top-up, dan membeli kursus (`/checkout/{id}`)<br>• Melihat riwayat transaksi & kwitansi miliknya (`/transactions`)<br>• Memutar materi video/PDF kelas yang dimiliki serta memberikan ulasan kursus |

---

## 📁 Struktur Folder

```text
FortiLearn/
├── Dockerfile                      # Definisi image PHP 8.2 + Apache dengan ekstensi MySQL & GD
├── docker-compose.yml              # Orkestrasi container 'app' (Apache+PHP) dan 'db' (MySQL 8.0)
├── docker/
│   ├── apache/000-default.conf     # Konfigurasi VirtualHost Apache (DocumentRoot ke /public)
│   ├── php/security.ini            # Pengaturan keamanan runtime PHP & sesi cookie
│   └── entrypoint.sh               # Inisialisasi skema database & seeder otomatis saat startup
├── .env.example                    # Contoh konfigurasi environment variabel aplikasi & database
├── public/                         # Direktori publik web server Apache
│   ├── .htaccess                   # Aturan rewrite URL bersih ke Front Controller
│   └── index.php                   # Entry point utama aplikasi HTTP
├── database/
│   ├── schema.sql                  # Skema tabel relasional MySQL 8.0 InnoDB
│   └── seed.php                    # Seeder katalog kursus multi-kategori & media pembelajaran
├── src/
│   ├── bootstrap.php               # Inisialisasi autoloader, environment, view, dan rute
│   ├── helpers.php                 # Fungsi utilitas tampilan, XSS escaping, CSRF, & format data
│   ├── routes.php                  # Definisi seluruh rute aplikasi & pembatasan hak akses peran
│   ├── Core/                       # Kernel Native PHP (Router, Database PDO, Session, Csrf, Gate, Validator, Audit, RateLimiter, SecurityHeaders, View)
│   ├── Policies/                   # Aturan otorisasi kepemilikan data (CoursePolicy, TransactionPolicy, UserPolicy)
│   ├── Services/                   # Layanan bisnis inti (PaymentService, FileUploadService, CourseAccessService, DummyMediaGenerator)
│   └── Controllers/                # Kontroler modul Auth, Student, Instructor, Admin, & Streaming Media
├── views/                          # Template antarmuka HTML + PHP murni
│   ├── layouts/                    # Layout utama 3-zona aplikasi & layout Studio Instruktur
│   ├── auth/                       # Halaman login siswa, login instruktur, registrasi, & reset kata sandi
│   ├── catalog/                    # Katalog utama, kategori, kursus saya, wishlist, detail kelas, & bantuan
│   ├── checkout/                   # Halaman konfirmasi pembelian kursus
│   ├── wallet/                     # Halaman Dompet Belajar & menu pembayaran simulasi top-up
│   ├── transactions/               # Riwayat transaksi & halaman kwitansi digital
│   ├── instructor/                 # Halaman Studio Instruktur, analitik penjualan, ulasan, & curriculum builder
│   ├── admin/                      # Halaman dashboard admin, manajemen user, moderasi kursus, & audit log
│   └── errors/                     # Halaman penanganan status kesalahan HTTP
├── storage/
│   ├── private/courses/            # Direktori terisolasi di luar webroot untuk berkas MP4, PDF, & thumbnail
│   └── logs/                       # Pencatatan log aplikasi & simulasi pengiriman tautan reset kata sandi
└── tests/
    └── security_suite.php          # Suite pengujian otomatis CLI untuk fitur & keamanan aplikasi
```

---

## 🚀 Cara Menjalankan Aplikasi dengan Docker Compose

### Prasyarat
- **Docker Desktop** (atau Docker Engine + Docker Compose plugin)

### Langkah Menjalankan
1. **Clone Repositori**
   ```bash
   git clone https://github.com/Hyphen-14/FortiLearn.git
   cd FortiLearn
   ```

2. **Siapkan File `.env` (Opsional untuk Kustomisasi Akun Admin)**
   ```bash
   cp .env.example .env
   ```
   Untuk menetapkan password awal akun **Admin** (`admin@fortilearn.local`), isi nilai `ADMIN_SEED_PASSWORD` di dalam file `.env` (mendukung teks langsung maupun Bcrypt hash).

3. **Bangun & Jalankan Container**
   ```bash
   docker compose up -d --build
   ```
   Saat pertama kali menyala, container `app` akan otomatis menunggu `db` (MySQL 8.0) siap, membuat seluruh tabel dari `database/schema.sql`, serta mengisi katalog awal beserta berkas materi pelajaran.

4. **Akses Aplikasi**
   Buka browser dan kunjungi:
   ```text
   http://localhost:8000
   ```

5. **Menghentikan Aplikasi**
   ```bash
   docker compose down
   ```

---

## 🧪 Menjalankan Pengujian Otomatis

Untuk memverifikasi seluruh fungsi dan kontrol keamanan aplikasi:
```bash
# Melalui container Docker
docker compose exec app php tests/security_suite.php

# Atau melalui PHP CLI lokal
php tests/security_suite.php
```
