<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Audit;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class AuthController
{
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 60;

    public function showLogin(Request $request): Response
    {
        return View::render('auth.login');
    }

    public function showInstructorLogin(Request $request): Response
    {
        return View::render('auth.instructor-login');
    }

    public function login(Request $request): Response
    {
        return $this->authenticate($request, 'student');
    }

    public function loginInstructor(Request $request): Response
    {
        return $this->authenticate($request, 'instructor');
    }

    private function authenticate(Request $request, string $portal): Response
    {
        $email = trim((string) $request->post('email', ''));
        $password = (string) $request->post('password', '');

        $errors = [];
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format alamat email tidak valid.';
        }
        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi.';
        }

        $backUrl = $portal === 'instructor' ? Router::route('instructor.login') : Router::route('login');

        if (! empty($errors)) {
            return Response::redirect($backUrl)
                ->withErrors($errors)
                ->withInput(['email' => $email]);
        }

        $throttleKey = $this->loginThrottleKey($email, $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            Audit::record('auth.lockout', $request, ['email' => $email, 'retry_after' => $seconds]);

            return Response::redirect($backUrl)
                ->withErrors(['email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik."])
                ->withInput(['email' => $email]);
        }

        $user = Database::fetchOne('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);

        if ($user === null || ! password_verify($password, (string) $user['password'])) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);
            Audit::record('auth.login_failed', $request, ['email' => $email]);

            return Response::redirect($backUrl)
                ->withErrors(['email' => 'Kombinasi email atau password tidak sesuai.'])
                ->withInput(['email' => $email]);
        }

        $role = (string) ($user['role'] ?? 'student');

        if ($portal === 'instructor' && $role !== 'instructor') {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);
            Audit::record('auth.login_failed', $request, ['email' => $email]);

            return Response::redirect($backUrl)
                ->withErrors(['email' => 'Kombinasi email atau password tidak sesuai.'])
                ->withInput(['email' => $email]);
        }

        if ($portal === 'student' && $role === 'instructor') {
            return Response::redirect($backUrl)
                ->withErrors(['email' => 'Akun instruktur masuk melalui halaman Login Instruktur.'])
                ->withInput(['email' => $email]);
        }

        if (! (bool) $user['is_active']) {
            Audit::record('auth.login_blocked_inactive', $request, [], (int) $user['id']);

            return Response::redirect($backUrl)
                ->withErrors(['email' => 'Akun dinonaktifkan oleh administrator.'])
                ->withInput(['email' => $email]);
        }

        RateLimiter::clear($throttleKey);
        Session::login((int) $user['id'], $request);
        Audit::record('auth.login_success', $request, [], (int) $user['id']);

        $defaultHome = match ($role) {
            'admin' => Router::route('admin.dashboard'),
            'instructor' => Router::route('instructor.dashboard'),
            default => Router::route('catalog.index'),
        };

        $destination = Session::pullIntendedUrl($defaultHome);

        return Response::redirect($destination)
            ->withFlash('success', 'Selamat datang kembali, ' . (string) $user['name'] . '!');
    }

    private function loginThrottleKey(string $email, string $ip): string
    {
        return 'login:' . strtolower(trim($email)) . '|' . $ip;
    }

    public function showRegister(Request $request): Response
    {
        return View::render('auth.register', ['accountType' => 'student']);
    }

    public function showRegisterInstructor(Request $request): Response
    {
        return View::render('auth.register', ['accountType' => 'instructor']);
    }

    public function register(Request $request): Response
    {
        return $this->createAccount($request, 'student');
    }

    public function registerInstructor(Request $request): Response
    {
        return $this->createAccount($request, 'instructor');
    }

    private function createAccount(Request $request, string $role): Response
    {
        if (! in_array($role, ['student', 'instructor'], true)) {
            abort_http(403);
        }

        $name = trim((string) $request->post('name', ''));
        $email = trim((string) $request->post('email', ''));
        $password = (string) $request->post('password', '');
        $passwordConfirmation = (string) $request->post('password_confirmation', '');

        $errors = [];
        if ($name === '' || mb_strlen($name) > 255) {
            $errors['name'] = 'Nama lengkap wajib diisi (maksimal 255 karakter).';
        }
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format alamat email tidak valid.';
        } else {
            $exists = (int) Database::fetchScalar('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(?)', [$email]);
            if ($exists > 0) {
                $errors['email'] = 'Alamat email sudah terdaftar.';
            }
        }

        if ($password !== $passwordConfirmation) {
            $errors['password'] = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            $pwErr = Validator::validatePasswordStrength($password);
            if ($pwErr !== null) {
                $errors['password'] = $pwErr;
            }
        }

        $backRoute = $role === 'instructor' ? Router::route('register.instructor') : Router::route('register');
        if (! empty($errors)) {
            return Response::redirect($backRoute)
                ->withErrors($errors)
                ->withInput(['name' => $name, 'email' => $email]);
        }

        $now = date('Y-m-d H:i:s');
        $initialBalance = $role === 'student' ? 200000.00 : 0.00;
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);

        $userId = Database::insert(
            'INSERT INTO users (name, email, password, role, balance, free_course_credits, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?)',
            [$name, $email, $hashedPassword, $role, $initialBalance, $now, $now]
        );

        if ($role === 'student') {
            $ref = 'TRX-BONUS-' . strtoupper(Validator::randomAlnum(10));
            Database::insert(
                'INSERT INTO wallet_transactions (reference_number, user_id, course_id, type, amount, balance_before, balance_after, status, description, created_at, updated_at) VALUES (?, ?, NULL, ?, ?, 0.00, ?, ?, ?, ?, ?)',
                [$ref, $userId, 'topup', 200000.00, 200000.00, 'completed', 'Saldo gratis selamat datang pengguna baru', $now, $now]
            );
        }

        Session::login($userId, $request);
        Audit::record('auth.register', $request, ['role' => $role], $userId);

        if ($role === 'instructor') {
            return Response::redirect(Router::route('instructor.dashboard'))
                ->withFlash('success', 'Akun instruktur berhasil dibuat! Mulai dengan membuat kursus pertama Anda.');
        }

        return Response::redirect(Router::route('catalog.index'))
            ->withFlash('success', 'Pendaftaran berhasil! Anda mendapatkan saldo gratis Rp 200.000 untuk memulai belajar di FortiLearn.');
    }

    public function logout(Request $request): Response
    {
        Audit::record('auth.logout', $request);
        Session::logout();

        return Response::redirect(Router::route('catalog.index'))
            ->withFlash('success', 'Anda telah keluar dengan aman.');
    }
}
