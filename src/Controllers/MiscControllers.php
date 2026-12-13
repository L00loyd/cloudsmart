<?php
declare(strict_types=1);

final class LookupController
{
    /** GET /categories and GET /suppliers - fill the form drop-downs. */
    public static function list(string $table): never
    {
        Auth::require(['admin', 'staff', 'manager']);
        $rows = Database::pdo()->query("SELECT id, name FROM $table ORDER BY name")->fetchAll();   // $table is a fixed literal from the router
        Response::ok(array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $rows));
    }
}

final class DashboardController
{
    /** GET /dashboard - totals and the low-stock list (FR7). */
    public static function summary(Request $req): never
    {
        Auth::require(['admin', 'staff', 'manager']);
        $pdo = Database::pdo();
        $t = $pdo->query("SELECT COUNT(*) AS products, COALESCE(SUM(stock_qty),0) AS units,
                                 COALESCE(SUM(stock_qty*unit_price),0) AS value,
                                 COUNT(*) FILTER (WHERE stock_qty <= reorder_level) AS low,
                                 COUNT(*) FILTER (WHERE stock_qty = 0) AS out_of_stock
                          FROM products WHERE is_active")->fetch();
        $low = $pdo->query("SELECT id, sku, name, stock_qty, reorder_level FROM products
                            WHERE is_active AND stock_qty <= reorder_level ORDER BY stock_qty ASC, name ASC LIMIT 50")->fetchAll();
        Response::ok([
            'total_products'    => (int)$t['products'],
            'total_units'       => (int)$t['units'],
            'inventory_value'   => (float)$t['value'],
            'low_stock_count'   => (int)$t['low'],
            'out_of_stock_count'=> (int)$t['out_of_stock'],
            'low_stock'         => array_map(fn($r) => [
                'id' => (int)$r['id'], 'sku' => $r['sku'], 'name' => $r['name'],
                'stock_qty' => (int)$r['stock_qty'], 'reorder_level' => (int)$r['reorder_level'],
            ], $low),
        ]);
    }
}

final class AuthController
{
    /** POST /auth/login (FR1) */
    public static function login(Request $req): never
    {
        $in = $req->json();
        $username = is_string($in['username'] ?? null) ? trim($in['username']) : '';
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        if ($username === '' || $password === '') {
            throw new ApiException(422, 'VALIDATION_ERROR', 'Username and password are required.');
        }
        $st = Database::pdo()->prepare('SELECT id, username, full_name, role, password_hash FROM users WHERE username = :u');
        $st->execute([':u' => $username]);
        $u = $st->fetch();
        // Always run password_verify so timing does not reveal whether the user exists.
        $hash = $u['password_hash'] ?? '$2y$10$r.sbs.TfYulix30Jonij7eHQKQlSpfU8nTO/tsJBENieHGBuFSHVS';
        if (!password_verify($password, $hash) || !$u) {
            throw new ApiException(401, 'INVALID_CREDENTIALS', 'Incorrect username or password.');
        }
        Auth::start();
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'], 'role' => $u['role']];
        Response::ok($_SESSION['user']);
    }

    /** POST /auth/logout (FR1) */
    public static function logout(Request $req): never
    {
        Auth::start();
        $_SESSION = [];
        session_destroy();
        Response::ok(['logged_out' => true]);
    }

    /** GET /auth/me */
    public static function me(Request $req): never
    {
        $u = Auth::user();
        if (!$u) { throw new ApiException(401, 'UNAUTHENTICATED', 'Not logged in.'); }
        Response::ok($u);
    }
}

final class HealthController
{
    /** GET /health - used by Render health checks and for demonstrating the DB connection. */
    public static function check(Request $req): never
    {
        Database::pdo()->query('SELECT 1');
        Response::ok(['status' => 'ok', 'database' => 'connected', 'time' => gmdate('c')]);
    }
}
