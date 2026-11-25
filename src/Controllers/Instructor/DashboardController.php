<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class DashboardController
{
    public function index(Request $request): Response
    {
        $instructorId = (int) (Session::user()['id'] ?? 0);

        $courses = Database::fetchAll(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_count,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollments_count,
                    (SELECT COUNT(*) FROM reviews r WHERE r.course_id = c.id) AS reviews_count,
                    (SELECT AVG(r2.rating) FROM reviews r2 WHERE r2.course_id = c.id) AS reviews_avg_rating
             FROM courses c
             WHERE c.instructor_id = ?
             ORDER BY c.created_at DESC',
            [$instructorId]
        );

        $courseIds = array_map(static fn (array $c): int => (int) $c['id'], $courses);
        $purchases = [];
        if (! empty($courseIds)) {
            $ph = implode(',', array_fill(0, count($courseIds), '?'));
            $purchases = Database::fetchAll(
                "SELECT course_id, amount, created_at
                 FROM wallet_transactions
                 WHERE course_id IN ({$ph}) AND type = 'purchase' AND status = 'completed'",
                $courseIds
            );
        }

        $revenueByCourse = [];
        $totalRevenue = 0.0;
        foreach ($purchases as $p) {
            $cid = (int) $p['course_id'];
            $amt = (float) $p['amount'];
            $revenueByCourse[$cid] = ($revenueByCourse[$cid] ?? 0.0) + $amt;
            $totalRevenue += $amt;
        }

        $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $firstOfCurrent = strtotime(date('Y-m-01 00:00:00'));
            $startTs = strtotime("-{$i} months", $firstOfCurrent);
            $endTs = strtotime('+1 month', $startTs);
            $sum = 0.0;
            foreach ($purchases as $p) {
                $pTs = strtotime((string) $p['created_at']);
                if ($pTs !== false && $pTs >= $startTs && $pTs < $endTs) {
                    $sum += (float) $p['amount'];
                }
            }
            $mNum = (int) date('n', $startTs);
            $months[] = [
                'label' => $monthNames[$mNum] ?? date('M', $startTs),
                'total' => $sum,
            ];
        }

        $reviewCount = array_sum(array_map(static fn (array $c): int => (int) $c['reviews_count'], $courses));
        $avgRating = null;
        if ($reviewCount > 0 && ! empty($courseIds)) {
            $ph = implode(',', array_fill(0, count($courseIds), '?'));
            $rawAvg = Database::fetchScalar("SELECT AVG(rating) FROM reviews WHERE course_id IN ({$ph})", $courseIds);
            $avgRating = $rawAvg !== false && $rawAvg !== null ? round((float) $rawAvg, 1) : null;
        }

        $pipeline = [
            'draft' => 0,
            'pending_approval' => 0,
            'published' => 0,
            'rejected' => 0,
        ];

        foreach ($courses as &$c) {
            $c['lessons_count'] = (int) $c['lessons_count'];
            $c['enrollments_count'] = (int) $c['enrollments_count'];
            $c['reviews_count'] = (int) $c['reviews_count'];
            $c['revenue'] = $revenueByCourse[(int) $c['id']] ?? 0.0;
            $st = (string) ($c['status'] ?? 'draft');
            if (isset($pipeline[$st])) {
                $pipeline[$st]++;
            }
        }
        unset($c);

        $topCourses = $courses;
        usort($topCourses, static fn (array $a, array $b): int => $b['enrollments_count'] <=> $a['enrollments_count']);
        $topCourses = array_slice($topCourses, 0, 5);

        $needsAttention = array_values(array_filter(
            $courses,
            static fn (array $c): bool => $c['status'] === 'rejected' || ($c['status'] === 'draft' && $c['lessons_count'] === 0)
        ));

        $recentEnrollments = [];
        $recentReviews = [];
        if (! empty($courseIds)) {
            $ph = implode(',', array_fill(0, count($courseIds), '?'));
            $recentEnrollments = Database::fetchAll(
                "SELECT e.*, u.name AS user_name, c.title AS course_title
                 FROM enrollments e
                 JOIN users u ON u.id = e.user_id
                 JOIN courses c ON c.id = e.course_id
                 WHERE e.course_id IN ({$ph})
                 ORDER BY e.enrolled_at DESC, e.id DESC
                 LIMIT 6",
                $courseIds
            );
            $recentReviews = Database::fetchAll(
                "SELECT r.*, u.name AS user_name, c.title AS course_title
                 FROM reviews r
                 JOIN users u ON u.id = r.user_id
                 JOIN courses c ON c.id = r.course_id
                 WHERE r.course_id IN ({$ph})
                 ORDER BY r.created_at DESC, r.id DESC
                 LIMIT 4",
                $courseIds
            );
        }

        $lastMonthRevenue = ! empty($months) ? (float) $months[count($months) - 1]['total'] : 0.0;

        return View::render('instructor.dashboard', [
            'stats' => [
                'revenue' => $totalRevenue,
                'revenue_month' => $lastMonthRevenue,
                'students' => array_sum(array_map(static fn (array $c): int => $c['enrollments_count'], $courses)),
                'courses' => count($courses),
                'rating' => $avgRating,
                'reviews' => $reviewCount,
            ],
            'pipeline' => $pipeline,
            'months' => $months,
            'topCourses' => $topCourses,
            'needsAttention' => $needsAttention,
            'recentEnrollments' => $recentEnrollments,
            'recentReviews' => $recentReviews,
        ]);
    }
}
