<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class ReviewController
{
    public function index(Request $request): Response
    {
        $instructorId = (int) (Session::user()['id'] ?? 0);
        $page = max(1, (int) $request->query('page', 1));

        $courses = Database::fetchAll(
            'SELECT c.id, c.title,
                    (SELECT COUNT(*) FROM reviews r WHERE r.course_id = c.id) AS reviews_count,
                    (SELECT AVG(r2.rating) FROM reviews r2 WHERE r2.course_id = c.id) AS reviews_avg_rating
             FROM courses c
             WHERE c.instructor_id = ?
             ORDER BY c.title ASC',
            [$instructorId]
        );

        $selectedId = (int) $request->query('course', 0);
        $selected = null;
        $courseIds = [];
        foreach ($courses as &$c) {
            $c['reviews_count'] = (int) $c['reviews_count'];
            $c['reviews_avg_rating'] = $c['reviews_avg_rating'] !== null ? round((float) $c['reviews_avg_rating'], 1) : null;
            $cid = (int) $c['id'];
            $courseIds[] = $cid;
            if ($cid === $selectedId) {
                $selected = $c;
            }
        }
        unset($c);

        $scopeIds = $selected !== null ? [(int) $selected['id']] : $courseIds;
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $count = 0;
        $average = null;

        if (empty($scopeIds)) {
            $reviews = ['items' => [], 'total' => 0, 'per_page' => 10, 'current_page' => 1, 'last_page' => 1];
        } else {
            $ph = implode(',', array_fill(0, count($scopeIds), '?'));
            $distRows = Database::fetchAll(
                "SELECT rating, COUNT(*) AS total FROM reviews WHERE course_id IN ({$ph}) GROUP BY rating",
                $scopeIds
            );
            foreach ($distRows as $dr) {
                $rKey = (int) $dr['rating'];
                if (isset($distribution[$rKey])) {
                    $distribution[$rKey] = (int) $dr['total'];
                    $count += (int) $dr['total'];
                }
            }

            if ($count > 0) {
                $rawAvg = Database::fetchScalar("SELECT AVG(rating) FROM reviews WHERE course_id IN ({$ph})", $scopeIds);
                $average = $rawAvg !== false && $rawAvg !== null ? round((float) $rawAvg, 1) : null;
            }

            $sql = "SELECT r.*, u.name AS user_name, c.title AS course_title
                    FROM reviews r
                    JOIN users u ON u.id = r.user_id
                    JOIN courses c ON c.id = r.course_id
                    WHERE r.course_id IN ({$ph})
                    ORDER BY r.created_at DESC, r.id DESC";
            $reviews = Database::paginate($sql, $scopeIds, 10, $page);
        }

        return View::render('instructor.reviews', [
            'courses' => $courses,
            'selected' => $selected,
            'reviews' => $reviews,
            'distribution' => $distribution,
            'count' => $count,
            'average' => $average,
        ]);
    }
}
