<?php

declare(strict_types=1);

namespace App\Policies;

final class TransactionPolicy
{
    public static function viewReceipt(array $user, array $transaction): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }

        return (int) ($transaction['user_id'] ?? 0) === (int) $user['id'];
    }
}
