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

final class WalletController
{
    public function index(Request $request): Response
    {
        $user = Session::refreshUser();
        if ($user === null) {
            return Response::redirect(Router::route('login'));
        }

        $userId = (int) $user['id'];
        $recentTransactions = Database::fetchAll(
            'SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 5',
            [$userId]
        );

        $pendingTopupId = Session::getFlash('pending_topup_id');
        if ($pendingTopupId !== null) {
            $pendingTopup = Database::fetchOne(
                "SELECT * FROM wallet_transactions WHERE user_id = ? AND id = ? AND status = 'pending' LIMIT 1",
                [$userId, (int) $pendingTopupId]
            );
        } else {
            $pendingTopup = Database::fetchOne(
                "SELECT * FROM wallet_transactions WHERE user_id = ? AND type = 'topup' AND status = 'pending' ORDER BY id DESC LIMIT 1",
                [$userId]
            );
        }

        return View::render('wallet.index', [
            'user' => $user,
            'recentTransactions' => $recentTransactions,
            'pendingTopup' => $pendingTopup,
        ]);
    }

    public function topUp(Request $request): Response
    {
        $user = Session::refreshUser();
        if ($user === null || ! (bool) $user['is_active']) {
            return Response::redirect(Router::route('login'));
        }

        $rawAmount = $request->post('amount');
        if ($rawAmount === null || $rawAmount === '') {
            return Response::redirect(Router::route('wallet.index'))
                ->withErrors(['amount' => 'Nominal top-up wajib diisi.'])
                ->withInput();
        }

        if (filter_var($rawAmount, FILTER_VALIDATE_INT) === false) {
            return Response::redirect(Router::route('wallet.index'))
                ->withErrors(['amount' => 'Nominal top-up harus berupa bilangan bulat tanpa desimal atau simbol mata uang.'])
                ->withInput();
        }

        $intAmount = (int) $rawAmount;
        if ($intAmount < 10000) {
            return Response::redirect(Router::route('wallet.index'))
                ->withErrors(['amount' => 'Batas minimum top-up adalah Rp 10.000.'])
                ->withInput();
        }
        if ($intAmount > 10000000) {
            return Response::redirect(Router::route('wallet.index'))
                ->withErrors(['amount' => 'Batas maksimum top-up per transaksi adalah Rp 10.000.000.'])
                ->withInput();
        }

        try {
            $paymentService = new PaymentService();
            $transaction = $paymentService->createPendingTopUp((int) $user['id'], (float) $intAmount);

            return Response::redirect(Router::route('wallet.index'))
                ->withFlash('pending_topup_id', (int) $transaction['id'])
                ->withFlash('info', 'Permintaan top-up sebesar Rp ' . number_format($intAmount, 0, ',', '.') . ' dibuat (Simulasi). Silakan selesaikan instruksi pembayaran di bawah.');
        } catch (Exception $e) {
            return Response::redirect(Router::route('wallet.index'))
                ->withErrors(['amount' => $e->getMessage()])
                ->withInput();
        }
    }
}
