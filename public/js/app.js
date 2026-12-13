/* CloudSmart Inventory - frontend logic connected to the PHP REST API (/api). */
const API = "/api";

// ---------- helpers ----------
async function api(path, options = {}) {
    const opts = { credentials: "same-origin", headers: {}, ...options };
    if (opts.body !== undefined) {
        opts.headers["Content-Type"] = "application/json";
        opts.body = JSON.stringify(opts.body);
    }
    let res;
    try {
        res = await fetch(API + path, opts);
    } catch (e) {
        throw { code: "NETWORK_ERROR", message: "Cannot reach the server. Check your connection and try again.", status: 0 };
    }
    let json = null;
    try { json = await res.json(); } catch (e) { /* non-JSON response */ }
    if (!res.ok || !json || json.success === false) {
        const err = (json && json.error) || { code: "SERVER_ERROR", message: "Unexpected server response." };
        throw { ...err, status: res.status };
    }
    return json;
}

function esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

function showMessage(elementId, text, type) {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.textContent = text;
    el.className = `message ${type}`;
    setTimeout(() => { el.className = "message"; }, 4000);
}

// Turn an API error into a readable message (includes field errors for 422).
function errorText(e) {
    if (e.details && e.code === "VALIDATION_ERROR") {
        return "Error: " + Object.values(e.details).join(" ");
    }
    return "Error: " + e.message;
}

function fillSelect(select, items, placeholder) {
    select.innerHTML = `<option value="">${placeholder}</option>` +
        items.map(i => `<option value="${i.id}">${esc(i.name)}</option>`).join("");
}

const page = document.body.getAttribute("data-page");

/* ================= PAGE: DASHBOARD ================= */
async function initDashboard() {
    const tbody = document.getElementById("lowStockTable");
    try {
        const { data } = await api("/dashboard");
        document.getElementById("totalProducts").textContent = data.total_products;
        document.getElementById("totalUnits").textContent = data.total_units;
        document.getElementById("lowStockCount").textContent = data.low_stock_count;

        if (data.low_stock.length === 0) {
            tbody.innerHTML = `<tr><td colspan="4" style="text-align:center;">All products are sufficiently stocked.</td></tr>`;
            return;
        }
        tbody.innerHTML = data.low_stock.map(p => `
            <tr>
                <td>${esc(p.sku)}</td>
                <td>${esc(p.name)}</td>
                <td style="color:#c0392b; font-weight:bold;">${p.stock_qty}</td>
                <td>${p.reorder_level}</td>
            </tr>`).join("");
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="4" style="text-align:center;color:#c0392b;">${esc(e.message)}</td></tr>`;
    }
}

/* ================= PAGE: PRODUCT LIST ================= */
async function initProducts() {
    const tbody = document.getElementById("productTable");
    const searchInput = document.getElementById("searchInput");
    let timer = null;

    async function load(search = "") {
        try {
            const { data } = await api("/products?search=" + encodeURIComponent(search));
            if (data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;">No products found.</td></tr>`;
                return;
            }
            tbody.innerHTML = data.map(p => {
                const cls = p.status === "OUT_OF_STOCK" ? "badge-out" : (p.status === "LOW_STOCK" ? "badge-low" : "badge-in");
                return `<tr>
                    <td>${esc(p.sku)}</td>
                    <td>${esc(p.name)}</td>
                    <td>${esc(p.category)}</td>
                    <td>${esc(p.supplier)}</td>
                    <td>RM ${p.unit_price.toFixed(2)}</td>
                    <td><span class="badge ${cls}">${p.stock_qty}</span></td>
                    <td>
                        <a class="btn btn-primary" href="add-product.html?id=${p.id}">Edit</a>
                        <button class="btn btn-danger" data-delete="${p.id}">Delete</button>
                    </td>
                </tr>`;
            }).join("");
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;color:#c0392b;">${esc(e.message)}</td></tr>`;
        }
    }

    // Delete with confirmation (FR4)
    tbody.addEventListener("click", async (ev) => {
        const btn = ev.target.closest("[data-delete]");
        if (!btn) return;
        if (!confirm("Are you sure you want to delete this product? This action cannot be undone.")) return;
        try {
            await api("/products/" + btn.dataset.delete, { method: "DELETE" });
            load(searchInput.value);
        } catch (e) {
            alert(errorText(e));
        }
    });

    // Search (FR5) - debounced so we do not call the API on every keystroke
    searchInput.addEventListener("input", (e) => {
        clearTimeout(timer);
        timer = setTimeout(() => load(e.target.value), 250);
    });

    load();
}

/* ================= PAGE: ADD / EDIT PRODUCT ================= */
async function initAddProduct() {
    const form = document.getElementById("addProductForm");
    const editId = new URLSearchParams(location.search).get("id");
    const $ = id => document.getElementById(id);

    try {
        const [cats, sups] = await Promise.all([api("/categories"), api("/suppliers")]);
        fillSelect($("category"), cats.data, "Select Category");
        fillSelect($("supplier"), sups.data, "Select Supplier");
    } catch (e) {
        showMessage("formMessage", errorText(e), "error");
    }

    if (editId) {                       // edit mode: load product and lock stock field
        document.querySelector("h2").textContent = "Edit Product";
        form.querySelector("button[type=submit]").textContent = "Save Changes";
        $("initialStock").disabled = true;
        $("initialStock").required = false;
        try {
            const { data: p } = await api("/products/" + editId);
            $("productName").value = p.name;
            $("sku").value = p.sku;
            $("category").value = p.category_id;
            $("supplier").value = p.supplier_id;
            $("price").value = p.unit_price;
            $("reorderLevel").value = p.reorder_level;
            $("initialStock").value = p.stock_qty;
        } catch (e) {
            showMessage("formMessage", errorText(e), "error");
        }
    }

    form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const body = {
            name: $("productName").value.trim(),
            sku: $("sku").value.trim(),
            category_id: parseInt($("category").value),
            supplier_id: parseInt($("supplier").value),
            unit_price: parseFloat($("price").value),
            reorder_level: parseInt($("reorderLevel").value),
        };
        try {
            if (editId) {
                await api("/products/" + editId, { method: "PUT", body });
                showMessage("formMessage", "Success: Product updated successfully!", "success");
            } else {
                body.stock_qty = parseInt($("initialStock").value);
                await api("/products", { method: "POST", body });
                showMessage("formMessage", "Success: Product added successfully!", "success");
                form.reset();
            }
        } catch (err) {
            showMessage("formMessage",
                err.code === "DUPLICATE_SKU" ? "Error: SKU already exists in the system." : errorText(err), "error");
        }
    });
}

/* ================= PAGE: STOCK MANAGEMENT ================= */
async function initStock() {
    const select = document.getElementById("productSelect");
    const form = document.getElementById("stockForm");

    async function loadProducts(keep) {
        try {
            const { data } = await api("/products");
            select.innerHTML = `<option value="">Select a product...</option>` +
                data.map(p => `<option value="${p.id}">${esc(p.name)} (Current: ${p.stock_qty})</option>`).join("");
            if (keep) select.value = keep;
        } catch (e) {
            showMessage("formMessage", errorText(e), "error");
        }
    }
    loadProducts();

    form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const type = document.getElementById("movementType").value;
        const qty = parseInt(document.getElementById("quantity").value);
        try {
            const { data } = await api("/stock-movements", {
                method: "POST",
                body: { product_id: parseInt(select.value), type, quantity: qty },
            });
            showMessage("formMessage", `Success: ${type} of ${qty} units recorded for ${data.product_name}.`, "success");
            form.reset();
            loadProducts();
        } catch (err) {
            showMessage("formMessage", errorText(err), "error");   // e.g. INSUFFICIENT_STOCK (FR6)
        }
    });
}

({ "dashboard": initDashboard, "products": initProducts, "add-product": initAddProduct, "stock": initStock }[page] || (() => {}))();
