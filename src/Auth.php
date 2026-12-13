<?php
declare(strict_types=1);

/**
 * Session-based authentication and role checks (admin / staff / manager).
 * AUTH_REQUIRED=false (default for local development) lets the unauthenticated
 * prototype frontend work; set it to true in production once the login page is added.
 */
final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) { return; }
        $https = (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('csid');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }

    public static function required(): bool
    {
        return filter_var(getenv('AUTH_REQUIRED') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    }

    public static function user(): ?array
    {
        self::start();
        return $_SESSION['user'] ?? null;
    }

    /** @param string[] $roles roles allowed to call the endpoint */
    public static function require(array $roles): ?array
    {
        if (!self::required()) { return null; }
        $u = self::user();
        if ($u === null) {
            throw new ApiException(401, 'UNAUTHENTICATED', 'Please log in first.');
        }
        if (!in_array($u['role'], $roles, true)) {
            throw new ApiException(403, 'FORBIDDEN', 'Your role is not allowed to perform this action.');
        }
        return $u;
    }
}
