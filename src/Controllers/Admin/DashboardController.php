<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class DashboardController
{
    public const SECURITY_EVENTS = [
        'auth.lockout',
        'auth.login_failed',
        'auth.login_blocked_inactive',
        'auth.session_terminated_inactive',
        'auth.inactive_session_terminated',
        'auth.password_reset_failed',
        'access.role_denied',
        'access.stream_denied',
        'file.upload_rejected',
        'security.csrf_rejected',
    ];

    public function index(Request $request): Response
    {
        $pendingCount = (int) Database::fetchScalar("SELECT COUNT(*) FROM courses WHERE status = 'pending_approval'");
        $pendingCourses = Database::fetchAll(
            "SELECT c.*, u.name AS instructor_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons_count
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             WHERE c.status = 'pending_approval'
             ORDER BY c.updated_at ASC, c.id ASC
             LIMIT 5"
        );

        $inactiveUsers = (int) Database::fetchScalar('SELECT COUNT(*) FROM users WHERE is_active = 0');

        $ph = implode(',', array_fill(0, count(self::SECURITY_EVENTS), '?'));
        $since = date('Y-m-d H:i:s', time() - 86400);
        $params24h = array_merge(self::SECURITY_EVENTS, [$since]);

        $securityEvents24h = (int) Database::fetchScalar(
            "SELECT COUNT(*) FROM audit_logs WHERE event_type IN ({$ph}) AND created_at >= ?",
            $params24h
        );

        $recentEvents = Database::fetchAll(
            "SELECT al.*, u.email AS user_email
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE al.event_type IN ({$ph})
             ORDER BY al.id DESC
             LIMIT 8",
            self::SECURITY_EVENTS
        );

        return View::render('admin.dashboard', [
            'pendingCount' => $pendingCount,
            'pendingCourses' => $pendingCourses,
            'inactiveUsers' => $inactiveUsers,
            'securityEvents24h' => $securityEvents24h,
            'recentEvents' => $recentEvents,
        ]);
    }
}
