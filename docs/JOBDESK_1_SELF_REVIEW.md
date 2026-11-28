# Self Review White-Box: Jobdesk 1 (Auth & Admin Engine)

> **Mata Kuliah:** COMP6695001 Secure Programming (AOL SOCS BINUS University)
> **Aplikasi:** FortiLearn
> **Cakupan:** branch `main`, commit `060130e` (stack native PHP 8.2, MySQL 8.0, Apache, Docker Compose)
> **Tujuan:** mengaudit modul sendiri dengan cara yang sama seperti kelompok penilai pada Sesi 10, lalu menutup celah yang ditemukan sebelum kode dibekukan.

---

## 1. Metode

1. **Review kode.** Alur dari input pengguna sampai operasi sensitif ditelusuri di `src/`: form login, register, lupa dan reset kata sandi, filter dan aksi admin, isi `audit_logs`, serta router, sesi, CSRF, dan rate limiter yang mendasarinya.
2. **Penelusuran alur bisnis secara manual.** Fitur moderasi course diuji dari sudut pandang instruktur yang berniat jahat: apa yang masih bisa diubah setelah admin menyetujui course?
3. **Verifikasi setelah migrasi stack.** Modul ini awalnya dibuat di Laravel lalu ditulis ulang ke PHP native. Setiap kontrol dari versi Laravel dicek ulang pada kode native (bagian 4).
4. **Bukti.** Setiap kontrol punya test otomatis di `tests/security_suite.php` atau skenario uji di bagian 4.

## 2. Hasil review kode

| Area | Hasil pemeriksaan |
|---|---|
| SQL injection | Semua query memakai PDO prepared statement dengan emulasi dimatikan. Pencarian pengguna memakai `ESCAPE '!'`; filter peran, status akun, status course, dan jenis event dibatasi daftar nilai tetap. |
| XSS | Semua output template auth dan admin memakai `e()`. Sisa `<?= ?>` tanpa `e()` hanya mencetak literal kelas CSS, atribut statis, angka, atau URL dari `route()` yang sudah di-`rawurlencode`. |
| Kontrol akses admin | Semua route `/admin/*` melewati `auth` dan `role:admin`, lalu `Gate::authorize` di controller. Admin tidak bisa mengubah status dirinya sendiri atau admin lain. |
| Sesi | ID sesi diganti saat login dan register. Baris `sessions` dihapus saat akun dinonaktifkan atau kata sandi direset, dan router memutus sesi tanpa baris pada request berikutnya. |
| Reset kata sandi | Tautan dibangun dari `APP_URL`, token disimpan sebagai hash SHA-256 dan dibandingkan dengan `hash_equals`, pesan sama untuk email terdaftar maupun tidak, token berlaku 30 menit. |
| Mass assignment | Tidak ada. Setiap `INSERT` dan `UPDATE` menyebut kolomnya satu per satu; peran pendaftar ditentukan route. |
| CSRF | `Csrf::verify` dijalankan router untuk semua metode selain GET, HEAD, dan OPTIONS, sebelum middleware dan controller. |
| Kebocoran error | `display_errors = Off` di container; halaman error memakai template sendiri tanpa stack trace. |

## 3. Temuan yang diperbaiki

### SR-01: Moderasi course bisa dilewati setelah course terbit

| | |
|---|---|
| **Severity** | Medium |
| **Kategori** | Broken Access Control (business logic), OWASP A01 |
| **Lokasi** | `src/Controllers/Instructor/CourseController.php` `update()`, `LessonController.php` `store()`, `SectionController.php` `store()` dan `update()` |
| **Status** | Diperbaiki (ditemukan di versi Laravel, perbaikannya dipertahankan di versi native) |

**Masalah.** Setelah admin menyetujui course, instruktur masih bisa mengganti judul, deskripsi, harga, thumbnail, bab, dan menambah materi baru. Status tetap `published`, sehingga semua perubahan langsung tampil di katalog tanpa pernah dilihat admin. Persetujuan admin hanya melindungi versi pertama course.

**Skenario serangan.** Instruktur mengajukan course yang wajar sampai disetujui. Setelah terbit, ia mengganti deskripsi, menaikkan harga, dan mengunggah PDF baru berisi tautan phishing. Pembeli baru dan siswa lama langsung melihat konten yang tidak pernah direview.

**Perbaikan.**

1. `CourseAccessService::flagForReReview()` dipanggil sebelum setiap perubahan konten oleh instruktur (`CourseController.php:184`, `LessonController.php:91`, `SectionController.php:31` dan `:64`). Course yang `published` kembali ke `pending_approval`, keluar dari katalog dan checkout, dan event `course.resubmitted_after_edit` dicatat.
2. Kolom `courses.approved_at` menyimpan waktu persetujuan terakhir. Admin mengisinya saat menerbitkan course.
3. `CourseAccessService::isAccessibleBy()` dipakai di halaman course, daftar Kursus Saya, streaming materi, dan thumbnail. Publik hanya melihat course `published`. Siswa yang sudah membeli tetap bisa membuka course selama menunggu review ulang (atau setelah perubahan ditolak), karena mereka sudah membayar dan course pernah disetujui.
4. `CourseAccessService::lessonIsReleasedTo()` menyembunyikan materi yang dibuat setelah `approved_at` dari siswa, baik di daftar materi maupun di endpoint streaming. Materi itu baru terbuka setelah admin menyetujui ulang. Instruktur pemilik dan admin tetap bisa melihatnya untuk review.
5. Menghapus materi atau bab tidak memicu review ulang karena tidak menambahkan konten baru.
6. Antarmuka: halaman edit instruktur memberi peringatan sebelum course terbit diubah, dan halaman review admin menandai materi yang "Baru sejak terakhir disetujui".

**Bukti.** Test #11 di `tests/security_suite.php` membuktikan course terbit yang diubah kembali ke antrean review. Skenario P7 di bagian 4 membuktikan siswa lama tetap melihat materi lama tetapi tidak melihat materi baru.

### SR-02: Cost bcrypt tidak seragam setelah migrasi

| | |
|---|---|
| **Severity** | Low |
| **Kategori** | Cryptographic Failures (konfigurasi hash), OWASP A02 |
| **Lokasi** | `src/Controllers/Auth/AuthController.php:193`, `src/Controllers/Auth/PasswordResetController.php:125` |
| **Status** | Diperbaiki |

**Masalah.** Skenario P8 (bagian 4) menemukan bahwa registrasi dan reset kata sandi di versi native memakai bcrypt cost 10. Akun admin dari seed memakai cost 12, sesuai keputusan desain awal. Celah ini tidak bisa dieksploitasi langsung, tetapi hash pengguna biasa menjadi sekitar empat kali lebih cepat ditebak secara offline jika database bocor.

**Perbaikan.** Kedua pemanggilan `password_hash` diubah ke `['cost' => 12]`. Suite `tests/security_suite.php` tetap lulus 14 dari 14 test, dan P8 yang dijalankan ulang melaporkan cost 12.

## 4. Verifikasi setelah migrasi ke PHP native

Suite resmi `tests/security_suite.php` lulus 14 dari 14 test. Karena suite itu menggabungkan beberapa kontrol ke dalam satu test, perilaku Jobdesk 1 yang tidak tercakup langsung diuji lagi dengan skrip uji terpisah yang memakai harness yang sama (SQLite in-memory, request disimulasikan melalui `Router::dispatch`). Skrip ini dijalankan sekali untuk verifikasi dan tidak disimpan di repo.

| # | Skenario | Hasil |
|---|---|---|
| P1 | Admin mengirim PATCH nonaktifkan ke admin lain mendapat 403; instruktur mengirim PATCH nonaktifkan ke siswa mendapat 403 dan siswa tetap aktif | Lulus |
| P2 | Lupa kata sandi untuk email terdaftar dan tidak terdaftar memberi status dan pesan yang sama; dengan header `Host: evil.example`, tautan di `mail.log` tetap berawalan `http://localhost:8000` | Lulus |
| P3 | Akun yang dinonaktifkan saat sedang login langsung diputus pada request berikutnya ke `/courses` (route tanpa middleware peran), dan event `auth.session_terminated_inactive` tercatat | Lulus |
| P4 | Setelah semua baris `sessions` pengguna dihapus (seperti saat reset kata sandi), request berikutnya membuat pengguna keluar | Lulus |
| P5 | Course `draft` tidak bisa di-approve; alasan penolakan 3 karakter ditolak dan status tidak berubah; alasan valid mengubah status ke `rejected` | Lulus |
| P6 | Login akun nonaktif ditolak; setelah 5 gagal dari IP A, kata sandi benar dari IP A tetap ditolak tetapi dari IP B berhasil; logout tanpa token CSRF mendapat 419 dan sesi tetap ada | Lulus |
| P7 | Course yang menunggu review ulang: siswa yang sudah membeli melihat materi lama tetapi tidak melihat materi baru; siswa lain mendapat 404 | Lulus |
| P8 | Cost bcrypt akun hasil registrasi | Awalnya cost 10; cost 12 setelah perbaikan SR-02 |

Kontrol yang tidak lagi relevan di versi native:

- `CsrfProtectionTest` di versi Laravel harus menyalakan ulang CSRF karena Laravel mematikannya saat test. Di versi native, router selalu memeriksa CSRF, termasuk saat test (test #2).
- Risiko `status` di `Course::$fillable` hilang karena tidak ada mass assignment.

## 5. Risiko sisa yang diterima

| ID | Risiko | Alasan diterima / mitigasi |
|---|---|---|
| RR-01 | Lockout login per pasangan (email, IP) tidak menahan brute force terdistribusi dari banyak IP ke satu akun. | Lockout per email saja memungkinkan penyerang mengunci akun korban dengan sengaja (account lockout DoS). Batas 20 percobaan per menit per IP dan aturan kata sandi kuat tetap berlaku. |
| RR-02 | Enumerasi akun lewat perbedaan waktu respons: login dengan email tak terdaftar lebih cepat (tanpa `password_verify`), dan lupa kata sandi untuk email terdaftar sedikit lebih lambat (token dibuat dan ditulis ke log). | Isi respons sudah identik. Perbaikan penuh butuh hash palsu; dicatat untuk pengembangan berikutnya. |
| RR-03 | CSP mengizinkan `script-src 'unsafe-inline'` (milik modul Security Headers, Jobdesk 4). | Semua output di modul ini di-escape, jadi tidak ada XSS yang diketahui. Tanpa `unsafe-inline`, CSP akan menjadi lapisan kedua jika XSS muncul. Direkomendasikan ke Jobdesk 4: pindahkan skrip inline ke file atau pakai nonce. |
| RR-04 | Selama menunggu review ulang, siswa lama melihat judul dan deskripsi versi baru. | Hanya teks metadata, tidak ada file baru yang terbuka. Konten berisiko (materi baru) tetap tersembunyi sampai disetujui. |
| RR-08 | Tidak ada batas waktu idle sesi yang ditegakkan aplikasi. | Cookie sesi hilang saat browser ditutup dan PHP membersihkan sesi lama lewat garbage collector. Direkomendasikan memeriksa `sessions.last_activity` di `Session::ensureActiveUser`. |
