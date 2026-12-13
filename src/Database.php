<?php
declare(strict_types=1);

/** Single PDO connection to the managed PostgreSQL database (Neon). */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $url = getenv('DATABASE_URL');
        if (!$url) {
            throw new RuntimeException('DATABASE_URL is not set.');
        }
        $p = parse_url($url);
        if ($p === false || !isset($p['host'], $p['path'])) {
            throw new RuntimeException('DATABASE_URL is malformed.');
        }
        parse_str($p['query'] ?? '', $q);
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $p['host'],
            $p['port'] ?? 5432,
            ltrim($p['path'], '/'),
            $q['sslmode'] ?? 'require'          // Neon requires TLS
        );
        self::$pdo = new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements -> SQL injection safe
        ]);
        return self::$pdo;
    }
}
