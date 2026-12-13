-- CloudSmart Inventory - PostgreSQL schema (Neon)
-- Run once:  psql "$DATABASE_URL" -f database/schema.sql

BEGIN;

CREATE TABLE IF NOT EXISTS users (
    id             SERIAL PRIMARY KEY,
    username       VARCHAR(50)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    full_name      VARCHAR(100) NOT NULL,
    role           VARCHAR(10)  NOT NULL CHECK (role IN ('admin', 'staff', 'manager')),
    created_at     TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS categories (
    id    SERIAL PRIMARY KEY,
    name  VARCHAR(60) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS suppliers (
    id             SERIAL PRIMARY KEY,
    name           VARCHAR(100) NOT NULL UNIQUE,
    contact_email  VARCHAR(120),
    phone          VARCHAR(30)
);

CREATE TABLE IF NOT EXISTS products (
    id             SERIAL PRIMARY KEY,
    sku            VARCHAR(40)    NOT NULL,
    name           VARCHAR(150)   NOT NULL,
    category_id    INTEGER        NOT NULL REFERENCES categories(id),
    supplier_id    INTEGER        NOT NULL REFERENCES suppliers(id),
    unit_price     NUMERIC(10,2)  NOT NULL CHECK (unit_price >= 0),
    stock_qty      INTEGER        NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),   -- FR6 / NFR2: never negative
    reorder_level  INTEGER        NOT NULL DEFAULT 0 CHECK (reorder_level >= 0),
    is_active      BOOLEAN        NOT NULL DEFAULT TRUE,                       -- FR4: soft delete
    created_at     TIMESTAMPTZ    NOT NULL DEFAULT now(),
    updated_at     TIMESTAMPTZ    NOT NULL DEFAULT now()
);

-- FR3 / NFR2: SKU must be unique among active products, regardless of letter case.
-- (A removed product releases its SKU, but its row and stock history are kept.)
CREATE UNIQUE INDEX IF NOT EXISTS ux_products_sku_lower ON products (LOWER(sku)) WHERE is_active;
CREATE INDEX IF NOT EXISTS ix_products_active   ON products (is_active);
CREATE INDEX IF NOT EXISTS ix_products_category ON products (category_id);
CREATE INDEX IF NOT EXISTS ix_products_supplier ON products (supplier_id);

CREATE TABLE IF NOT EXISTS stock_movements (
    id             SERIAL PRIMARY KEY,
    product_id     INTEGER     NOT NULL REFERENCES products(id),
    movement_type  VARCHAR(3)  NOT NULL CHECK (movement_type IN ('IN', 'OUT')),
    quantity       INTEGER     NOT NULL CHECK (quantity > 0),
    stock_after    INTEGER     NOT NULL CHECK (stock_after >= 0),
    note           VARCHAR(255),
    created_by     INTEGER     REFERENCES users(id),
    created_at     TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ix_movements_product ON stock_movements (product_id, created_at DESC);

COMMIT;
