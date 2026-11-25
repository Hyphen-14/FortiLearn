<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class SalesController
{
    public function index(Request $request): Response
    {
        $instructorId = (int) (Session::user()['id'] ?? 0);
        $page = max(1, (int) $request->query('page', 1));

        $courses = Database::fetchAll(
            'SELECT c.id, c.title, c.price, c.status,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollments_count
             FROM courses c
             WHERE c.instructor_id = ?
             ORDER BY c.title ASC',
            [$instructorId]
        );

        $selectedId = (int) $request->query('course', 0);
        $selected = null;
        $courseIds = [];
        foreach ($courses as &$c) {
            $c['enrollments_count'] = (int) $c['enrollments_count'];
            $cid = (int) $c['id'];
            $courseIds[] = $cid;
            if ($cid === $selectedId) {
                $selected = $c;
            }
        }
        unset($c);

        $revenue = [];
        $totalRevenue = 0.0;
        if (! empty($courseIds)) {
            $ph = implode(',', array_fill(0, count($courseIds), '?'));
            $revRows = Database::fetchAll(
                "SELECT course_id, SUM(amount) AS total
                 FROM wallet_transactions
                 WHERE course_id IN ({$ph}) AND type = 'purchase' AND status = 'completed'
                 GROUP BY course_id",
                $courseIds
            );
            foreach ($revRows as $r) {
                $val = (float) $r['total'];
                $revenue[(int) $r['course_id']] = $val;
                $totalRevenue += $val;
            }
        }

        $scopeIds = $selected !== null ? [(int) $selected['id']] : $courseIds;
        if (empty($scopeIds)) {
            $enrollments = ['items' => [], 'total' => 0, 'per_page' => 15, 'current_page' => 1, 'last_page' => 1];
        } else {
            $ph = implode(',', array_fill(0, count($scopeIds), '?'));
            $sql = "SELECT e.*, u.name AS user_name, c.title AS course_title, c.price AS course_price
                    FROM enrollments e
                    JOIN users u ON u.id = e.user_id
                    JOIN courses c ON c.id = e.course_id
                    WHERE e.course_id IN ({$ph})
                    ORDER BY e.enrolled_at DESC, e.id DESC";
            $enrollments = Database::paginate($sql, $scopeIds, 15, $page);
        }

        return View::render('instructor.sales', [
            'courses' => $courses,
            'selected' => $selected,
            'revenue' => $revenue,
            'enrollments' => $enrollments,
            'totalRevenue' => $totalRevenue,
        ]);
    }
}
