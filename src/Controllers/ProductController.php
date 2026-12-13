<?php
declare(strict_types=1);

final class ProductController
{
    private const SELECT = 'SELECT p.id, p.sku, p.name, p.category_id, c.name AS category,
                                   p.supplier_id, s.name AS supplier, p.unit_price, p.stock_qty,
                                   p.reorder_level, p.created_at, p.updated_at
                            FROM products p
                            JOIN categories c ON c.id = p.category_id
                            JOIN suppliers  s ON s.id = p.supplier_id';

    /** Convert a DB row to the JSON shape returned by the API. */
    public static function shape(array $r): array
    {
        $stock = (int)$r['stock_qty'];
        $reorder = (int)$r['reorder_level'];
        return [
            'id'            => (int)$r['id'],
            'sku'           => $r['sku'],
            'name'          => $r['name'],
            'category_id'   => (int)$r['category_id'],
            'category'      => $r['category'],
            'supplier_id'   => (int)$r['supplier_id'],
            'supplier'      => $r['supplier'],
            'unit_price'    => (float)$r['unit_price'],
            'stock_qty'     => $stock,
            'reorder_level' => $reorder,
            'status'        => $stock === 0 ? 'OUT_OF_STOCK' : ($stock <= $reorder ? 'LOW_STOCK' : 'IN_STOCK'),
            'created_at'    => $r['created_at'],
            'updated_at'    => $r['updated_at'],
        ];
    }

    /** GET /products?search=&category_id=&low_stock=1&page=1&per_page=100  (FR2, FR5, FR7) */
    public static function index(Request $req): never
    {
        Auth::require(['admin', 'staff', 'manager']);
        $where = ['p.is_active = TRUE'];
        $args = [];

        $search = trim((string)($req->query['search'] ?? ''));
        if ($search !== '') {
            $where[] = "(p.name ILIKE :q1 ESCAPE '!' OR p.sku ILIKE :q2 ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $args[':q1'] = $like;          // PDO (native prepares) does not allow re-using one named parameter
            $args[':q2'] = $like;
        }
        if (isset($req->query['category_id']) && ctype_digit((string)$req->query['category_id'])) {
            $where[] = 'p.category_id = :cat';
            $args[':cat'] = (int)$req->query['category_id'];
        }
        if (filter_var($req->query['low_stock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $where[] = 'p.stock_qty <= p.reorder_level';
        }

        $page = max(1, (int)($req->query['page'] ?? 1));
        $per = min(200, max(1, (int)($req->query['per_page'] ?? 100)));
        $pdo = Database::pdo();

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM products p WHERE ' . implode(' AND ', $where));
        $cnt->execute($args);
        $total = (int)$cnt->fetchColumn();

        $st = $pdo->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $where) .
            ' ORDER BY p.name ASC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
        $st->execute($args);
        Response::ok(array_map([self::class, 'shape'], $st->fetchAll()), 200,
            ['total' => $total, 'page' => $page, 'per_page' => $per]);
    }

    /** GET /products/{id} */
    public static function show(Request $req, int $id): never
    {
        Auth::require(['admin', 'staff', 'manager']);
        Response::ok(self::shape(self::find($id)));
    }

    /** POST /products  (FR3) */
    public static function create(Request $req): never
    {
        $user = Auth::require(['admin', 'staff']);
        $in = $req->json();
        $v = new Validator();
        $d = [
            'sku'           => $v->sku($in),
            'name'          => $v->str($in, 'name', 2, 150),
            'category_id'   => $v->int($in, 'category_id', 1),
            'supplier_id'   => $v->int($in, 'supplier_id', 1),
            'unit_price'    => $v->money($in, 'unit_price'),
            'stock_qty'     => $v->int($in, 'stock_qty', 0),
            'reorder_level' => $v->int($in, 'reorder_level', 0),
        ];
        $v->check();
        self::assertRefs($d['category_id'], $d['supplier_id']);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO products (sku, name, category_id, supplier_id, unit_price, stock_qty, reorder_level)
                                 VALUES (:sku, :name, :cat, :sup, :price, :stock, :reorder) RETURNING id');
            $st->execute([':sku' => $d['sku'], ':name' => $d['name'], ':cat' => $d['category_id'], ':sup' => $d['supplier_id'],
                          ':price' => $d['unit_price'], ':stock' => $d['stock_qty'], ':reorder' => $d['reorder_level']]);
            $id = (int)$st->fetchColumn();

            if ($d['stock_qty'] > 0) {   // audit trail for opening stock
                $pdo->prepare("INSERT INTO stock_movements (product_id, movement_type, quantity, stock_after, note, created_by)
                               VALUES (:p, 'IN', :q, :q, 'Initial stock', :u)")
                    ->execute([':p' => $id, ':q' => $d['stock_qty'], ':u' => $user['id'] ?? null]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;                      // duplicate SKU (23505) is mapped to HTTP 409 by the global handler
        }
        Response::ok(self::shape(self::find($id)), 201);
    }

    /** PUT /products/{id}  (FR4). Stock quantity is NOT editable here - use /stock-movements. */
    public static function update(Request $req, int $id): never
    {
        Auth::require(['admin']);
        self::find($id);
        $in = $req->json();
        $v = new Validator();
        if (array_key_exists('stock_qty', $in)) {
            $v->fail('stock_qty', 'stock_qty cannot be edited directly. Record a stock movement instead.');
        }
        $d = [
            'sku'           => $v->sku($in),
            'name'          => $v->str($in, 'name', 2, 150),
            'category_id'   => $v->int($in, 'category_id', 1),
            'supplier_id'   => $v->int($in, 'supplier_id', 1),
            'unit_price'    => $v->money($in, 'unit_price'),
            'reorder_level' => $v->int($in, 'reorder_level', 0),
        ];
        $v->check();
        self::assertRefs($d['category_id'], $d['supplier_id']);

        Database::pdo()->prepare('UPDATE products SET sku=:sku, name=:name, category_id=:cat, supplier_id=:sup,
                                  unit_price=:price, reorder_level=:reorder, updated_at=now() WHERE id=:id AND is_active')
            ->execute([':sku' => $d['sku'], ':name' => $d['name'], ':cat' => $d['category_id'], ':sup' => $d['supplier_id'],
                       ':price' => $d['unit_price'], ':reorder' => $d['reorder_level'], ':id' => $id]);
        Response::ok(self::shape(self::find($id)));
    }

    /** DELETE /products/{id}  (FR4) - soft delete keeps the stock history intact. */
    public static function delete(Request $req, int $id): never
    {
        Auth::require(['admin']);
        self::find($id);
        Database::pdo()->prepare('UPDATE products SET is_active = FALSE, updated_at = now() WHERE id = :id')
            ->execute([':id' => $id]);
        Response::ok(['id' => $id, 'deleted' => true]);
    }

    /** Fetch one active product or throw 404. */
    public static function find(int $id): array
    {
        $st = Database::pdo()->prepare(self::SELECT . ' WHERE p.id = :id AND p.is_active = TRUE');
        $st->execute([':id' => $id]);
        $row = $st->fetch();
        if (!$row) {
            throw new ApiException(404, 'NOT_FOUND', "Product $id was not found.");
        }
        return $row;
    }

    private static function assertRefs(int $categoryId, int $supplierId): void
    {
        $pdo = Database::pdo();
        $errs = [];
        foreach ([['categories', $categoryId, 'category_id'], ['suppliers', $supplierId, 'supplier_id']] as [$t, $id, $f]) {
            $st = $pdo->prepare("SELECT 1 FROM $t WHERE id = :id");
            $st->execute([':id' => $id]);
            if (!$st->fetchColumn()) { $errs[$f] = "$f does not exist."; }
        }
        if ($errs) { throw new ApiException(422, 'VALIDATION_ERROR', 'Some fields are invalid.', $errs); }
    }
}
