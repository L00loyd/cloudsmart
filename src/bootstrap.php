<?php
declare(strict_types=1);

require __DIR__ . '/Http.php';
require __DIR__ . '/Database.php';
require __DIR__ . '/Validator.php';
require __DIR__ . '/Auth.php';
foreach (glob(__DIR__ . '/Controllers/*.php') as $f) { require $f; }

// Local development convenience: read KEY=VALUE pairs from .env (Render uses real env vars).
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line[0] === '#' || !str_contains($line, '=')) { continue; }
        [$k, $v] = explode('=', $line, 2);
        if (getenv(trim($k)) === false) { putenv(trim($k) . '=' . trim($v, " \t\"'")); }
    }
}

ini_set('display_errors', '0');          // never leak stack traces to clients
ini_set('log_errors', '1');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Optional CORS (only needed if the frontend is hosted on a different origin).
$origin = getenv('CORS_ORIGIN');
if ($origin) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Vary: Origin');
}

set_exception_handler(function (Throwable $e): void {
    if ($e instanceof ApiException) {
        Response::error($e->status, $e->errorCode, $e->getMessage(), $e->details);
    }
    if ($e instanceof PDOException) {
        $state = (string)$e->getCode();
        if ($state === '23505') {
            Response::error(409, 'DUPLICATE_SKU', 'A product with this SKU already exists.');
        }
        if ($state === '23514') {
            Response::error(422, 'CONSTRAINT_VIOLATION', 'The data violates a database rule (e.g. negative quantity).');
        }
        if ($state === '23503') {
            Response::error(409, 'REFERENCE_ERROR', 'A referenced record does not exist or is still in use.');
        }
        error_log('DB error [' . $state . ']: ' . $e->getMessage());
        Response::error(503, 'DATABASE_UNAVAILABLE', 'The database is temporarily unavailable. Please retry.');
    }
    error_log('Unhandled: ' . $e);
    Response::error(500, 'SERVER_ERROR', 'Unexpected server error.');
});
