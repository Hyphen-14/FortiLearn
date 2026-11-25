<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Services\PaymentService;
use Exception;

final class CheckoutController
{
    public function showCheckout(Request $request, string $courseId): Response
    {
        $course = Database::fetchOne(
            'SELECT c.*, u.name AS instructor_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_count
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             WHERE c.id = ?
             LIMIT 1',
            [(int) $courseId]
        );

        if ($course === null) {
            abort_http(404);
        }

        if (($course['status'] ?? '') !== 'published') {
            return Response::redirect(Router::route('catalog.index'))
                ->withFlash('error', 'Course ini tidak tersedia untuk pendaftaran.');
        }

        $user = Session::refreshUser();
        if ($user === null) {
            return Response::redirect(Router::route('login'));
        }

        if (user_has_enrolled((int) $course['id'], (int) $user['id'])) {
            return Response::redirect(Router::route('catalog.show', $course['slug']))
                ->withFlash('info', 'Anda sudah terdaftar di course ini.');
        }

        $userBalance = (float) $user['balance'];
        $coursePrice = (float) $course['price'];
        $isBalanceSufficient = $userBalance >= $coursePrice;
        $remainingBalance = $isBalanceSufficient ? round($userBalance - $coursePrice, 2) : 0.0;

        return View::render('checkout.confirm', [
            'course' => $course,
            'user' => $user,
            'userBalance' => $userBalance,
            'coursePrice' => $coursePrice,
            'isBalanceSufficient' => $isBalanceSufficient,
            'remainingBalance' => $remainingBalance,
        ]);
    }

    public function processCheckout(Request $request, string $courseId): Response
    {
        $user = Session::refreshUser();
        if ($user === null) {
            return Response::redirect(Router::route('login'));
        }

        $course = Database::fetchOne('SELECT id, title FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }

        try {
            $paymentService = new PaymentService();
            $result = $paymentService->purchaseCourse((int) $user['id'], (int) $course['id']);
            Session::refreshUser();

            return Response::redirect(Router::route('transactions.show', (int) $result['transaction']['id']))
                ->withFlash('success', 'Pembelian berhasil! Anda kini resmi terdaftar di kelas ' . (string) $course['title'] . '.');
        } catch (Exception $e) {
            return Response::redirect(Router::route('checkout.confirm', (int) $course['id']))
                ->withFlash('error', $e->getMessage());
        }
    }
}
