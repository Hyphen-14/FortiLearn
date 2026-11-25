<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\CourseAccessService;
use App\Services\FileUploadService;
use InvalidArgumentException;

final class LessonController
{
    public function store(Request $request, string $courseId): Response
    {
        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }
        Gate::authorize('updateCourse', $course);

        $title = trim((string) $request->post('title', ''));
        $contentType = (string) $request->post('content_type', '');
        $rawSectionId = $request->post('section_id');
        $rawDuration = $request->post('duration_minutes');

        $errors = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 200) {
            $errors['title'] = 'Judul materi wajib antara 3 hingga 200 karakter.';
        }
        if (! in_array($contentType, ['video', 'pdf'], true)) {
            $errors['content_type'] = 'Tipe materi harus video atau pdf.';
        }

        $sectionId = null;
        if ($rawSectionId !== null && $rawSectionId !== '') {
            $sec = Database::fetchOne(
                'SELECT id FROM sections WHERE id = ? AND course_id = ? LIMIT 1',
                [(int) $rawSectionId, (int) $course['id']]
            );
            if ($sec === null) {
                $errors['section_id'] = 'Bab yang dipilih tidak valid untuk course ini.';
            } else {
                $sectionId = (int) $sec['id'];
            }
        }

        $durationMinutes = 0;
        if ($rawDuration !== null && $rawDuration !== '') {
            if (filter_var($rawDuration, FILTER_VALIDATE_INT) === false || (int) $rawDuration < 0 || (int) $rawDuration > 600) {
                $errors['duration_minutes'] = 'Durasi materi harus berupa angka antara 0 hingga 600 menit.';
            } else {
                $durationMinutes = (int) $rawDuration;
            }
        }

        if (! $request->hasFile('file')) {
            $errors['file'] = 'Berkas materi wajib diunggah.';
        }

        if (! empty($errors)) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withErrors($errors)
                ->withInput();
        }

        $uploader = new FileUploadService();
        $fileData = (array) $request->file('file');

        try {
            $stored = $uploader->storeSecureLessonFile($fileData, $contentType);
        } catch (InvalidArgumentException $e) {
            $clientName = (string) ($fileData['name'] ?? '');
            Audit::record('file.upload_rejected', $request, [
                'slot' => $contentType,
                'course_id' => (int) $course['id'],
                'reason' => $e->getMessage(),
                'client_filename' => substr(preg_replace('/[^\x20-\x7E]/', '?', $clientName) ?? '', 0, 100),
            ]);

            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        CourseAccessService::flagForReReview($course, $request, 'lesson_added');

        $maxOrder = (int) Database::fetchScalar('SELECT COALESCE(MAX(lesson_order), 0) FROM lessons WHERE course_id = ?', [(int) $course['id']]);
        $now = date('Y-m-d H:i:s');

        Database::insert(
            'INSERT INTO lessons (course_id, section_id, title, lesson_order, content_type, file_path, original_filename, duration_seconds, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $course['id'],
                $sectionId,
                $title,
                $maxOrder + 1,
                $contentType,
                $stored['file_path'],
                $stored['original_filename'],
                $durationMinutes * 60,
                $now,
                $now,
            ]
        );

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Materi "' . $title . '" berhasil diunggah dengan aman.');
    }

    public function destroy(Request $request, string $lessonId): Response
    {
        $lesson = Database::fetchOne('SELECT * FROM lessons WHERE id = ? LIMIT 1', [(int) $lessonId]);
        if ($lesson === null) {
            abort_http(404);
        }

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $lesson['course_id']]);
        if ($course === null) {
            abort_http(404);
        }

        Gate::authorize('updateCourse', $course);

        $uploader = new FileUploadService();
        $uploader->delete($lesson['file_path'] ?? null);
        Database::execute('DELETE FROM lessons WHERE id = ?', [(int) $lesson['id']]);

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Materi berhasil dihapus.');
    }

    public function directUpload(Request $request, string $courseId): Response
    {
        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            return Response::json(['error' => 'Course tidak ditemukan.'], 404);
        }
        Gate::authorize('updateCourse', $course);

        $type = (string) $request->post('type', '');
        if (! in_array($type, ['video', 'pdf'], true) || ! $request->hasFile('file')) {
            return Response::json(['error' => 'Berkas dan tipe unggahan wajib diisi.'], 422);
        }

        try {
            $uploader = new FileUploadService();
            $result = $uploader->storeSecureLessonFile((array) $request->file('file'), $type);

            return Response::json(['status' => 'success', 'file' => $result]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }
}
