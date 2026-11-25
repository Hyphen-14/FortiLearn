<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

final class CourseModerationController
{
    public const STATUSES = [
        'pending_approval' => 'Menunggu Review',
        'published' => 'Terbit',
        'rejected' => 'Ditolak',
        'draft' => 'Draft',
    ];

    public function index(Request $request): Response
    {
        $rawStatus = (string) $request->query('status', '');
        if ($rawStatus !== '' && ! array_key_exists($rawStatus, self::STATUSES)) {
            return Response::redirect(Router::route('admin.courses.index'))
                ->withErrors(['status' => 'Filter status course tidak valid.']);
        }

        $status = $rawStatus !== '' ? $rawStatus : 'pending_approval';
        $page = max(1, (int) $request->query('page', 1));

        $countRows = Database::fetchAll('SELECT status, COUNT(*) AS total FROM courses GROUP BY status');
        $counts = [];
        foreach ($countRows as $cr) {
            $counts[(string) $cr['status']] = (int) $cr['total'];
        }

        $sql = 'SELECT c.*, u.name AS instructor_name, u.email AS instructor_email, r.name AS reviewer_name,
                       (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_count
                FROM courses c
                JOIN users u ON u.id = c.instructor_id
                LEFT JOIN users r ON r.id = c.reviewed_by
                WHERE c.status = ?
                ORDER BY c.updated_at ASC, c.id ASC';

        $courses = Database::paginate($sql, [$status], 15, $page);

        return View::render('admin.courses.index', [
            'status' => $status,
            'statuses' => self::STATUSES,
            'counts' => $counts,
            'courses' => $courses,
        ]);
    }

    public function show(Request $request, string $courseId): Response
    {
        Gate::authorize('moderateCourse');

        $course = Database::fetchOne(
            'SELECT c.*, u.name AS instructor_name, u.email AS instructor_email, r.name AS reviewer_name
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN users r ON r.id = c.reviewed_by
             WHERE c.id = ?
             LIMIT 1',
            [(int) $courseId]
        );

        if ($course === null) {
            abort_http(404);
        }

        $course['lessons'] = Database::fetchAll(
            'SELECT * FROM lessons WHERE course_id = ? ORDER BY lesson_order ASC, id ASC',
            [(int) $course['id']]
        );

        return View::render('admin.courses.show', [
            'course' => $course,
            'statuses' => self::STATUSES,
        ]);
    }

    public function approve(Request $request, string $courseId): Response
    {
        Gate::authorize('moderateCourse');

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }

        $now = date('Y-m-d H:i:s');
        $adminId = (int) (Session::user()['id'] ?? 0);

        $updated = Database::execute(
            "UPDATE courses
             SET status = 'published', rejection_reason = NULL, reviewed_by = ?, reviewed_at = ?, approved_at = ?, updated_at = ?
             WHERE id = ? AND status = 'pending_approval'",
            [$adminId, $now, $now, $now, (int) $course['id']]
        );

        if ($updated === 0) {
            return Response::redirect(Router::route('admin.courses.show', (int) $course['id']))
                ->withFlash('error', 'Course ini tidak sedang menunggu review, jadi tidak bisa diproses.');
        }

        Audit::record('admin.course_approved', $request, [
            'course_id' => (int) $course['id'],
            'title' => (string) $course['title'],
        ]);

        return Response::redirect(Router::route('admin.courses.index'))
            ->withFlash('success', "Course \"{$course['title']}\" diterbitkan dan tampil di katalog.");
    }

    public function reject(Request $request, string $courseId): Response
    {
        Gate::authorize('moderateCourse');

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }

        $reason = trim((string) $request->post('reason', ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return Response::redirect(Router::route('admin.courses.show', (int) $course['id']))
                ->withErrors(['reason' => 'Alasan penolakan wajib diisi antara 5 hingga 500 karakter.'])
                ->withInput();
        }

        $now = date('Y-m-d H:i:s');
        $adminId = (int) (Session::user()['id'] ?? 0);

        $updated = Database::execute(
            "UPDATE courses
             SET status = 'rejected', rejection_reason = ?, reviewed_by = ?, reviewed_at = ?, updated_at = ?
             WHERE id = ? AND status = 'pending_approval'",
            [$reason, $adminId, $now, $now, (int) $course['id']]
        );

        if ($updated === 0) {
            return Response::redirect(Router::route('admin.courses.show', (int) $course['id']))
                ->withFlash('error', 'Course ini tidak sedang menunggu review, jadi tidak bisa diproses.');
        }

        Audit::record('admin.course_rejected', $request, [
            'course_id' => (int) $course['id'],
            'title' => (string) $course['title'],
            'reason' => $reason,
        ]);

        return Response::redirect(Router::route('admin.courses.index'))
            ->withFlash('success', "Course \"{$course['title']}\" ditolak. Alasan dikirim ke instruktur.");
    }
}
