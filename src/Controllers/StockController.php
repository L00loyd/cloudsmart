<?php
declare(strict_types=1);

final class StockController
{
    /** POST /stock-movements  (FR6) - atomic stock-in / stock-out that can never go negative. */
    public static function create(Request $req): never
    {
        $user = Auth::require(['admin', 'staff']);
        $in = $req->json();
        $v = new Validator();
        $productId = $v->int($in, 'product_id', 1);
        $type = $v->enum($in, 'type', ['IN', 'OUT']);
        $qty = $v->int($in, 'quantity', 1, 100000);
        $note = $v->str($in, 'note', 1, 255, false);
        $v->check();

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Row lock: two staff recording OUT at the same time cannot both succeed on the last units.
            $st = $pdo->prepare('SELECT id, name, stock_qty FROM products WHERE id = :id AND is_active FOR UPDATE');
            $st->execute([':id' => $productId]);
            $p = $st->fetch();
            if (!$p) {
                throw new ApiException(404, 'NOT_FOUND', "Product $productId was not found.");
            }
            $current = (int)$p['stock_qty'];
            $after = $type === 'IN' ? $current + $qty : $current - $qty;
            if ($after < 0) {
                throw new ApiException(409, 'INSUFFICIENT_STOCK',
                    "Cannot dispatch $qty units. Only $current in stock.", ['available' => $current, 'requested' => $qty]);
            }
            $pdo->prepare('UPDATE products SET stock_qty = :s, updated_at = now() WHERE id = :id')
                ->execute([':s' => $after, ':id' => $productId]);
            $ins = $pdo->prepare('INSERT INTO stock_movements (product_id, movement_type, quantity, stock_after, note, created_by)
                                  VALUES (:p, :t, :q, :a, :n, :u) RETURNING id, created_at');
            $ins->execute([':p' => $productId, ':t' => $type, ':q' => $qty, ':a' => $after, ':n' => $note, ':u' => $user['id'] ?? null]);
            $m = $ins->fetch();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        Response::ok([
            'id' => (int)$m['id'], 'product_id' => $productId, 'product_name' => $p['name'],
            'type' => $type, 'quantity' => $qty, 'stock_before' => $current, 'stock_after' => $after,
            'created_at' => $m['created_at'],
        ], 201);
    }

    /** GET /stock-movements?product_id=&limit=  - movement history. */
    public static function index(Request $req): never
    {
        Auth::require(['admin', 'staff', 'manager']);
        $args = [];
        $where = '';
        if (isset($req->query['product_id']) && ctype_digit((string)$req->query['product_id'])) {
            $where = 'WHERE m.product_id = :p';
            $args[':p'] = (int)$req->query['product_id'];
        }
        $limit = min(200, max(1, (int)($req->query['limit'] ?? 50)));
        $st = Database::pdo()->prepare("SELECT m.id, m.product_id, p.sku, p.name AS product_name, m.movement_type AS type,
                m.quantity, m.stock_after, m.note, m.created_at
            FROM stock_movements m JOIN products p ON p.id = m.product_id $where
            ORDER BY m.created_at DESC, m.id DESC LIMIT $limit");
        $st->execute($args);
        Response::ok(array_map(function ($r) {
            $r['id'] = (int)$r['id']; $r['product_id'] = (int)$r['product_id'];
            $r['quantity'] = (int)$r['quantity']; $r['stock_after'] = (int)$r['stock_after'];
            return $r;
        }, $st->fetchAll()));
    }
}
