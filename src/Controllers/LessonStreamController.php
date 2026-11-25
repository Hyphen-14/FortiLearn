<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CourseAccessService;
use App\Services\DummyMediaGenerator;
use App\Services\FileUploadService;

final class LessonStreamController
{
    private const CHUNK_SIZE = 8192;

    public function show(Request $request, string $courseId, string $lessonId): Response
    {
        $course = Database::fetchOne(
            'SELECT c.*, u.name AS instructor_name FROM courses c JOIN users u ON u.id = c.instructor_id WHERE c.id = ? LIMIT 1',
            [(int) $courseId]
        );
        $lesson = Database::fetchOne('SELECT * FROM lessons WHERE id = ? LIMIT 1', [(int) $lessonId]);

        if ($course === null || $lesson === null) {
            abort_http(404);
        }

        return $this->serve($request, $course, $lesson);
    }

    public function showBySlug(Request $request, string $slug, string $lessonId): Response
    {
        $course = Database::fetchOne(
            'SELECT c.*, u.name AS instructor_name FROM courses c JOIN users u ON u.id = c.instructor_id WHERE c.slug = ? LIMIT 1',
            [$slug]
        );
        $lesson = Database::fetchOne('SELECT * FROM lessons WHERE id = ? LIMIT 1', [(int) $lessonId]);

        if ($course === null || $lesson === null) {
            abort_http(404);
        }

        return $this->serve($request, $course, $lesson);
    }

    private function serve(Request $request, array $course, array $lesson): Response
    {
        if ((int) $lesson['course_id'] !== (int) $course['id']) {
            abort_http(404);
        }

        $user = Session::user();
        if ($user === null) {
            abort_http(403);
        }

        if (! CourseAccessService::isAccessibleBy($course, $user) || ! CourseAccessService::lessonIsReleasedTo($course, $lesson, $user)) {
            abort_http(404);
        }

        if (! Gate::allows('viewContent', $course, $user)) {
            Audit::record('access.stream_denied', $request, [
                'course_id' => (int) $course['id'],
                'lesson_id' => (int) $lesson['id'],
            ]);
            abort_http(403, 'Anda belum terdaftar pada kelas ini.');
        }

        $diskPath = $this->resolveDiskPath($course, $lesson);
        if ($diskPath === null) {
            abort_http(404);
        }

        $absolute = FileUploadService::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $diskPath);
        if (! is_file($absolute)) {
            abort_http(404);
        }

        $size = (int) filesize($absolute);
        $mime = ($lesson['content_type'] ?? 'video') === 'pdf' ? 'application/pdf' : 'video/mp4';

        [$start, $end, $status] = $this->parseRange($request->header('Range'), $size);
        if ($status === 416) {
            return new Response('', 416, ['Content-Range' => "bytes */{$size}"]);
        }

        $length = $end - $start + 1;
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $safeName = $this->safeFilename($lesson);

        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => $disposition . '; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($status === 206) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        return Response::stream(static function () use ($absolute, $start, $length): void {
            $handle = fopen($absolute, 'rb');
            if ($handle === false) {
                return;
            }
            fseek($handle, $start);
            $remaining = $length;
            while ($remaining > 0 && ! feof($handle)) {
                $chunk = fread($handle, min(self::CHUNK_SIZE, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
                if (PHP_SAPI !== 'cli' && ob_get_level() > 0) {
                    ob_flush();
                }
                if (PHP_SAPI !== 'cli') {
                    flush();
                }
            }
            fclose($handle);
        }, $status, $headers);
    }

    private function resolveDiskPath(array $course, array $lesson): ?string
    {
        $uploaded = FileUploadService::toDiskPath($lesson['file_path'] ?? null);
        if ($uploaded !== null) {
            return $uploaded;
        }

        $filePath = (string) ($lesson['file_path'] ?? '');
        if (preg_match('#^private/courses/[A-Za-z0-9_\-]+\.(mp4|pdf)$#', $filePath) === 1) {
            return DummyMediaGenerator::ensureLessonMediaExists($course, $lesson);
        }

        return null;
    }

    /** @return array{0:int,1:int,2:int} */
    private function parseRange(?string $header, int $size): array
    {
        if ($header === null || $size === 0) {
            return [0, max($size - 1, 0), 200];
        }

        if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) !== 1 || ($m[1] === '' && $m[2] === '')) {
            return [0, $size - 1, 200];
        }

        if ($m[1] === '') {
            $length = (int) $m[2];
            if ($length === 0) {
                return [0, 0, 416];
            }
            $start = max($size - $length, 0);
            $end = $size - 1;
        } else {
            $start = (int) $m[1];
            $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        }

        if ($start > $end || $start >= $size) {
            return [0, 0, 416];
        }

        return [$start, $end, 206];
    }

    private function safeFilename(array $lesson): string
    {
        $ext = ($lesson['content_type'] ?? 'video') === 'pdf' ? '.pdf' : '.mp4';
        $name = (string) (($lesson['original_filename'] ?? '') !== '' ? $lesson['original_filename'] : ('modul-' . (int) $lesson['id'] . $ext));

        return preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $name) ?? ('modul' . $ext);
    }
}
