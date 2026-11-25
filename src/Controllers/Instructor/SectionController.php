<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\CourseAccessService;

final class SectionController
{
    public function store(Request $request, string $courseId): Response
    {
        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }
        Gate::authorize('updateCourse', $course);

        $title = trim((string) $request->post('title', ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withErrors(['title' => 'Judul bab wajib antara 3 hingga 150 karakter.'])
                ->withInput();
        }

        CourseAccessService::flagForReReview($course, $request, 'section_added');

        $maxOrder = (int) Database::fetchScalar('SELECT COALESCE(MAX(section_order), 0) FROM sections WHERE course_id = ?', [(int) $course['id']]);
        $now = date('Y-m-d H:i:s');

        Database::insert(
            'INSERT INTO sections (course_id, title, section_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
            [(int) $course['id'], $title, $maxOrder + 1, $now, $now]
        );

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Bab baru berhasil ditambahkan.');
    }

    public function update(Request $request, string $sectionId): Response
    {
        $section = Database::fetchOne('SELECT * FROM sections WHERE id = ? LIMIT 1', [(int) $sectionId]);
        if ($section === null) {
            abort_http(404);
        }

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $section['course_id']]);
        if ($course === null) {
            abort_http(404);
        }
        Gate::authorize('updateCourse', $course);

        $title = trim((string) $request->post('title', ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withErrors(['title' => 'Judul bab wajib antara 3 hingga 150 karakter.']);
        }

        CourseAccessService::flagForReReview($course, $request, 'section_renamed');

        Database::execute(
            'UPDATE sections SET title = ?, updated_at = ? WHERE id = ?',
            [$title, date('Y-m-d H:i:s'), (int) $section['id']]
        );

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Judul bab diperbarui.');
    }

    public function destroy(Request $request, string $sectionId): Response
    {
        $section = Database::fetchOne('SELECT * FROM sections WHERE id = ? LIMIT 1', [(int) $sectionId]);
        if ($section === null) {
            abort_http(404);
        }

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $section['course_id']]);
        if ($course === null) {
            abort_http(404);
        }
        Gate::authorize('updateCourse', $course);

        Database::execute('UPDATE lessons SET section_id = NULL WHERE section_id = ?', [(int) $section['id']]);
        Database::execute('DELETE FROM sections WHERE id = ?', [(int) $section['id']]);

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Bab dihapus. Materi di dalamnya tetap tersimpan.');
    }
}
