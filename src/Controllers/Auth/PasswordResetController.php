<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class PasswordResetController
{
    private const GENERIC_SENT_STATUS = 'Jika email tersebut terdaftar, tautan untuk mengatur ulang kata sandi sudah dikirim. Tautan berlaku 30 menit.';
    private const GENERIC_INVALID_TOKEN = 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.';
    private const TOKEN_TTL_SECONDS = 1800; // 30 minutes

    public function showForgotForm(Request $request): Response
    {
        return View::render('auth.forgot-password');
    }

    public function sendResetLink(Request $request): Response
    {
        $email = trim((string) $request->post('email', ''));
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return Response::redirect(Router::route('password.request'))
                ->withErrors(['email' => 'Format alamat email tidak valid.'])
                ->withInput(['email' => $email]);
        }

        $user = Database::fetchOne('SELECT id, email FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);
        $result = 'user_not_found';

        if ($user !== null) {
            $rawToken = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $rawToken);
            $now = date('Y-m-d H:i:s');

            Database::execute('DELETE FROM password_reset_tokens WHERE LOWER(email) = LOWER(?)', [(string) $user['email']]);
            Database::execute(
                'INSERT INTO password_reset_tokens (email, token, created_at) VALUES (?, ?, ?)',
                [(string) $user['email'], $hashedToken, $now]
            );

            $appUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8000'), '/');
            $resetUrl = $appUrl . Router::route('password.reset', ['token' => $rawToken], ['email' => (string) $user['email']]);
            $this->writeMailLog((string) $user['email'], $resetUrl);
            $result = 'reset_link_sent';
        }

        Audit::record('auth.password_reset_requested', $request, [
            'email' => $email,
            'result' => $result,
        ]);

        return Response::redirect(Router::route('password.request'))
            ->withFlash('status', self::GENERIC_SENT_STATUS);
    }

    public function showResetForm(Request $request, string $token): Response
    {
        return View::render('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): Response
    {
        $token = (string) $request->post('token', '');
        $email = trim((string) $request->post('email', ''));
        $password = (string) $request->post('password', '');
        $passwordConfirmation = (string) $request->post('password_confirmation', '');

        $errors = [];
        if ($token === '') {
            $errors['email'] = self::GENERIC_INVALID_TOKEN;
        }
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format alamat email tidak valid.';
        }
        if ($password !== $passwordConfirmation) {
            $errors['password'] = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            $pwErr = Validator::validatePasswordStrength($password);
            if ($pwErr !== null) {
                $errors['password'] = $pwErr;
            }
        }

        $backUrl = $token !== ''
            ? Router::route('password.reset', ['token' => $token], ['email' => $email])
            : Router::route('password.request');

        if (! empty($errors)) {
            return Response::redirect($backUrl)
                ->withErrors($errors)
                ->withInput(['email' => $email]);
        }

        $tokenRow = Database::fetchOne('SELECT * FROM password_reset_tokens WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);
        $user = Database::fetchOne('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);

        $createdAtTs = $tokenRow !== null && ! empty($tokenRow['created_at']) ? strtotime((string) $tokenRow['created_at']) : false;
        $isExpired = $createdAtTs === false || (time() - $createdAtTs) > self::TOKEN_TTL_SECONDS;
        $submittedHash = hash('sha256', $token);

        if ($tokenRow === null || $user === null || $isExpired || ! hash_equals((string) $tokenRow['token'], $submittedHash)) {
            if ($tokenRow !== null && $isExpired) {
                Database::execute('DELETE FROM password_reset_tokens WHERE LOWER(email) = LOWER(?)', [$email]);
            }
            Audit::record('auth.password_reset_failed', $request, ['email' => $email]);

            return Response::redirect($backUrl)
                ->withErrors(['email' => self::GENERIC_INVALID_TOKEN])
                ->withInput(['email' => $email]);
        }

        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $newRemember = Validator::randomAlnum(60);
        $now = date('Y-m-d H:i:s');

        Database::execute(
            'UPDATE users SET password = ?, remember_token = ?, updated_at = ? WHERE id = ?',
            [$newHash, $newRemember, $now, (int) $user['id']]
        );
        Database::execute('DELETE FROM password_reset_tokens WHERE LOWER(email) = LOWER(?)', [$email]);
        Session::revokeUserSessions((int) $user['id']);

        Audit::record('auth.password_reset_completed', $request, [], (int) $user['id']);

        return Response::redirect(Router::route('login'))
            ->withFlash('status', 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.');
    }

    private function writeMailLog(string $email, string $resetUrl): void
    {
        $logDir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (! is_dir($logDir)) {
            mkdir($logDir, 0770, true);
        }
        $entry = sprintf("[%s] To: %s | Reset Link: %s\n", date('Y-m-d H:i:s'), $email, $resetUrl);
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'mail.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
