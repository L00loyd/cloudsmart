<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$req = new Request();

if ($req->method === 'OPTIONS') { http_response_code(204); exit; }

// method, path pattern, handler
$routes = [
    ['GET',    '#^/health$#',                 fn() => HealthController::check($req)],
    ['POST',   '#^/auth/login$#',             fn() => AuthController::login($req)],
    ['POST',   '#^/auth/logout$#',            fn() => AuthController::logout($req)],
    ['GET',    '#^/auth/me$#',                fn() => AuthController::me($req)],
    ['GET',    '#^/dashboard$#',              fn() => DashboardController::summary($req)],
    ['GET',    '#^/categories$#',             fn() => LookupController::list('categories')],
    ['GET',    '#^/suppliers$#',              fn() => LookupController::list('suppliers')],
    ['GET',    '#^/products$#',               fn() => ProductController::index($req)],
    ['POST',   '#^/products$#',               fn() => ProductController::create($req)],
    ['GET',    '#^/products/(\d+)$#',         fn($id) => ProductController::show($req, (int)$id)],
    ['PUT',    '#^/products/(\d+)$#',         fn($id) => ProductController::update($req, (int)$id)],
    ['DELETE', '#^/products/(\d+)$#',         fn($id) => ProductController::delete($req, (int)$id)],
    ['GET',    '#^/stock-movements$#',        fn() => StockController::index($req)],
    ['POST',   '#^/stock-movements$#',        fn() => StockController::create($req)],
];

$pathMatched = false;
foreach ($routes as [$method, $pattern, $handler]) {
    if (preg_match($pattern, $req->path, $m)) {
        $pathMatched = true;
        if ($method === $req->method) {
            array_shift($m);
            $handler(...$m);
        }
    }
}
if ($pathMatched) {
    Response::error(405, 'METHOD_NOT_ALLOWED', "Method {$req->method} is not allowed for {$req->path}.");
}
Response::error(404, 'ROUTE_NOT_FOUND', "No endpoint at {$req->path}.");
