-- Sample reference data + the three demo products used in the frontend prototype.
BEGIN;

INSERT INTO categories (name) VALUES ('Laptop'), ('Desktop'), ('Monitor'), ('Peripheral')
ON CONFLICT (name) DO NOTHING;

INSERT INTO suppliers (name, contact_email, phone) VALUES
  ('Dell',     'sales@dell.example',     '+60-3-0000-0001'),
  ('HP',       'sales@hp.example',       '+60-3-0000-0002'),
  ('Lenovo',   'sales@lenovo.example',   '+60-3-0000-0003'),
  ('Logitech', 'sales@logitech.example', '+60-3-0000-0004')
ON CONFLICT (name) DO NOTHING;

INSERT INTO products (sku, name, category_id, supplier_id, unit_price, stock_qty, reorder_level) VALUES
  ('DL-5440',  'Dell Latitude 5440',  (SELECT id FROM categories WHERE name='Laptop'),     (SELECT id FROM suppliers WHERE name='Dell'),     4299.00, 12, 5),
  ('HP-PD400', 'HP ProDesk 400 G9',   (SELECT id FROM categories WHERE name='Desktop'),    (SELECT id FROM suppliers WHERE name='HP'),       3199.00,  4, 5),
  ('LG-C920',  'Logitech C920',       (SELECT id FROM categories WHERE name='Peripheral'), (SELECT id FROM suppliers WHERE name='Logitech'),   279.00,  0, 2)
ON CONFLICT DO NOTHING;

INSERT INTO stock_movements (product_id, movement_type, quantity, stock_after, note)
SELECT id, 'IN', stock_qty, stock_qty, 'Opening balance' FROM products
WHERE stock_qty > 0 AND NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.product_id = products.id);

COMMIT;
