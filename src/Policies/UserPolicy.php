<?php

declare(strict_types=1);

namespace App\Policies;

final class UserPolicy
{
    public static function changeStatus(array $actor, array $target): bool
    {
        if (($actor['role'] ?? '') !== 'admin') {
            return false;
        }

        if ((int) $actor['id'] === (int) $target['id']) {
            return false;
        }

        return ($target['role'] ?? '') !== 'admin';
    }
}
