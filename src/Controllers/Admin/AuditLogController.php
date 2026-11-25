<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;

final class AuditLogController
{
    public function index(Request $request): Response
    {
        $typeRows = Database::fetchAll('SELECT DISTINCT event_type FROM audit_logs ORDER BY event_type ASC');
        $eventTypes = array_values(array_map(static fn (array $r): string => (string) $r['event_type'], $typeRows));

        $event = trim((string) $request->query('event', ''));
        $rawSecurity = $request->query('security');
        $securityOnly = in_array($rawSecurity, [true, 1, '1', 'true'], true);

        if ($event !== '' && ! in_array($event, $eventTypes, true)) {
            return Response::redirect(Router::route('admin.audit-logs.index'))
                ->withErrors(['event' => 'Filter jenis event tidak valid.']);
        }

        $where = ['1 = 1'];
        $params = [];

        if ($event !== '') {
            $where[] = 'al.event_type = ?';
            $params[] = $event;
        }
        if ($securityOnly) {
            $ph = implode(',', array_fill(0, count(DashboardController::SECURITY_EVENTS), '?'));
            $where[] = "al.event_type IN ({$ph})";
            $params = array_merge($params, DashboardController::SECURITY_EVENTS);
        }

        $page = max(1, (int) $request->query('page', 1));
        $sql = 'SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY al.id DESC';

        $logs = Database::paginate($sql, $params, 25, $page);

        return View::render('admin.audit-logs.index', [
            'logs' => $logs,
            'eventTypes' => $eventTypes,
            'filters' => [
                'event' => $event !== '' ? $event : null,
                'security' => $securityOnly,
            ],
        ]);
    }
}
