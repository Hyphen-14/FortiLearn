<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use Exception;

final class PaymentService
{
    public function createPendingTopUp(int $userId, float $amount): array
    {
        if ($amount < 10000 || $amount > 10000000) {
            throw new Exception('Nominal top-up tidak valid (harus antara Rp 10.000 hingga Rp 10.000.000).');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $lockClause = Database::isSqlite() ? '' : ' FOR UPDATE';
            $lockedUser = Database::fetchOne("SELECT id, balance FROM users WHERE id = ?{$lockClause}", [$userId]);
            if ($lockedUser === null) {
                throw new Exception('Pengguna tidak ditemukan.');
            }

            $currentBalance = (float) $lockedUser['balance'];
            $ref = 'TRX-TOPUP-' . strtoupper(Validator::randomAlnum(10));
            $now = date('Y-m-d H:i:s');

            $trxId = Database::insert(
                'INSERT INTO wallet_transactions (reference_number, user_id, course_id, type, amount, balance_before, balance_after, status, description, created_at, updated_at) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $userId,
                    'topup',
                    $amount,
                    $currentBalance,
                    $currentBalance,
                    'pending',
                    'Permintaan top-up saldo (Menunggu Pembayaran)',
                    $now,
                    $now,
                ]
            );

            $pdo->commit();

            return (array) Database::fetchOne('SELECT * FROM wallet_transactions WHERE id = ?', [$trxId]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e instanceof Exception ? $e : new Exception($e->getMessage());
        }
    }

    /**
     * @return array{transaction: array, enrollment_id: int}
     */
    public function purchaseCourse(int $userId, int $courseId): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $lockClause = Database::isSqlite() ? '' : ' FOR UPDATE';
            $lockedUser = Database::fetchOne("SELECT id, balance FROM users WHERE id = ?{$lockClause}", [$userId]);
            if ($lockedUser === null) {
                throw new Exception('Pengguna tidak ditemukan.');
            }

            $course = Database::fetchOne('SELECT * FROM courses WHERE id = ?', [$courseId]);
            if ($course === null || ($course['status'] ?? '') !== 'published') {
                throw new Exception('Course ini tidak tersedia untuk dibeli.');
            }

            $alreadyEnrolled = (int) Database::fetchScalar(
                'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?',
                [$userId, (int) $course['id']]
            ) > 0;

            if ($alreadyEnrolled) {
                throw new Exception('Anda sudah terdaftar pada course ini.');
            }

            $currentBalance = (float) $lockedUser['balance'];
            $price = (float) $course['price'];

            if ($currentBalance < $price) {
                throw new Exception('Saldo tidak mencukupi untuk membeli course ini.');
            }

            $newBalance = round($currentBalance - $price, 2);
            if ($newBalance < 0) {
                throw new Exception('Saldo tidak mencukupi untuk membeli course ini.');
            }

            $now = date('Y-m-d H:i:s');
            Database::execute(
                'UPDATE users SET balance = ?, updated_at = ? WHERE id = ?',
                [$newBalance, $now, $userId]
            );

            $ref = 'TRX-BUY-' . strtoupper(Validator::randomAlnum(10));
            $trxId = Database::insert(
                'INSERT INTO wallet_transactions (reference_number, user_id, course_id, type, amount, balance_before, balance_after, status, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $userId,
                    (int) $course['id'],
                    'purchase',
                    $price,
                    $currentBalance,
                    $newBalance,
                    'completed',
                    'Pembelian course: ' . (string) $course['title'],
                    $now,
                    $now,
                ]
            );

            $enrollmentId = Database::insert(
                'INSERT INTO enrollments (user_id, course_id, enrolled_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                [$userId, (int) $course['id'], $now, $now, $now]
            );

            $pdo->commit();

            return [
                'transaction' => (array) Database::fetchOne('SELECT * FROM wallet_transactions WHERE id = ?', [$trxId]),
                'enrollment_id' => $enrollmentId,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e instanceof Exception ? $e : new Exception($e->getMessage());
        }
    }
}
