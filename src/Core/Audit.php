<?php

declare(strict_types=1);

namespace App\Core;

final class Audit
{
    public static function record(string $eventType, ?Request $request = null, array $payload = [], ?int $userId = null): void
    {
        $request ??= Request::capture();
        $resolvedUserId = $userId ?? (Session::user()['id'] ?? null);
        $jsonPayload = empty($payload)
            ? '{}'
            : (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            Database::execute(
                'INSERT INTO audit_logs (user_id, event_type, ip_address, user_agent, payload, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $resolvedUserId !== null ? (int) $resolvedUserId : null,
                    $eventType,
                    substr($request->ip(), 0, 45),
                    substr($request->userAgent(), 0, 500),
                    $jsonPayload,
                    date('Y-m-d H:i:s'),
                    date('Y-m-d H:i:s'),
                ]
            );
        } catch (\Throwable) {
        }
    }
}
