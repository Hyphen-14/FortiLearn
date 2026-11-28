# Laporan Keamanan Perangkat Lunak: Jobdesk 1
## Security Lead, Auth & Admin Engine

> **Mata Kuliah:** COMP6695001 Secure Programming (AOL SOCS BINUS University)
> **Aplikasi:** FortiLearn (Secure E-Learning Web Application)
> **Cakupan bab:** Arsitektur Sistem, Threat Modeling, Sistem Autentikasi, Kontrol Akses Berbasis Peran (RBAC)
> **Versi kode:** branch `main`, commit `060130e` (stack native PHP 8.2, MySQL 8.0, Apache, Docker Compose)

---

## DAFTAR ISI
1. [Ringkasan & Ruang Lingkup](#1-ringkasan--ruang-lingkup)
2. [Arsitektur Sistem](#2-arsitektur-sistem)
3. [Threat Modeling](#3-threat-modeling)
4. [Sistem Autentikasi](#4-sistem-autentikasi)
5. [Kontrol Akses Berbasis Peran (RBAC) & Admin Engine](#5-kontrol-akses-berbasis-peran-rbac--admin-engine)
6. [Audit Trail](#6-audit-trail)
7. [Pembuktian Pengujian](#7-pembuktian-pengujian)
8. [Panduan Audit White-Box untuk Kelompok Penilai](#8-panduan-audit-white-box-untuk-kelompok-penilai)
9. [Keterbatasan yang Diketahui](#9-keterbatasan-yang-diketahui)

---

## 1. Ringkasan & Ruang Lingkup

Jobdesk 1 menyediakan fondasi yang dipakai semua modul lain: siapa pengguna yang sedang login, peran apa yang ia punya, dan jejak apa yang ditinggalkan setiap aksi sensitif. Aplikasi tidak memakai framework. Semua kontrol keamanan di bawah ini ditulis langsung dalam PHP native sesuai ketentuan stack mata kuliah (PHP, HTML, CSS, JS, MySQL, Apache, Docker).

| Komponen | File | Fungsi |
|---|---|---|
| Autentikasi | `src/Controllers/Auth/AuthController.php` | Register, login (portal siswa dan instruktur), logout, lockout brute force |
| Lupa & reset kata sandi | `src/Controllers/Auth/PasswordResetController.php` | Tautan reset, token sekali pakai, pemutusan sesi |
| Sesi | `src/Core/Session.php` | Cookie sesi, rotasi ID, registri sesi di database, pemutusan sesi akun nonaktif |
| CSRF | `src/Core/Csrf.php` | Token per sesi, dicek untuk semua request yang mengubah data |
| Rate limit | `src/Core/RateLimiter.php`, tabel `rate_limits` | Lockout login dan throttle per route |
| Router & middleware | `src/Core/Router.php`, `src/routes.php` | Urutan pemeriksaan: akun aktif, CSRF, `guest`, `auth`, `role:*`, `throttle:*` |
| RBAC per objek | `src/Core/Gate.php`, `src/Policies/UserPolicy.php`, `src/Policies/CoursePolicy.php` | Pembatasan per peran dan per objek |
| Admin engine | `src/Controllers/Admin/*` | Ringkasan, kelola pengguna, moderasi course, audit log |
| Akses course saat review ulang | `src/Services/CourseAccessService.php` | Temuan SR-01: course terbit yang diubah kembali ke antrean review |
| Audit trail | `src/Core/Audit.php`, tabel `audit_logs` | Pencatatan event keamanan |

Hasil self-review modul ini (metode, temuan SR-01, verifikasi setelah migrasi stack, dan risiko sisa) ada di [`JOBDESK_1_SELF_REVIEW.md`](JOBDESK_1_SELF_REVIEW.md).

---

## 2. Arsitektur Sistem

### 2.1 Teknologi

| Lapisan | Teknologi | Catatan keamanan |
|---|---|---|
| Bahasa | PHP 8.2 native (`declare(strict_types=1)`) | Tanpa framework; autoloader PSR-4 sendiri di `src/Core/Autoloader.php` |
| Database | MySQL 8.0 (container `db`), SQLite in-memory untuk test | Semua query lewat PDO prepared statement, `ATTR_EMULATE_PREPARES = false` (`src/Core/Database.php`) |
| Web server | Apache 2 (image `php:8.2-apache`) | Document root hanya `public/`; folder `storage/` dan file berawalan titik ditolak (`docker/apache/000-default.conf`) |
| Tampilan | Template PHP di `views/`, Tailwind lewat CDN | Semua data dicetak lewat `e()` (`htmlspecialchars` dengan `ENT_QUOTES`, `src/helpers.php:13`) |
| Konfigurasi PHP | `docker/php/security.ini` | `display_errors = Off`, `expose_php = Off`, `session.use_strict_mode = 1` |
| Email | Ditulis ke file | Tautan reset ditulis ke `storage/logs/mail.log`, cukup untuk lingkungan uji |
| Deploy | `Dockerfile` + `docker-compose.yml` | Skema dan akun admin dibuat oleh `database/seed.php` saat container start |
| CI | GitHub Actions `.github/workflows/security-tests.yml` | `php -l` untuk semua file, lalu `php tests/security_suite.php` pada push dan PR ke `main` |

### 2.2 Alur request dan lapisan pertahanan

Satu pintu masuk: `public/index.php` memanggil `Router::dispatch()`. Setiap request melewati lapisan berikut secara berurutan. Jika satu lapisan menolak, lapisan berikutnya tidak pernah dijalankan.

```mermaid
flowchart LR
    B[Browser] --> IDX[public/index.php]
    IDX --> SES[Session::start<br/>cookie HttpOnly, SameSite=Lax]
    SES --> ACT[Session::ensureActiveUser<br/>putus sesi dicabut atau akun nonaktif]
    ACT --> CSRF[Csrf::verify<br/>POST, PUT, PATCH, DELETE]
    CSRF --> MW[Middleware route<br/>guest, auth, role:*, throttle:*]
    MW --> C[Controller<br/>validasi input]
    C --> G[Gate / Policy<br/>cek per objek]
    G --> DB[(PDO prepared<br/>statement)]
    C --> A[Audit::record]
    C --> SH[SecurityHeaders::apply<br/>CSP, X-Frame-Options, nosniff]
```

| Lapisan | Lokasi | Yang dicegah |
|---|---|---|
| Cookie sesi | `src/Core/Session.php:25` | Pencurian cookie lewat JavaScript, pengiriman cookie pada POST lintas situs |
| Akun aktif dan sesi dicabut | `src/Core/Router.php:124`, `src/Core/Session.php:228` | Akun yang diblokir atau sudah reset kata sandi tetap memakai sesi lama |
| CSRF | `src/Core/Router.php:145`, `src/Core/Csrf.php:34` | Cross-Site Request Forgery |
| Peran & throttle | `src/Core/Router.php:216`, `src/Core/Router.php:237` | Akses lintas peran, brute force, spam form |
| Validasi | Di setiap controller | Input di luar format, panjang berlebih, nilai filter di luar daftar |
| Policy | `src/Core/Gate.php:13` | IDOR dan aksi pada objek yang bukan haknya |
| Audit | `src/Core/Audit.php:9` | Serangan yang tidak meninggalkan jejak |
| Security headers | `src/Core/SecurityHeaders.php` (Jobdesk 4) | Clickjacking, MIME sniffing, sebagian XSS |

### 2.3 Model data yang dikelola Jobdesk 1

Skema lengkap ada di `database/schema.sql`.

| Tabel / kolom | Isi | Aturan keamanan |
|---|---|---|
| `users.password` | Hash bcrypt | `password_hash()` dan `password_verify()`; plaintext tidak pernah disimpan atau dicatat |
| `users.role` | `ENUM('student','instructor','admin')` | Ditentukan oleh route pendaftaran, tidak pernah dibaca dari body request |
| `users.balance` | Saldo dompet | Nilai awal ditetapkan server (Jobdesk 3 mengelola lewat transaksi terkunci) |
| `users.is_active` | Status akun | Hanya diubah oleh admin lewat `UserPolicy` |
| `users.remember_token` | Token acak | Dirotasi saat reset kata sandi dan penonaktifan |
| `sessions` | Registri sesi: ID, `user_id`, IP, user agent, aktivitas terakhir | Baris dihapus per pengguna saat reset atau penonaktifan; sesi tanpa baris diputus |
| `password_reset_tokens` | Hash SHA-256 token reset | Kedaluwarsa 30 menit, dihapus setelah dipakai |
| `rate_limits` | Hash SHA-256 kunci, jumlah percobaan, waktu reset | Email dan IP tidak tersimpan mentah |
| `audit_logs` | `event_type`, `user_id`, `ip_address`, `user_agent`, `payload` JSON | Hanya dibaca admin; tidak pernah berisi kata sandi atau token |
| `courses.rejection_reason`, `reviewed_by`, `reviewed_at`, `approved_at` | Data moderasi | Hanya ditulis oleh controller admin dan `CourseAccessService::flagForReReview` |

---

## 3. Threat Modeling

### 3.1 Diagram aliran data dan batas kepercayaan

```mermaid
flowchart LR
    subgraph Untrusted[Zona tidak tepercaya]
        U[Pengguna / penyerang<br/>browser, Burp Suite]
    end
    subgraph App[Container app: Apache + PHP]
        MW[Router, sesi, CSRF,<br/>middleware, Gate]
        AUTH[Auth & reset kata sandi]
        ADM[Admin engine]
        AUD[Audit]
        LOG[[storage/logs/mail.log<br/>tautan reset]]
    end
    subgraph Data[Container db: MySQL 8.0]
        DB[(users, sessions,<br/>password_reset_tokens,<br/>rate_limits, courses,<br/>audit_logs)]
    end
    U -- "form login / register / reset<br/>(HTTP, cookie FORTILEARN_SESSID)" --> MW
    MW --> AUTH
    MW --> ADM
    AUTH --> DB
    AUTH --> LOG
    ADM --> DB
    AUTH --> AUD
    ADM --> AUD
    AUD --> DB
```

Semua data yang melintasi batas dari zona tidak tepercaya ke server diperlakukan sebagai input berbahaya: email, kata sandi, token reset, parameter filter admin, alasan penolakan, header `Host`, dan cookie. Database hanya bisa dijangkau dari jaringan internal Docker `fortilearn_net`.

### 3.2 Analisis STRIDE

| # | Kategori | Ancaman | Dampak | Mitigasi | Bukti |
|---|---|---|---|---|---|
| T1 | Spoofing | Brute force kata sandi satu akun | Akun diambil alih | Lockout 5 gagal per (email, IP) selama 60 detik, dicek sebelum kata sandi | `AuthController.php:65`, test #5 |
| T2 | Spoofing | Credential stuffing ke banyak email dari satu IP | Banyak akun diambil alih | Throttle 20 request login per menit per IP | `src/routes.php:41` |
| T3 | Spoofing | Kata sandi lemah | Mudah ditebak | Minimal 8 karakter, huruf besar dan kecil, angka, simbol; maksimal 72 byte | `Validator.php:9` |
| T4 | Spoofing | Session fixation | Penyerang memakai ID sesi yang ia tanam | `session_regenerate_id(true)` saat login dan register; `session.use_strict_mode = 1` | `Session.php:58`, `Session.php:154` |
| T5 | Spoofing | Pencurian cookie sesi | Sesi dibajak | Cookie HttpOnly, SameSite=Lax, `Secure` otomatis saat HTTPS | `Session.php:25` |
| T6 | Spoofing | Password-reset poisoning lewat header `Host` | Tautan reset korban mengarah ke domain penyerang | Tautan dibangun dari `APP_URL`, bukan dari header `Host` | `PasswordResetController.php:51` |
| T7 | Spoofing | Menebak atau memakai ulang token reset | Kata sandi korban diganti | Token 256 bit dari `random_bytes`, disimpan sebagai hash SHA-256, dibandingkan dengan `hash_equals`, berlaku 30 menit, sekali pakai, endpoint di-throttle | `PasswordResetController.php:41`, `:114`, test #13 |
| T8 | Tampering | Menyisipkan `role=admin` atau `balance` saat register | Eskalasi hak, saldo palsu | `INSERT` memakai kolom eksplisit; peran dari route, saldo dari server | `AuthController.php:196`, test #3 |
| T9 | Tampering | CSRF pada aksi admin (nonaktifkan user, terbitkan course) | Admin dipaksa melakukan aksi | Token CSRF 256 bit per sesi, dicek dengan `hash_equals` sebelum middleware; aksi memakai PATCH | `Csrf.php:47`, test #2 |
| T10 | Tampering | SQL injection di pencarian pengguna | Bocornya data atau bypass filter | Prepared statement; wildcard `%` dan `_` di-escape dengan `ESCAPE '!'`; filter lain dibatasi daftar nilai | `UserController.php:45`, test #12 |
| T11 | Tampering | Instruktur mengubah course setelah disetujui | Konten tanpa review tampil di katalog | Course kembali ke antrean review; materi baru disembunyikan dari siswa sampai disetujui ulang | `CourseAccessService.php:67`, test #11 |
| T12 | Repudiation | Penyerang menyangkal percobaan login atau aksi admin | Tidak ada bukti forensik | Event auth dan admin dicatat di `audit_logs` beserta IP dan user agent | Bagian 6 |
| T13 | Info Disclosure | Enumerasi akun dari pesan login atau lupa kata sandi | Daftar email valid untuk serangan lanjutan | Pesan identik untuk email terdaftar dan tidak | `PasswordResetController.php:19` |
| T14 | Info Disclosure | Kata sandi atau token masuk ke log | Kebocoran kredensial | Audit hanya menyimpan email dan hasil; `flashInput` membuang `password` | `Session.php:138` |
| T15 | Info Disclosure | XSS tersimpan lewat judul course atau alasan penolakan | Script berjalan di sesi admin | Semua output template lewat `e()` | `helpers.php:13`, test #12 |
| T16 | Denial of Service | Penyerang sengaja mengunci akun korban | Korban tidak bisa login | Kunci per (email, IP), bukan per email saja | Keterbatasan RR-01 |
| T17 | Elevation | Student atau instruktur membuka halaman admin | Kontrol penuh aplikasi | `role:admin` di semua route `/admin/*`, Gate di setiap aksi tulis | `src/routes.php:71`, test #11 |
| T18 | Elevation | Admin (atau sesi admin yang dicuri) menonaktifkan admin lain | Tim tidak bisa merespons insiden | `UserPolicy::changeStatus` menolak target admin dan diri sendiri | `UserPolicy.php:9`, test #11 |
| T19 | Elevation | Akun yang diblokir tetap memakai sesi lama | Pemblokiran tidak efektif | Baris `sessions` dihapus; setiap request memeriksa registri sesi dan `is_active` | `Session.php:228`, `UserController.php:86` |
| T20 | Elevation | Instruktur menerbitkan course sendiri | Lewat moderasi | Hanya admin (`CoursePolicy::moderate`) yang mengubah status ke `published` | `CoursePolicy.php:40`, `CourseModerationController.php:101` |

Kolom "Bukti" merujuk ke `src/` dan ke nomor test di Bagian 7.

---

## 4. Sistem Autentikasi

### 4.1 Registrasi

Ada dua pintu pendaftaran: `/register` untuk siswa dan `/register/instructor` untuk instruktur. Peran ditentukan oleh route, bukan oleh isi form.

1. Input divalidasi di `AuthController::createAccount()`: nama wajib dan maksimal 255 karakter, email valid dan unik (dibandingkan tanpa membedakan huruf besar kecil), konfirmasi kata sandi cocok, dan kata sandi lolos `Validator::validatePasswordStrength()`.
2. Akun disimpan dengan `INSERT` yang menyebut kolom satu per satu. Field `role`, `balance`, atau `is_active` yang disisipkan ke body request tidak pernah dibaca.
3. Kata sandi di-hash dengan `password_hash(..., PASSWORD_BCRYPT, ['cost' => 12])`.
4. Pengguna langsung login, ID sesi diganti, event `auth.register` dicatat.
5. Endpoint dibatasi 5 request per menit per IP (siswa) dan 6 per menit (instruktur).

Batas 72 byte ada karena bcrypt hanya membaca 72 byte pertama. Tanpa batas ini, dua kata sandi panjang yang berbeda di belakang bisa dianggap sama. Batas dihitung dengan `strlen` (byte), bukan jumlah karakter.

### 4.2 Login dan perlindungan brute force

```php
// src/Controllers/Auth/AuthController.php
$throttleKey = $this->loginThrottleKey($email, $request->ip()); // 'login:' . lower(email) . '|' . ip

if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {          // 5
    $seconds = RateLimiter::availableIn($throttleKey);
    Audit::record('auth.lockout', $request, ['email' => $email, 'retry_after' => $seconds]);
    return Response::redirect($backUrl)->withErrors([...]);
}

$user = Database::fetchOne('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);

if ($user === null || ! password_verify($password, (string) $user['password'])) {
    RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);                           // 60 detik
    Audit::record('auth.login_failed', $request, ['email' => $email]);
    return Response::redirect($backUrl)->withErrors(['email' => 'Kombinasi email atau password tidak sesuai.']);
}
// ... cek portal (siswa / instruktur) dan is_active ...
RateLimiter::clear($throttleKey);
Session::login((int) $user['id'], $request);   // session_regenerate_id(true) + rotasi token CSRF
```

Keputusan desain:

- **Kunci dicek sebelum kata sandi.** Saat terkunci, kata sandi yang benar pun ditolak. Penyerang tidak bisa memakai respons untuk tahu apakah tebakannya tepat.
- **Kunci per (email, IP), bukan per email saja.** Kunci per email memungkinkan siapa pun mengunci akun korban dengan sengaja. Serangan ke banyak email dari satu IP ditahan oleh batas kedua, 20 request per menit per IP di route `/login` dan `/instructor/login`.
- **Email dinormalisasi ke huruf kecil** sebelum menjadi kunci, sehingga `VICTIM@` dan `victim@` dihitung sama. Kunci disimpan sebagai hash SHA-256 di tabel `rate_limits`.
- **Pesan gagal selalu sama** untuk email yang tidak terdaftar dan kata sandi yang salah. Login akun non-instruktur di portal instruktur juga dihitung sebagai kegagalan dengan pesan yang sama.
- **IP diambil dari `REMOTE_ADDR`** (`Request.php:140`), bukan dari header `X-Forwarded-For` yang bisa dipalsukan.

### 4.3 Manajemen sesi

Sesi memakai mekanisme bawaan PHP dengan pengaturan berikut (`src/Core/Session.php:25` dan `docker/php/security.ini`):

| Pengaturan | Nilai | Alasan |
|---|---|---|
| Nama cookie | `FORTILEARN_SESSID` | Tidak mengumumkan teknologi server (`PHPSESSID`) |
| `httponly` | `true` | Cookie sesi tidak bisa dibaca JavaScript |
| `samesite` | `Lax` | Cookie tidak ikut pada POST lintas situs |
| `secure` | Otomatis `true` saat request lewat HTTPS | Cookie tidak terkirim lewat HTTP biasa di produksi |
| `lifetime` | `0` | Cookie hilang saat browser ditutup |
| `session.use_strict_mode` | `1` | PHP menolak ID sesi yang tidak pernah ia buat (anti session fixation) |
| `session.use_only_cookies` | `1` | ID sesi tidak diterima dari URL |

Selain sesi PHP, setiap sesi yang login dicatat di tabel `sessions` (`Session::syncDbSession`). Di awal setiap request, `Session::ensureActiveUser()` memeriksa dua hal: baris sesi masih ada, dan akun masih aktif. Jika salah satunya gagal, sesi langsung diakhiri. Dengan cara ini admin dan alur reset kata sandi bisa mencabut semua sesi seorang pengguna cukup dengan menghapus baris `sessions` miliknya.

Logout (`POST /logout`, butuh token CSRF) memanggil `Session::invalidate()`: baris `sessions` dihapus, `$_SESSION` dikosongkan, ID sesi diganti, dan token CSRF dirotasi.

### 4.4 Lupa dan reset kata sandi

```mermaid
sequenceDiagram
    participant U as Pengguna
    participant A as FortiLearn
    participant D as MySQL
    U->>A: POST /forgot-password (email)
    A->>D: hapus token lama, simpan SHA-256(token acak 256 bit)
    A-->>U: pesan generik yang sama untuk semua email
    Note over A: tautan = APP_URL + /reset-password/{token}?email=...<br/>ditulis ke storage/logs/mail.log
    U->>A: POST /reset-password (token, email, kata sandi baru)
    A->>D: cek umur token (30 menit) dan hash_equals
    A->>D: simpan hash kata sandi baru, rotasi remember token,<br/>hapus token, hapus semua baris sessions pengguna
    A-->>U: redirect ke login (tidak otomatis masuk)
```

| Kontrol | Implementasi |
|---|---|
| Anti enumerasi | `GENERIC_SENT_STATUS` (`PasswordResetController.php:19`) dipakai untuk semua email; hasil sebenarnya hanya di audit log |
| Anti reset-link poisoning | Tautan dibangun dari `APP_URL` (`PasswordResetController.php:51`), bukan dari header `Host` |
| Token | `bin2hex(random_bytes(32))`; database hanya menyimpan hash SHA-256; dibandingkan dengan `hash_equals` |
| Umur dan pemakaian token | `TOKEN_TTL_SECONDS = 1800`; token dihapus setelah berhasil dan saat kedaluwarsa |
| Kebijakan kata sandi | Aturan yang sama dengan registrasi (`Validator::validatePasswordStrength`) |
| Pemutusan sesi | Remember token dirotasi dan `Session::revokeUserSessions()` menghapus semua sesi pengguna (`PasswordResetController.php:134`) |
| Rate limit | 5 request per menit per IP untuk kedua endpoint |
| Lokasi log tautan | `storage/logs/mail.log`, ditolak oleh Apache (`<Directory /var/www/html/storage> Require all denied`) |

### 4.5 Akun nonaktif

Pemblokiran harus berlaku seketika. Tiga mekanisme bekerja bersama:

1. Saat admin menonaktifkan akun (`UserController::deactivate`), remember token dirotasi dan semua baris `sessions` pengguna dihapus.
2. `Session::ensureActiveUser()` dipanggil oleh router sebelum route apa pun dicocokkan (`Router.php:124`), jadi berlaku di **semua** halaman, termasuk katalog, dompet, dan checkout. Event `auth.session_terminated_inactive` dicatat.
3. Middleware `role:*` memeriksa `is_active` sekali lagi sebelum peran (`Router.php:216`), dan login akun nonaktif ditolak setelah kredensial dicek, dicatat sebagai `auth.login_blocked_inactive`.

---

## 5. Kontrol Akses Berbasis Peran (RBAC) & Admin Engine

### 5.1 Peran dan hak akses

| Fitur | Tamu | Student | Instruktur | Admin |
|---|---|---|---|---|
| Katalog course terbit | Ya | Ya | Ya | Ya |
| Dompet, checkout, transaksi, ulasan | Tidak | Ya (milik sendiri) | Tidak | Tidak |
| Studio instruktur | Tidak | Tidak | Ya (course sendiri) | Tidak |
| Ringkasan admin, kelola pengguna, moderasi, audit log | Tidak | Tidak | Tidak | Ya |
| Menonaktifkan akun | Tidak | Tidak | Tidak | Ya, kecuali diri sendiri dan admin lain |
| Menerbitkan atau menolak course | Tidak | Tidak | Tidak | Ya |

### 5.2 Dua lapis pemeriksaan

**Lapis 1, peran (route):** semua route `/admin/*` didaftarkan dengan middleware `['auth', 'role:admin']` (`src/routes.php:71` sampai `:81`). Router membandingkan peran dengan `in_array(..., true)` (perbandingan ketat, `Router.php:228`), menolak dengan 403, dan mencatat `access.role_denied`.

**Lapis 2, objek (Gate dan Policy):** setiap aksi tulis memanggil `Gate::authorize()` lagi di controller, jadi kesalahan konfigurasi route di masa depan tidak langsung membuka celah. Ability yang tidak dikenal selalu ditolak (`default => false` di `Gate.php`).

```php
// src/Policies/UserPolicy.php
public static function changeStatus(array $actor, array $target): bool
{
    if (($actor['role'] ?? '') !== 'admin') {
        return false;
    }
    if ((int) $actor['id'] === (int) $target['id']) {
        return false;                                  // admin tidak bisa mengunci dirinya sendiri
    }
    return ($target['role'] ?? '') !== 'admin';        // sesi admin yang dicuri tidak bisa melumpuhkan admin lain
}

// src/Policies/CoursePolicy.php
public static function moderate(array $user): bool
{
    return ($user['role'] ?? '') === 'admin';
}
```

Policy tidak memeriksa `is_active` lagi karena akun nonaktif sudah diputus sesinya oleh `Session::ensureActiveUser()` sebelum request mencapai controller.

Peran pengguna sengaja **tidak bisa diubah** dari aplikasi. Tidak ada endpoint ganti peran, jadi tidak ada permukaan serangan eskalasi hak dari antarmuka admin. Akun admin hanya dibuat oleh `database/seed.php` dengan kata sandi dari `ADMIN_SEED_PASSWORD` (atau acak 32 karakter jika kosong).

### 5.3 Moderasi course

```mermaid
stateDiagram-v2
    [*] --> draft: instruktur membuat course
    draft --> pending_approval: instruktur mengajukan
    rejected --> pending_approval: instruktur mengajukan ulang
    pending_approval --> published: admin menerbitkan
    pending_approval --> rejected: admin menolak (alasan 5-500 karakter)
    published --> pending_approval: instruktur mengubah konten (SR-01)
```

Perubahan status oleh admin dijalankan sebagai satu pernyataan SQL bersyarat:

```php
// src/Controllers/Admin/CourseModerationController.php
$updated = Database::execute(
    "UPDATE courses
     SET status = 'published', rejection_reason = NULL, reviewed_by = ?, reviewed_at = ?, approved_at = ?, updated_at = ?
     WHERE id = ? AND status = 'pending_approval'",          // cek dan tulis dalam satu UPDATE atomik
    [$adminId, $now, $now, $now, (int) $course['id']]
);

if ($updated === 0) {
    return Response::redirect(...)->withFlash('error', 'Course ini tidak sedang menunggu review, jadi tidak bisa diproses.');
}
```

Karena pengecekan dan penulisan terjadi dalam satu pernyataan, dua admin yang menekan tombol bersamaan (atau klik ganda) tidak bisa memproses course yang sama dua kali. Penolakan memakai pola yang sama dengan alasan wajib 5 sampai 500 karakter.

**Review ulang setelah terbit.** Self-review menemukan bahwa course yang sudah disetujui masih bisa diubah instruktur tanpa review (SR-01). Sekarang `CourseAccessService::flagForReReview()` dipanggil sebelum setiap perubahan konten (metadata, materi baru, bab baru, ganti nama bab). Course `published` kembali ke `pending_approval`. Siswa yang sudah membayar tetap bisa membuka materi yang pernah disetujui (`isAccessibleBy`), tetapi materi yang dibuat setelah `approved_at` disembunyikan sampai admin menyetujui ulang (`lessonIsReleasedTo`). Pemeriksaan ini dipakai di halaman course, daftar Kursus Saya, streaming materi, dan thumbnail. Detail lengkap di [`JOBDESK_1_SELF_REVIEW.md`](JOBDESK_1_SELF_REVIEW.md).

### 5.4 Keamanan halaman admin

| Halaman | Input | Kontrol |
|---|---|---|
| Kelola pengguna | `q`, `role`, `state` | `q` maksimal 100 karakter, dicari dengan prepared statement dan wildcard di-escape; `role` dan `state` harus ada di daftar nilai tetap |
| Moderasi course | `status`, `reason` | `status` harus kunci `CourseModerationController::STATUSES`; `reason` wajib 5 sampai 500 karakter dan selalu dicetak lewat `e()` |
| Audit log | `event`, `security` | `event` hanya menerima jenis event yang benar-benar ada di tabel (`AuditLogController.php:24`); `security` boolean |
| Paginasi | `page` | Di-cast ke integer; `LIMIT` dan `OFFSET` disusun dari integer, bukan string input |
| Semua aksi tulis | Form PATCH (`_method`) | Token CSRF, Gate, audit; request dengan metode lain ke URL aksi ditolak 405 |

---

## 6. Audit Trail

`Audit::record()` (`src/Core/Audit.php:9`) menulis satu baris ke `audit_logs` berisi jenis event, pelaku, IP, user agent (maksimal 500 karakter), dan payload JSON. Parameter `$userId` opsional dipakai untuk event yang terjadi sebelum pengguna login, misalnya reset kata sandi. Kegagalan menulis audit tidak menggagalkan request.

| Event | Kapan | Payload |
|---|---|---|
| `auth.login_success` | Login berhasil | (kosong) |
| `auth.login_failed` | Kredensial salah atau salah portal | email yang diketik |
| `auth.lockout` | Percobaan saat terkunci | email, sisa detik |
| `auth.login_blocked_inactive` | Login akun nonaktif | (kosong) |
| `auth.session_terminated_inactive` | Sesi akun nonaktif diputus | (kosong) |
| `auth.logout`, `auth.register` | Logout, registrasi | peran (registrasi) |
| `auth.password_reset_requested` / `_completed` / `_failed` | Alur reset | email, hasil |
| `access.role_denied` | 403 karena peran | peran yang dibutuhkan, peran pengguna, path |
| `security.csrf_rejected` | Token CSRF tidak valid | path, metode |
| `admin.user_deactivated` / `admin.user_activated` | Aksi admin | id dan email target |
| `admin.course_approved` / `admin.course_rejected` | Moderasi | id course, judul, alasan |
| `course.resubmitted_after_edit` | Course terbit diubah instruktur | id course, jenis perubahan |

Kata sandi dan token reset tidak pernah masuk payload. Halaman Audit Log hanya bisa dibaca admin, payload dicetak lewat `e()`, dan tidak ada aksi ubah atau hapus. Ringkasan Admin menghitung event keamanan 24 jam terakhir dari daftar `DashboardController::SECURITY_EVENTS`.

---

## 7. Pembuktian Pengujian

Test dijalankan tanpa framework dengan `php tests/security_suite.php`. Suite memakai SQLite in-memory dan mensimulasikan request HTTP lengkap melalui `Router::dispatch()`, termasuk CSRF, middleware, dan sesi. CI menjalankan suite yang sama pada setiap push dan PR ke `main`.

Hasil pada commit `060130e`: **14 passed, 0 failed (80 assertions)**.

| # | Test | Ancaman Jobdesk 1 yang dibuktikan |
|---|---|---|
| 2 | CSRF protection blocks state-changing POST/PATCH/DELETE requests without valid token (HTTP 419) | T9 |
| 3 | Student registration grants Rp 200.000 welcome balance and ignores injected role/balance | T8 |
| 4 | Separate instructor registration & portal isolation enforced | T1 (pesan gagal seragam antar portal) |
| 5 | Brute-force protection locks out (email, IP) after 5 failed login attempts | T1 |
| 6 | Quick demo auto-fill credentials are completely absent on login portals | Tidak ada kredensial bawaan di halaman login |
| 11 | Admin RBAC, immediate session revocation on deactivation, and automatic course re-moderation after edit | T11, T17, T18 |
| 12 | SQL injection payloads treated literally and XSS payloads escaped across catalog & admin views | T10, T15 |
| 13 | Password reset uses hashed single-use token, blocks replay, and revokes active sessions | T7, T19 |
| 14 | All 26 Student, Auth, Instructor, and Admin views render cleanly with HTTP 200 and zero PHP warnings | Halaman auth dan admin tanpa error PHP |

Test #1 dan #7 sampai #10 menguji modul Jobdesk 2, 3, dan 4.

**Verifikasi tambahan setelah migrasi stack.** Karena seluruh kode ditulis ulang dari Laravel ke PHP native, perilaku Jobdesk 1 yang tidak tercakup suite di atas diuji ulang dengan skrip uji terpisah memakai harness yang sama. Kedelapan skenario lulus. Daftar dan hasilnya ada di `JOBDESK_1_SELF_REVIEW.md` bagian 4.

---

## 8. Panduan Audit White-Box untuk Kelompok Penilai

Jalankan aplikasi dengan `docker compose up -d --build`, lalu buka `http://localhost:8000`. Isi `ADMIN_SEED_PASSWORD` di `.env` sebelum container pertama kali dibuat untuk bisa login sebagai `admin@fortilearn.local`.

| Yang ingin diuji | Di mana melihat | Cara menguji |
|---|---|---|
| Brute force login | `AuthController::authenticate()` | Kirim 6 login salah untuk satu email; percobaan ke-6 dengan kata sandi benar tetap ditolak |
| Eskalasi peran saat register | `AuthController::createAccount()` | Tambahkan `role=admin&balance=9999999` di body POST `/register` dengan Burp |
| Reset-link poisoning | `PasswordResetController::sendResetLink()` | Kirim POST `/forgot-password` dengan header `Host: evil.test`, lalu lihat `storage/logs/mail.log` di container |
| Enumerasi akun | `PasswordResetController::sendResetLink()` | Bandingkan respons untuk email terdaftar dan tidak terdaftar |
| Akses admin oleh non-admin | `src/routes.php` baris 71-81, `Router::runMiddlewares()` | Login sebagai student, buka setiap URL `/admin/*` dan kirim PATCH ke aksi admin |
| Menonaktifkan admin lain | `UserPolicy::changeStatus()` | Sebagai admin, kirim PATCH `/admin/users/{id_admin_lain}/deactivate` |
| SQL injection di pencarian | `Admin\UserController::index()` | Isi `q` dengan `%' OR 1=1 -- ` atau `%` |
| Race condition moderasi | `CourseModerationController::approve()` / `reject()` | Kirim approve dan reject bersamaan untuk course yang sama |
| Bypass moderasi | `CourseAccessService::flagForReReview()` | Ubah course yang sudah terbit sebagai instruktur, lalu cek katalog |
| Sesi akun yang diblokir | `Session::ensureActiveUser()` | Nonaktifkan akun yang sedang login, lalu buka halaman apa pun dari sesi itu |
| CSRF | `Csrf::verify()` | Kirim POST `/logout` atau PATCH aksi admin tanpa `_token` |

---

## 9. Keterbatasan yang Diketahui

| ID | Keterbatasan | Alasan / rencana |
|---|---|---|
| RR-01 | Lockout per (email, IP) tidak menahan brute force terdistribusi dari banyak IP ke satu akun | Lockout per email membuka account-lockout DoS. Langkah lanjutan: CAPTCHA atau MFA setelah beberapa kegagalan |
| RR-02 | Enumerasi akun lewat perbedaan waktu respons | Isi respons sudah identik. Login email tak terdaftar melewati `password_verify`, dan lupa kata sandi untuk email terdaftar menulis log tautan. Perbaikan penuh butuh hash palsu |
| RR-03 | CSP masih `script-src 'unsafe-inline'` (Jobdesk 4) | Direkomendasikan memindahkan skrip inline ke file atau memakai nonce |
| RR-04 | Selama menunggu review ulang, siswa lama melihat judul dan deskripsi versi baru | Hanya metadata teks; materi baru tetap tersembunyi |
| RR-05 | Tidak ada verifikasi email dan MFA | Di luar cakupan tugas |
| RR-06 | Suite otomatis berjalan di SQLite, bukan MySQL | Semua query memakai sintaks yang didukung keduanya (`ESCAPE '!'`, `LOWER()`, prepared statement). Aplikasi di Docker memakai MySQL 8.0 |
| RR-08 | Tidak ada batas waktu idle sesi yang ditegakkan aplikasi | Cookie sesi hilang saat browser ditutup, dan PHP membersihkan file sesi lewat garbage collector (`session.gc_maxlifetime`, bawaan 1440 detik). Direkomendasikan memeriksa `sessions.last_activity` di `ensureActiveUser` |

Catatan dari laporan versi Laravel: risiko `status` di `Course::$fillable` sudah tidak ada. Versi native tidak memakai mass assignment; setiap `INSERT` dan `UPDATE` menyebut kolomnya satu per satu.

RR-07 sudah diperbaiki. Registrasi (`AuthController.php:193`) dan reset kata sandi (`PasswordResetController.php:125`) sebelumnya memakai bcrypt cost 10. Sekarang keduanya memakai cost 12, sama dengan akun admin dari seed.

### Tangkapan layar yang perlu ditambahkan ke Application Report

Laporan ini memuat potongan kode. Tangkapan layar berikut diambil dari aplikasi yang berjalan di Docker saat menyusun laporan akhir:

1. Halaman login dengan pesan lockout ("Terlalu banyak percobaan login").
2. Halaman lupa kata sandi dengan pesan generik, dan baris tautan di `storage/logs/mail.log` yang berawalan `APP_URL` walau request memakai `Host` palsu.
3. Halaman 403 saat student membuka `/admin/dashboard`.
4. Ringkasan Admin dengan antrean review dan event keamanan.
5. Kelola Pengguna setelah menonaktifkan akun, dan halaman login akun tersebut.
6. Halaman review course dengan label "Baru sejak terakhir disetujui".
7. Audit Log dengan filter "Hanya event keamanan".
8. Output `php tests/security_suite.php` (14 passed).
