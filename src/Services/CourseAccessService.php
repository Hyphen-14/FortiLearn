<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Request;

final class CourseAccessService
{
    public const CATEGORIES = [
        'Frontend',
        'Backend',
        'UI/UX Design',
        'Data & AI',
        'Bisnis',
        'Cyber Security',
    ];

    public static function isManagedBy(array $course, ?array $user): bool
    {
        if ($user === null) {
            return false;
        }

        return ($user['role'] ?? '') === 'admin'
            || (int) ($course['instructor_id'] ?? 0) === (int) $user['id'];
    }

    public static function isAccessibleBy(array $course, ?array $user): bool
    {
        if (($course['status'] ?? '') === 'published' || self::isManagedBy($course, $user)) {
            return true;
        }

        if ($user === null || empty($course['approved_at'])) {
            return false;
        }

        if (! in_array((string) ($course['status'] ?? ''), ['pending_approval', 'rejected'], true)) {
            return false;
        }

        $enrolled = (int) Database::fetchScalar(
            'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?',
            [(int) $user['id'], (int) $course['id']]
        );

        return $enrolled > 0;
    }

    public static function lessonIsReleasedTo(array $course, array $lesson, ?array $user): bool
    {
        if (self::isManagedBy($course, $user) || ($course['status'] ?? '') === 'published') {
            return true;
        }

        if (empty($course['approved_at']) || empty($lesson['created_at'])) {
            return false;
        }

        return strtotime((string) $lesson['created_at']) <= strtotime((string) $course['approved_at']);
    }

    public static function flagForReReview(array &$course, Request $request, string $change): void
    {
        if (($course['status'] ?? '') !== 'published') {
            return;
        }

        $approvedAt = ! empty($course['approved_at'])
            ? (string) $course['approved_at']
            : date('Y-m-d H:i:s', time() - 1);
        $now = date('Y-m-d H:i:s');

        Database::execute(
            'UPDATE courses SET status = ?, approved_at = ?, updated_at = ? WHERE id = ?',
            ['pending_approval', $approvedAt, $now, (int) $course['id']]
        );

        $course['status'] = 'pending_approval';
        $course['approved_at'] = $approvedAt;

        Audit::record('course.resubmitted_after_edit', $request, [
            'course_id' => (int) $course['id'],
            'change' => $change,
        ]);
    }

    /**
     * Hydrate lessons onto a list of course rows.
     *
     * @param  array<int, array>  $courses
     * @return array<int, array>
     */
    public static function attachLessons(array $courses): array
    {
        if (empty($courses)) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn (array $c): int => (int) $c['id'], $courses)));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $lessons = Database::fetchAll(
            "SELECT * FROM lessons WHERE course_id IN ({$placeholders}) ORDER BY lesson_order ASC, id ASC",
            $ids
        );

        $grouped = [];
        foreach ($lessons as $l) {
            $grouped[(int) $l['course_id']][] = $l;
        }

        foreach ($courses as &$c) {
            $cid = (int) $c['id'];
            $cLessons = $grouped[$cid] ?? [];
            $c['lessons'] = $cLessons;
            $c['lessons_count'] = count($cLessons);
            $c['duration_seconds'] = array_sum(array_map(static fn (array $x): int => (int) ($x['duration_seconds'] ?? 0), $cLessons));
        }
        unset($c);

        return $courses;
    }
}
