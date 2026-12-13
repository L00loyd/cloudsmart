# CloudSmart Inventory - PHP backend + PostgreSQL (Neon)

```
public/            document root (HTML/CSS/JS frontend + api/index.php front controller)
src/               Http.php, Database.php, Validator.php, Auth.php, Controllers/
database/          schema.sql, seed.sql
scripts/           create_user.php
tests/             api_test.sh, dev-router.php
Dockerfile         Render (Docker runtime) image
```

## Run locally
1. Create a Neon (or local PostgreSQL) database and copy `.env.example` to `.env` with your `DATABASE_URL`.
2. `psql "$DATABASE_URL" -f database/schema.sql -f database/seed.sql`
3. `php -S 127.0.0.1:8080 -t public tests/dev-router.php`  -> open http://127.0.0.1:8080
4. `bash tests/api_test.sh` runs the API tests (23 checks).
5. Optional users: `php scripts/create_user.php admin1 'Admin#12345' "Admin One" admin` and set `AUTH_REQUIRED=true`.

## Deploy on Render
New Web Service -> connect the GitHub repo -> Runtime: Docker -> add env vars `DATABASE_URL`, `AUTH_REQUIRED`
-> health check path `/api/health`.

## API summary
| Method | Path | Purpose | Roles |
|---|---|---|---|
| GET | /api/health | service + DB check | any |
| POST | /api/auth/login, /api/auth/logout; GET /api/auth/me | FR1 | any |
| GET | /api/dashboard | totals + low-stock list (FR7) | all |
| GET | /api/categories, /api/suppliers | drop-down data | all |
| GET | /api/products?search=&category_id=&low_stock=1&page=&per_page= | list/search (FR2, FR5) | all |
| GET | /api/products/{id} | one product | all |
| POST | /api/products | create (FR3) | admin, staff |
| PUT | /api/products/{id} | update details (FR4) | admin |
| DELETE | /api/products/{id} | remove from active inventory (FR4) | admin |
| POST | /api/stock-movements | stock IN/OUT (FR6) | admin, staff |
| GET | /api/stock-movements?product_id= | history | all |
