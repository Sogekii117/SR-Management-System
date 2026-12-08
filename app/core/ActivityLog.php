<?php

namespace App\Core;

/**
 * Append-only activity trail for important actions.
 */
class ActivityLog
{
    public static function record(
        string $action,
        ?string $entityType = null,
        int|string|null $entityId = null,
        ?string $details = null
    ): void {
        $stmt = Database::connection()->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            Auth::id(),
            $action,
            $entityType,
            $entityId !== null ? (int) $entityId : null,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
