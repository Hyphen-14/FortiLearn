<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;

final class ReviewController
{
    public function store(Request $request, string $courseId): Response
    {
        $user = Session::user();
        if ($user === null) {
            return Response::redirect(Router::route('login'));
        }

        $course = Database::fetchOne('SELECT * FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null || ($course['status'] ?? '') !== 'published') {
            abort_http(404);
        }

        if (! user_has_enrolled((int) $course['id'], (int) $user['id'])) {
            return Response::redirect(Router::route('catalog.show', $course['slug']))
                ->withFlash('error', 'Hanya siswa yang sudah membeli course ini yang dapat memberi ulasan.');
        }

        $rawRating = $request->post('rating');
        $rawComment = (string) ($request->post('comment', '') ?? '');

        $errors = [];
        if (filter_var($rawRating, FILTER_VALIDATE_INT) === false || (int) $rawRating < 1 || (int) $rawRating > 5) {
            $errors['rating'] = 'Rating wajib berupa angka antara 1 hingga 5.';
        }
        if (mb_strlen($rawComment) > 1000) {
            $errors['comment'] = 'Ulasan maksimal 1000 karakter.';
        }

        if (! empty($errors)) {
            return Response::redirect(Router::route('catalog.show', $course['slug']) . '#reviews')
                ->withErrors($errors)
                ->withInput();
        }

        $rating = (int) $rawRating;
        $cleanComment = trim(strip_tags($rawComment));
        $commentVal = $cleanComment !== '' ? $cleanComment : null;
        $now = date('Y-m-d H:i:s');

        $existing = Database::fetchOne(
            'SELECT id FROM reviews WHERE course_id = ? AND user_id = ? LIMIT 1',
            [(int) $course['id'], (int) $user['id']]
        );

        if ($existing !== null) {
            Database::execute(
                'UPDATE reviews SET rating = ?, comment = ?, updated_at = ? WHERE id = ?',
                [$rating, $commentVal, $now, (int) $existing['id']]
            );
        } else {
            Database::insert(
                'INSERT INTO reviews (user_id, course_id, rating, comment, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [(int) $user['id'], (int) $course['id'], $rating, $commentVal, $now, $now]
            );
        }

        return Response::redirect(Router::route('catalog.show', $course['slug']) . '#reviews')
            ->withFlash('success', 'Terima kasih! Ulasan Anda telah disimpan.');
    }

    public function destroy(Request $request, string $courseId): Response
    {
        $user = Session::user();
        if ($user === null) {
            return Response::redirect(Router::route('login'));
        }

        $course = Database::fetchOne('SELECT id, slug FROM courses WHERE id = ? LIMIT 1', [(int) $courseId]);
        if ($course === null) {
            abort_http(404);
        }

        Database::execute(
            'DELETE FROM reviews WHERE course_id = ? AND user_id = ?',
            [(int) $course['id'], (int) $user['id']]
        );

        return Response::redirect(Router::route('catalog.show', $course['slug']) . '#reviews')
            ->withFlash('success', 'Ulasan Anda telah dihapus.');
    }
}
