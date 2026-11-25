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
use App\Core\Validator;
use App\Core\View;

final class UserController
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');
        $state = (string) $request->query('state', '');
        $page = max(1, (int) $request->query('page', 1));

        $errors = [];
        if (mb_strlen($q) > 100) {
            $errors['q'] = 'Kata kunci pencarian maksimal 100 karakter.';
        }
        if ($role !== '' && ! in_array($role, ['student', 'instructor', 'admin'], true)) {
            $errors['role'] = 'Filter peran tidak valid.';
        }
        if ($state !== '' && ! in_array($state, ['active', 'inactive'], true)) {
            $errors['state'] = 'Filter status akun tidak valid.';
        }

        if (! empty($errors)) {
            return Response::redirect(Router::route('admin.users.index'))->withErrors($errors);
        }

        $where = ['1 = 1'];
        $params = [];

        if ($q !== '') {
            $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $where[] = "(name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
            $params[] = $term;
            $params[] = $term;
        }
        if ($role !== '') {
            $where[] = 'role = ?';
            $params[] = $role;
        }
        if ($state !== '') {
            $where[] = 'is_active = ?';
            $params[] = $state === 'active' ? 1 : 0;
        }

        $sql = 'SELECT * FROM users WHERE ' . implode(' AND ', $where) . ' ORDER BY name ASC, id ASC';
        $users = Database::paginate($sql, $params, 20, $page);

        return View::render('admin.users.index', [
            'users' => $users,
            'filters' => [
                'q' => $q !== '' ? $q : null,
                'role' => $role !== '' ? $role : null,
                'state' => $state !== '' ? $state : null,
            ],
        ]);
    }

    public function deactivate(Request $request, string $userId): Response
    {
        $target = Database::fetchOne('SELECT * FROM users WHERE id = ? LIMIT 1', [(int) $userId]);
        if ($target === null) {
            abort_http(404);
        }

        Gate::authorize('changeUserStatus', $target);

        if ((bool) $target['is_active']) {
            Database::execute(
                'UPDATE users SET is_active = 0, remember_token = ?, updated_at = ? WHERE id = ?',
                [Validator::randomAlnum(60), date('Y-m-d H:i:s'), (int) $target['id']]
            );
            Session::revokeUserSessions((int) $target['id']);
            Audit::record('admin.user_deactivated', $request, [
                'target_id' => (int) $target['id'],
                'target_email' => (string) $target['email'],
            ]);
        }

        return Response::redirect($request->referer() ?: Router::route('admin.users.index'))
            ->withFlash('success', "Akun {$target['email']} dinonaktifkan dan semua sesinya diakhiri.");
    }

    public function activate(Request $request, string $userId): Response
    {
        $target = Database::fetchOne('SELECT * FROM users WHERE id = ? LIMIT 1', [(int) $userId]);
        if ($target === null) {
            abort_http(404);
        }

        Gate::authorize('changeUserStatus', $target);

        if (! (bool) $target['is_active']) {
            Database::execute(
                'UPDATE users SET is_active = 1, updated_at = ? WHERE id = ?',
                [date('Y-m-d H:i:s'), (int) $target['id']]
            );
            Audit::record('admin.user_activated', $request, [
                'target_id' => (int) $target['id'],
                'target_email' => (string) $target['email'],
            ]);
        }

        return Response::redirect($request->referer() ?: Router::route('admin.users.index'))
            ->withFlash('success', "Akun {$target['email']} diaktifkan kembali.");
    }
}
