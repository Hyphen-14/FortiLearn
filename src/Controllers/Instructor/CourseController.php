<?php

declare(strict_types=1);

namespace App\Controllers\Instructor;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\CourseAccessService;
use App\Services\FileUploadService;
use InvalidArgumentException;

final class CourseController
{
    public function index(Request $request): Response
    {
        $instructorId = (int) (Session::user()['id'] ?? 0);
        $courses = Database::fetchAll(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_count,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollments_count
             FROM courses c
             WHERE c.instructor_id = ?
             ORDER BY c.created_at DESC, c.id DESC',
            [$instructorId]
        );

        $published = 0;
        $pending = 0;
        $students = 0;
        foreach ($courses as &$c) {
            $c['lessons_count'] = (int) $c['lessons_count'];
            $c['enrollments_count'] = (int) $c['enrollments_count'];
            $students += $c['enrollments_count'];
            if ($c['status'] === 'published') {
                $published++;
            } elseif ($c['status'] === 'pending_approval') {
                $pending++;
            }
        }
        unset($c);

        return View::render('instructor.courses.index', [
            'courses' => $courses,
            'stats' => [
                'total' => count($courses),
                'published' => $published,
                'pending' => $pending,
                'students' => $students,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return View::render('instructor.courses.create');
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = $this->validateCourseInput($request);
        if (! empty($errors)) {
            return Response::redirect(Router::route('instructor.courses.create'))
                ->withErrors($errors)
                ->withInput();
        }

        $uploader = new FileUploadService();
        $thumbnailPath = null;
        if ($request->hasFile('thumbnail')) {
            try {
                $fileData = $request->file('thumbnail');
                if ($fileData !== null) {
                    $thumbnailPath = $uploader->storeSecureLessonFile($fileData, 'image')['file_path'];
                }
            } catch (InvalidArgumentException $e) {
                $this->auditRejectedUpload($request, 'thumbnail', $e);

                return Response::redirect(Router::route('instructor.courses.create'))
                    ->withErrors(['thumbnail' => $e->getMessage()])
                    ->withInput();
            }
        }

        $userId = (int) (Session::user()['id'] ?? 0);
        $slug = $this->uniqueSlug($data['title']);
        $now = date('Y-m-d H:i:s');

        $courseId = Database::insert(
            'INSERT INTO courses (instructor_id, category, title, slug, description, price, thumbnail, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $data['category'],
                $data['title'],
                $slug,
                $data['description'],
                $data['price'],
                $thumbnailPath,
                'draft',
                $now,
                $now,
            ]
        );

        return Response::redirect(Router::route('instructor.courses.edit', $courseId))
            ->withFlash('success', 'Course berhasil dibuat sebagai draft. Tambahkan bab dan materi pembelajaran di bawah ini.');
    }

    public function edit(Request $request, string $courseId): Response
    {
        $course = $this->findCourseOr404((int) $courseId);
        Gate::authorize('updateCourse', $course);

        $sections = Database::fetchAll(
            'SELECT * FROM sections WHERE course_id = ? ORDER BY section_order ASC, id ASC',
            [(int) $course['id']]
        );
        $lessons = Database::fetchAll(
            'SELECT * FROM lessons WHERE course_id = ? ORDER BY lesson_order ASC, id ASC',
            [(int) $course['id']]
        );

        $lessonsBySection = [];
        $looseLessons = [];
        foreach ($lessons as $lesson) {
            if ($lesson['section_id'] !== null) {
                $lessonsBySection[(int) $lesson['section_id']][] = $lesson;
            } else {
                $looseLessons[] = $lesson;
            }
        }

        foreach ($sections as &$sec) {
            $sec['lessons'] = $lessonsBySection[(int) $sec['id']] ?? [];
        }
        unset($sec);

        $course['sections'] = $sections;
        $course['lessons'] = $lessons;

        return View::render('instructor.courses.edit', [
            'course' => $course,
            'looseLessons' => $looseLessons,
        ]);
    }

    public function update(Request $request, string $courseId): Response
    {
        $course = $this->findCourseOr404((int) $courseId);
        Gate::authorize('updateCourse', $course);

        [$data, $errors] = $this->validateCourseInput($request);
        if (! empty($errors)) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withErrors($errors)
                ->withInput();
        }

        $uploader = new FileUploadService();
        $newThumbnail = null;
        if ($request->hasFile('thumbnail')) {
            try {
                $fileData = $request->file('thumbnail');
                if ($fileData !== null) {
                    $newThumbnail = $uploader->storeSecureLessonFile($fileData, 'image')['file_path'];
                }
            } catch (InvalidArgumentException $e) {
                $this->auditRejectedUpload($request, 'thumbnail', $e);

                return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                    ->withErrors(['thumbnail' => $e->getMessage()])
                    ->withInput();
            }
        }

        $wasPublished = ($course['status'] ?? '') === 'published';
        CourseAccessService::flagForReReview($course, $request, 'metadata');

        $finalThumbnail = $course['thumbnail'] ?? null;
        if ($newThumbnail !== null) {
            $uploader->delete($course['thumbnail'] ?? null);
            $finalThumbnail = $newThumbnail;
        }

        Database::execute(
            'UPDATE courses SET title = ?, category = ?, description = ?, price = ?, thumbnail = ?, updated_at = ? WHERE id = ?',
            [
                $data['title'],
                $data['category'],
                $data['description'],
                $data['price'],
                $finalThumbnail,
                date('Y-m-d H:i:s'),
                (int) $course['id'],
            ]
        );

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', $wasPublished
                ? 'Metadata diperbarui. Course dikirim ulang ke admin dan tidak tampil di katalog sampai disetujui lagi.'
                : 'Metadata course berhasil diperbarui.');
    }

    public function submit(Request $request, string $courseId): Response
    {
        $course = $this->findCourseOr404((int) $courseId);
        Gate::authorize('updateCourse', $course);

        if (! in_array((string) $course['status'], ['draft', 'rejected'], true)) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withFlash('error', 'Hanya course berstatus draft atau ditolak yang dapat diajukan.');
        }

        $lessonCount = (int) Database::fetchScalar('SELECT COUNT(*) FROM lessons WHERE course_id = ?', [(int) $course['id']]);
        if ($lessonCount === 0) {
            return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
                ->withFlash('error', 'Tambahkan minimal satu materi sebelum mengajukan course.');
        }

        Database::execute(
            'UPDATE courses SET status = ?, updated_at = ? WHERE id = ?',
            ['pending_approval', date('Y-m-d H:i:s'), (int) $course['id']]
        );

        return Response::redirect(Router::route('instructor.courses.edit', (int) $course['id']))
            ->withFlash('success', 'Course diajukan ke admin untuk ditinjau.');
    }

    public function destroy(Request $request, string $courseId): Response
    {
        $course = $this->findCourseOr404((int) $courseId);
        Gate::authorize('deleteCourse', $course);

        $hasEnrollments = (int) Database::fetchScalar('SELECT COUNT(*) FROM enrollments WHERE course_id = ?', [(int) $course['id']]) > 0;
        if ($hasEnrollments) {
            Audit::record('course.delete_blocked', $request, ['course_id' => (int) $course['id']]);

            return Response::redirect(Router::route('instructor.courses.index'))
                ->withFlash('error', 'Course tidak dapat dihapus karena sudah memiliki siswa terdaftar.');
        }

        $uploader = new FileUploadService();
        $lessons = Database::fetchAll('SELECT file_path FROM lessons WHERE course_id = ?', [(int) $course['id']]);
        foreach ($lessons as $l) {
            $uploader->delete($l['file_path'] ?? null);
        }
        $uploader->delete($course['thumbnail'] ?? null);

        Database::execute('DELETE FROM courses WHERE id = ?', [(int) $course['id']]);

        return Response::redirect(Router::route('instructor.courses.index'))
            ->withFlash('success', 'Course beserta seluruh materinya berhasil dihapus.');
    }

    private function findCourseOr404(int $id): array
    {
        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [$id]);
        if ($course === null) {
            abort_http(404);
        }

        return $course;
    }

    /**
     * @return array{0: array{title:string, category:string, description:string, price:float}, 1: array<string, string>}
     */
    private function validateCourseInput(Request $request): array
    {
        $title = trim((string) $request->post('title', ''));
        $category = trim((string) $request->post('category', ''));
        $description = trim((string) $request->post('description', ''));
        $rawPrice = $request->post('price');

        $errors = [];
        if (mb_strlen($title) < 5 || mb_strlen($title) > 200) {
            $errors['title'] = 'Judul course wajib antara 5 hingga 200 karakter.';
        }
        if (! in_array($category, CourseAccessService::CATEGORIES, true)) {
            $errors['category'] = 'Kategori course tidak valid.';
        }
        if (mb_strlen($description) < 10 || mb_strlen($description) > 5000) {
            $errors['description'] = 'Deskripsi course wajib antara 10 hingga 5000 karakter.';
        }
        if ($rawPrice === null || $rawPrice === '' || ! is_numeric($rawPrice) || (float) $rawPrice < 0 || (float) $rawPrice > 50000000) {
            $errors['price'] = 'Harga course harus berupa angka valid (0 - Rp 50.000.000).';
        }

        return [[
            'title' => $title,
            'category' => $category,
            'description' => $description,
            'price' => round(max(0.0, (float) $rawPrice), 2),
        ], $errors];
    }

    private function uniqueSlug(string $title): string
    {
        $base = Validator::slugify($title);

        return $base . '-' . strtolower(Validator::randomAlnum(6));
    }

    private function auditRejectedUpload(Request $request, string $slot, InvalidArgumentException $e): void
    {
        $name = (string) ($request->file($slot)['name'] ?? '');
        Audit::record('file.upload_rejected', $request, [
            'slot' => $slot,
            'reason' => $e->getMessage(),
            'client_filename' => substr(preg_replace('/[^\x20-\x7E]/', '?', $name) ?? '', 0, 100),
        ]);
    }
}
