#!/usr/bin/env bash
# Black-box API tests. Usage: BASE=http://127.0.0.1:8080/api bash tests/api_test.sh
BASE=${BASE:-http://127.0.0.1:8080/api}
pass=0; fail=0
t() { # name, expected_status, method, path, [json]
  local name="$1" exp="$2" m="$3" p="$4" body="$5" out code
  if [ -n "$body" ]; then out=$(curl -s -w '\n%{http_code}' -X "$m" -H 'Content-Type: application/json' -d "$body" "$BASE$p")
  else out=$(curl -s -w '\n%{http_code}' -X "$m" "$BASE$p"); fi
  code=${out##*$'\n'}; LAST=${out%$'\n'*}
  if [ "$code" = "$exp" ]; then pass=$((pass+1)); printf 'PASS  %-46s %s %s -> %s\n' "$name" "$m" "$p" "$code"
  else fail=$((fail+1)); printf 'FAIL  %-46s %s %s -> %s (expected %s)\n      %s\n' "$name" "$m" "$p" "$code" "$exp" "$LAST"; fi
}
t "Health check / DB connected"            200 GET  /health
t "List categories"                        200 GET  /categories
t "List products (Read)"                   200 GET  /products
t "Search by SKU (FR5)"                    200 GET  "/products?search=dl-54"
t "Create product (Create)"                201 POST /products '{"sku":"tst-001","name":"Test Keyboard","category_id":4,"supplier_id":4,"unit_price":99.9,"stock_qty":10,"reorder_level":3}'
ID=$(echo "$LAST" | sed -n 's/.*"id":\([0-9]*\).*/\1/p' | head -1)
t "Duplicate SKU rejected (FR3)"           409 POST /products '{"sku":"TST-001","name":"Another","category_id":4,"supplier_id":4,"unit_price":10,"stock_qty":1,"reorder_level":1}'
t "Validation: bad price / missing name"   422 POST /products '{"sku":"X1","unit_price":-5,"category_id":4,"supplier_id":4,"stock_qty":1,"reorder_level":1}'
t "Validation: unknown category"           422 POST /products '{"sku":"X2","name":"Foo","category_id":999,"supplier_id":4,"unit_price":5,"stock_qty":1,"reorder_level":1}'
t "Invalid JSON body"                      400 POST /products '{bad json'
t "Read one product"                       200 GET  /products/$ID
t "Update product (Update)"                200 PUT  /products/$ID '{"sku":"TST-001","name":"Test Keyboard v2","category_id":4,"supplier_id":4,"unit_price":109.9,"reorder_level":4}'
t "Direct stock edit blocked"              422 PUT  /products/$ID '{"stock_qty":500,"sku":"TST-001","name":"Test Keyboard v2","category_id":4,"supplier_id":4,"unit_price":109.9,"reorder_level":4}'
t "Stock OUT within balance (FR6)"         201 POST /stock-movements "{\"product_id\":$ID,\"type\":\"OUT\",\"quantity\":4}"
t "Stock OUT beyond balance rejected"      409 POST /stock-movements "{\"product_id\":$ID,\"type\":\"OUT\",\"quantity\":7}"
t "Stock IN"                               201 POST /stock-movements "{\"product_id\":$ID,\"type\":\"IN\",\"quantity\":20}"
t "Invalid movement type"                  422 POST /stock-movements "{\"product_id\":$ID,\"type\":\"MOVE\",\"quantity\":1}"
t "Movement history"                       200 GET  "/stock-movements?product_id=$ID"
t "Dashboard summary (FR7)"                200 GET  /dashboard
t "Delete product (Delete)"                200 DELETE /products/$ID
t "Deleted product not found"              404 GET  /products/$ID
t "Unknown product id"                     404 GET  /products/99999
t "Unknown route"                          404 GET  /nothing
t "Wrong method"                           405 DELETE /products
echo "-----"; echo "Passed: $pass  Failed: $fail"; [ "$fail" -eq 0 ]
