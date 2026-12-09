<?php

namespace App\Core;

/**
 * Central role-based authorization.
 *
 * Roles form a strict hierarchy: owner > admin > staff. Every protected route
 * has a minimum role in app/config/permissions.php; routes that are not listed
 * fall back to the conservative default (staff) and are still logged-in only.
 */
class Permission
{
    /** Higher number = more privileges. */
    private const RANK = [
        'staff' => 1,
        'admin' => 2,
        'owner' => 3,
    ];

    /** @var array<string, string>|null */
    private static ?array $matrix = null;

    /** @return array<string, string> route => minimum role */
    public static function matrix(): array
    {
        if (self::$matrix === null) {
            self::$matrix = require BASE_PATH . '/app/config/permissions.php';
        }
        return self::$matrix;
    }

    public static function rank(string $role): int
    {
        return self::RANK[$role] ?? 0;
    }

    /** Minimum role required for a route (defaults to staff for unknown routes). */
    public static function required(string $route): string
    {
        return self::matrix()[$route] ?? 'staff';
    }

    /** Whether a role may access a route. A missing/unknown role is always denied. */
    public static function allows(?string $role, string $route): bool
    {
        if ($role === null || $role === '') {
            return false;
        }
        $rank = self::rank($role);
        $requiredRank = self::rank(self::required($route));
        return $rank > 0 && $requiredRank > 0 && $rank >= $requiredRank;
    }

    /** Whether a role satisfies at least the given named role. */
    public static function atLeast(?string $role, string $minimum): bool
    {
        $rank = self::rank((string) $role);
        $minimumRank = self::rank($minimum);
        return $rank > 0 && $minimumRank > 0 && $rank >= $minimumRank;
    }
}
