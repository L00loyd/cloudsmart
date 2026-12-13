<?php
// Local dev only:  php -S 127.0.0.1:8080 -t public tests/dev-router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/api')) { require __DIR__ . '/../public/api/index.php'; return true; }
return false;
