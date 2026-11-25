<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class TransactionController
{
    public function index(Request $request): Response
    {
        $userId = (int) (Session::user()['id'] ?? 0);
        $page = max(1, (int) $request->query('page', 1));

        $sql = 'SELECT wt.*, c.title AS course_title, c.slug AS course_slug
                FROM wallet_transactions wt
                LEFT JOIN courses c ON c.id = wt.course_id
                WHERE wt.user_id = ?
                ORDER BY wt.created_at DESC, wt.id DESC';

        $transactions = Database::paginate($sql, [$userId], 10, $page);

        return View::render('transactions.index', [
            'transactions' => $transactions,
        ]);
    }

    public function show(Request $request, string $transactionId): Response
    {
        $transaction = Database::fetchOne(
            'SELECT wt.*, u.name AS user_name, u.email AS user_email, c.title AS course_title, c.slug AS course_slug
             FROM wallet_transactions wt
             JOIN users u ON u.id = wt.user_id
             LEFT JOIN courses c ON c.id = wt.course_id
             WHERE wt.id = ?
             LIMIT 1',
            [(int) $transactionId]
        );

        if ($transaction === null) {
            abort_http(404);
        }

        Gate::authorize('viewReceipt', $transaction);

        return View::render('transactions.invoice', [
            'transaction' => $transaction,
        ]);
    }
}
