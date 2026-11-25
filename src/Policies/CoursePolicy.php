<?php

declare(strict_types=1);

namespace App\Policies;

use App\Core\Database;

final class CoursePolicy
{
    public static function viewContent(array $user, array $course): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }

        if ((int) ($course['instructor_id'] ?? 0) === (int) $user['id']) {
            return true;
        }

        $enrolled = Database::fetchScalar(
            'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?',
            [(int) $user['id'], (int) $course['id']]
        );

        return (int) $enrolled > 0;
    }

    public static function update(array $user, array $course): bool
    {
        return (($user['role'] ?? '') === 'instructor' && (int) ($course['instructor_id'] ?? 0) === (int) $user['id'])
            || ($user['role'] ?? '') === 'admin';
    }

    public static function delete(array $user, array $course): bool
    {
        return self::update($user, $course);
    }

    public static function moderate(array $user): bool
    {
        return ($user['role'] ?? '') === 'admin';
    }
}
