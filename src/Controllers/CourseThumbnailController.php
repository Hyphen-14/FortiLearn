<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CourseAccessService;
use App\Services\FileUploadService;

final class CourseThumbnailController
{
    public function show(Request $request, string $courseId): Response
    {
        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }

        if (! CourseAccessService::isAccessibleBy($course, Session::user())) {
            abort_http(404);
        }

        $diskPath = FileUploadService::toDiskPath($course['thumbnail'] ?? null);
        if ($diskPath === null) {
            abort_http(404);
        }

        $fullPath = FileUploadService::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $diskPath);
        if (! is_file($fullPath)) {
            abort_http(404);
        }

        $mime = str_ends_with($diskPath, '.png') ? 'image/png' : 'image/jpeg';
        $bytes = (string) file_get_contents($fullPath);

        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
