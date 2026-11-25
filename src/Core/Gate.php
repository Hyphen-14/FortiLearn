<?php

declare(strict_types=1);

namespace App\Core;

use App\Policies\CoursePolicy;
use App\Policies\TransactionPolicy;
use App\Policies\UserPolicy;

final class Gate
{
    public static function allows(string $ability, mixed $subject = null, ?array $user = null): bool
    {
        $user ??= Session::user();
        if ($user === null) {
            return false;
        }

        return match ($ability) {
            'viewContent' => is_array($subject) && CoursePolicy::viewContent($user, $subject),
            'updateCourse' => is_array($subject) && CoursePolicy::update($user, $subject),
            'deleteCourse' => is_array($subject) && CoursePolicy::delete($user, $subject),
            'moderateCourse' => CoursePolicy::moderate($user),
            'viewReceipt' => is_array($subject) && TransactionPolicy::viewReceipt($user, $subject),
            'changeUserStatus' => is_array($subject) && UserPolicy::changeStatus($user, $subject),
            default => false,
        };
    }

    public static function authorize(string $ability, mixed $subject = null, ?array $user = null): void
    {
        if (! self::allows($ability, $subject, $user)) {
            abort_http(403, 'Akses ditolak.');
        }
    }
}
