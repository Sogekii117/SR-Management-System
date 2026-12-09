<?php

namespace App\Core;

/**
 * Authentication state for the current request.
 */
class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get('user_id');
            if ($id) {
                $stmt = Database::connection()->prepare(
                    'SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1'
                );
                $stmt->execute([$id]);
                self::$user = $stmt->fetch() ?: null;
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function role(): ?string
    {
        $user = self::user();
        return $user ? (string) $user['role'] : null;
    }

    public static function isOwner(): bool
    {
        return self::role() === 'owner';
    }

    public static function isAdmin(): bool
    {
        return Permission::atLeast(self::role(), 'admin');
    }

    /** Whether the current user may access a route. */
    public static function can(string $route): bool
    {
        return Permission::allows(self::role(), $route);
    }

    public static function attempt(string $username, string $password): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            Session::regenerate();
            Session::put('user_id', (int) $user['id']);
            Database::connection()
                ->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
                ->execute([$user['id']]);
            self::$user = $user;
            self::$loaded = true;
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        Session::forget('user_id');
        Session::regenerate();
        self::$user = null;
        self::$loaded = true;
    }
}
