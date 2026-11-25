<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\CourseAccessService;

final class CatalogController
{
    public function index(Request $request): Response
    {
        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $page = max(1, (int) $request->query('page', 1));

        $where = ["c.status = 'published'"];
        $params = [];

        if ($category !== '' && $category !== 'all') {
            $where[] = 'c.category = ?';
            $params[] = $category;
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $where[] = "(c.title LIKE ? ESCAPE '!' OR c.description LIKE ? ESCAPE '!' OR c.category LIKE ? ESCAPE '!')";
            $params[] = $escaped;
            $params[] = $escaped;
            $params[] = $escaped;
        }

        $orderBy = match ($sort) {
            'price_asc' => 'c.price ASC, c.id DESC',
            'price_desc' => 'c.price DESC, c.id DESC',
            default => 'c.created_at DESC, c.id DESC',
        };

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT c.*, u.name AS instructor_name
                FROM courses c
                JOIN users u ON u.id = c.instructor_id
                WHERE {$whereSql}
                ORDER BY {$orderBy}";

        $courses = Database::paginate($sql, $params, 9, $page);
        $courses['items'] = CourseAccessService::attachLessons($courses['items']);

        $catRows = Database::fetchAll("SELECT DISTINCT category FROM courses WHERE status = 'published' ORDER BY category ASC");
        $categories = array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['category'] ?? ''), $catRows)));

        [$enrolledCourseIds, $enrolledCourses] = $this->loadUserEnrollments();

        return View::render('catalog.index', [
            'courses' => $courses,
            'search' => $search !== '' ? $search : null,
            'sort' => $sort !== '' ? $sort : null,
            'category' => $category !== '' ? $category : null,
            'categories' => $categories,
            'enrolledCourseIds' => $enrolledCourseIds,
            'enrolledCourses' => $enrolledCourses,
        ]);
    }

    public function categories(Request $request): Response
    {
        $rows = Database::fetchAll(
            "SELECT c.*, u.name AS instructor_name
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             WHERE c.status = 'published'
             ORDER BY c.category ASC, c.created_at DESC"
        );
        $rows = CourseAccessService::attachLessons($rows);

        $grouped = [];
        foreach ($rows as $course) {
            $cat = ($course['category'] ?? '') !== '' ? (string) $course['category'] : 'Teknologi';
            $grouped[$cat][] = $course;
        }

        return View::render('catalog.categories', [
            'groupedCategories' => $grouped,
            'totalCourses' => count($rows),
        ]);
    }

    public function myCourses(Request $request): Response
    {
        [, $enrolledCourses] = $this->loadUserEnrollments();

        return View::render('catalog.my-courses', [
            'enrolledCourses' => $enrolledCourses,
        ]);
    }

    public function wishlist(Request $request): Response
    {
        $rows = Database::fetchAll(
            "SELECT c.*, u.name AS instructor_name
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             WHERE c.status = 'published'
             ORDER BY c.created_at DESC"
        );
        $rows = CourseAccessService::attachLessons($rows);
        [$enrolledCourseIds] = $this->loadUserEnrollments();

        return View::render('catalog.wishlist', [
            'courses' => $rows,
            'enrolledCourseIds' => $enrolledCourseIds,
        ]);
    }

    public function help(Request $request): Response
    {
        return View::render('catalog.help');
    }

    public function show(Request $request, string $slug): Response
    {
        $course = Database::fetchOne(
            'SELECT c.*, u.name AS instructor_name
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             WHERE c.slug = ?
             LIMIT 1',
            [$slug]
        );

        if ($course === null) {
            abort_http(404);
        }

        $user = Session::user();
        if (! CourseAccessService::isAccessibleBy($course, $user)) {
            abort_http(404);
        }

        $allLessons = Database::fetchAll(
            'SELECT * FROM lessons WHERE course_id = ? ORDER BY lesson_order ASC, id ASC',
            [(int) $course['id']]
        );

        $visibleLessons = array_values(array_filter(
            $allLessons,
            static fn (array $l): bool => CourseAccessService::lessonIsReleasedTo($course, $l, $user)
        ));

        $course['lessons'] = $visibleLessons;
        $course['lessons_count'] = count($visibleLessons);
        $course['duration_seconds'] = array_sum(array_map(static fn (array $x): int => (int) ($x['duration_seconds'] ?? 0), $visibleLessons));

        $isEnrolled = false;
        if ($user !== null) {
            $isEnrolled = ($user['role'] ?? '') === 'admin'
                || (int) $course['instructor_id'] === (int) $user['id']
                || user_has_enrolled((int) $course['id'], (int) $user['id']);
        }

        $courseId = (int) $course['id'];
        $ratingStats = Database::fetchOne(
            'SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating FROM reviews WHERE course_id = ?',
            [$courseId]
        );
        $ratingCount = (int) ($ratingStats['cnt'] ?? 0);
        $ratingAvg = $ratingCount > 0 ? round((float) $ratingStats['avg_rating'], 1) : null;

        $reviews = Database::fetchAll(
            'SELECT r.*, u.name AS user_name
             FROM reviews r
             JOIN users u ON u.id = r.user_id
             WHERE r.course_id = ?
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT 20',
            [$courseId]
        );

        $myReview = $user !== null
            ? Database::fetchOne('SELECT * FROM reviews WHERE course_id = ? AND user_id = ? LIMIT 1', [$courseId, (int) $user['id']])
            : null;

        return View::render('catalog.show', [
            'course' => $course,
            'isEnrolled' => $isEnrolled,
            'reviews' => $reviews,
            'ratingCount' => $ratingCount,
            'ratingAvg' => $ratingAvg,
            'myReview' => $myReview,
        ]);
    }

    /**
     * @return array{0: array<int, int>, 1: array<int, array>}
     */
    private function loadUserEnrollments(): array
    {
        $user = Session::user();
        if ($user === null) {
            return [[], []];
        }

        $rows = Database::fetchAll(
            "SELECT c.*, u.name AS instructor_name
             FROM enrollments e
             JOIN courses c ON c.id = e.course_id
             JOIN users u ON u.id = c.instructor_id
             WHERE e.user_id = ? AND c.status IN ('published', 'pending_approval', 'rejected')
             ORDER BY e.enrolled_at DESC",
            [(int) $user['id']]
        );

        $accessible = array_values(array_filter(
            $rows,
            static fn (array $c): bool => CourseAccessService::isAccessibleBy($c, $user)
        ));
        $accessible = CourseAccessService::attachLessons($accessible);

        $ids = array_map(static fn (array $c): int => (int) $c['id'], $accessible);

        return [$ids, $accessible];
    }
}
