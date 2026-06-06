<?php
// edit_invoice.php
// Single-file invoice editor with product search + instant add + discount modal for NEW items + save.
// Requires: db_connect.php (must set up $conn as mysqli connection)

ini_set('display_errors', 0); // keep JSON clean for AJAX responses
error_reporting(E_ALL);

session_start();
include 'db_connect.php'; // must provide $conn (mysqli)

// Helper: return clean JSON and exit
function json_exit($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit();
}

// ----------------------
// AJAX endpoints
// ----------------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ajax_action = $_REQUEST['ajax_action'] ?? null;

if ($ajax_action !== null) {
    // ---------- SEARCH PRODUCTS (GET)
    if ($method === 'GET' && $ajax_action === 'search_products') {
        $q = trim($_GET['query'] ?? '');
        $out = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $stmt = $conn->prepare("SELECT product_id, name, sku, retail_price, wholesale_price, list_price, stock FROM products WHERE name LIKE ? OR sku LIKE ? ORDER BY name LIMIT 40");
            if (!$stmt) json_exit(['success' => false, 'error' => $conn->error], 500);
            $stmt->bind_param('ss', $like, $like);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $r['retail_price'] = floatval($r['retail_price']);
                $r['wholesale_price'] = floatval($r['wholesale_price']);
                $r['list_price'] = floatval($r['list_price']);
                $out[] = $r;
            }
            $stmt->close();
        }
        json_exit(['success' => true, 'products' => $out]);
    }

    // ---------- CREATE PRODUCT (POST)
    if ($method === 'POST' && $ajax_action === 'create_product') {
        $name = trim($_POST['name'] ?? '');
        $name_urdu = trim($_POST['name_urdu'] ?? '');
        $sku = trim($_POST['sku'] ?? '');
        $retail_price = isset($_POST['retail_price']) ? floatval($_POST['retail_price']) : 0.0;
        $wholesale_price = isset($_POST['wholesale_price']) ? floatval($_POST['wholesale_price']) : $retail_price;
        $list_price = isset($_POST['list_price']) ? floatval($_POST['list_price']) : $retail_price;
        $stock = isset($_POST['stock']) ? intval($_POST['stock']) : 0;
        $category_name = trim($_POST['category'] ?? '');
        $supplier_name = trim($_POST['supplier'] ?? '');

        if ($name === '') json_exit(['success' => false, 'error' => 'Missing product name'], 400);

        $conn->begin_transaction();
        try {
            // If exists by exact name, return it (mark existing = true)
            $chk = $conn->prepare("SELECT product_id, sku, retail_price, wholesale_price, list_price FROM products WHERE name = ? LIMIT 1");
            $chk->bind_param('s', $name);
            $chk->execute();
            $res = $chk->get_result();
            if ($res && $res->num_rows) {
                $row = $res->fetch_assoc();
                $chk->close();
                $conn->rollback();
                json_exit([
                    'success' => true,
                    'existing' => true,
                    'product_id' => intval($row['product_id']),
                    'name' => $name,
                    'sku' => $row['sku'],
                    'retail_price' => floatval($row['retail_price']),
                    'wholesale_price' => floatval($row['wholesale_price']),
                    'list_price' => floatval($row['list_price'])
                ]);
            }
            $chk->close();

            // category create if needed
            $category_id = null;
            if ($category_name !== '') {
                $s = $conn->prepare("SELECT category_id FROM categories WHERE category_name = ? LIMIT 1");
                $s->bind_param('s', $category_name);
                $s->execute();
                $rs = $s->get_result();
                if ($rs && $rs->num_rows) {
                    $category_id = intval($rs->fetch_assoc()['category_id']);
                } else {
                    $ins = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
                    $ins->bind_param('s', $category_name);
                    $ins->execute();
                    $category_id = intval($conn->insert_id);
                    $ins->close();
                }
                $s->close();
            }

            // SKU fallback
            if ($sku === '') {
                $tmp_sku = 'TMP-' . time();
                $sku_to_insert = $tmp_sku;
            } else {
                $sku_to_insert = preg_replace('/[^a-z0-9\-]/i', '', $sku);
            }

            // Insert product
            if ($category_id !== null) {
                $ins = $conn->prepare("INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, list_price, stock, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param('sssddidi', $name, $name_urdu, $sku_to_insert, $retail_price, $wholesale_price, $list_price, $stock, $category_id);
            } else {
                $ins = $conn->prepare("INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, list_price, stock) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param('sssdddi', $name, $name_urdu, $sku_to_insert, $retail_price, $wholesale_price, $list_price, $stock);
            }
            if (!$ins || !$ins->execute()) {
                $err = $conn->error ?: ($ins ? $ins->error : 'prepare failed');
                throw new Exception('Insert failed: ' . $err);
            }
            $new_id = intval($conn->insert_id);
            $ins->close();

            // If we used tmp sku -> generate stable SKU
            if (isset($tmp_sku)) {
                $new_sku = 'SKU' . str_pad($new_id, 6, '0', STR_PAD_LEFT);
                $up = $conn->prepare("UPDATE products SET sku = ? WHERE product_id = ?");
                $up->bind_param('si', $new_sku, $new_id);
                $up->execute();
                $up->close();
                $sku_to_insert = $new_sku;
            }

            // Supplier linking optional
            if ($supplier_name !== '') {
                $s = $conn->prepare("SELECT supplier_id FROM suppliers WHERE supplier_name = ? LIMIT 1");
                $s->bind_param('s', $supplier_name);
                $s->execute();
                $rs = $s->get_result();
                if ($rs && $rs->num_rows) {
                    $supplier_id = intval($rs->fetch_assoc()['supplier_id']);
                } else {
                    $ins = $conn->prepare("INSERT INTO suppliers (supplier_name) VALUES (?)");
                    $ins->bind_param('s', $supplier_name);
                    $ins->execute();
                    $supplier_id = intval($conn->insert_id);
                    $ins->close();
                }
                $s->close();

                if (isset($supplier_id)) {
                    $link = $conn->prepare("INSERT IGNORE INTO product_suppliers (product_id, supplier_id) VALUES (?, ?)");
                    if ($link) {
                        $link->bind_param('ii', $new_id, $supplier_id);
                        $link->execute();
                        $link->close();
                    }
                }
            }

            $conn->commit();

            // Return existing=false so client knows this was newly created
            json_exit([
                'success' => true,
                'existing' => false,
                'product_id' => $new_id,
                'name' => $name,
                'sku' => $sku_to_insert,
                'retail_price' => $retail_price,
                'wholesale_price' => $wholesale_price,
                'list_price' => $list_price
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            json_exit(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ---------- SAVE INVOICE (POST)
    if ($method === 'POST' && $ajax_action === 'save_invoice') {
        // Expect form values: sale_id, paid_amount, product_id[], quantity[], price[]
        $sale_id = intval($_POST['sale_id'] ?? 0);
        if (!$sale_id) json_exit(['success' => false, 'error' => 'Missing sale_id'], 400);

        $paid_amount = floatval($_POST['paid_amount'] ?? 0);
        $product_ids = $_POST['product_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $prices = $_POST['price'] ?? [];

        // compute subtotal
        $subtotal = 0.0;
        for ($i = 0; $i < count($product_ids); $i++) {
            $p = floatval($prices[$i] ?? 0);
            $q = intval($quantities[$i] ?? 0);
            $subtotal += $p * $q;
        }
        $balance = $paid_amount - $subtotal;

        $conn->begin_transaction();
        try {
            // Revert original sale (adjust customer balance & restock)
            $stmt_orig = $conn->prepare("SELECT customer_id, balance FROM sales WHERE sale_id = ? LIMIT 1");
            $stmt_orig->bind_param('i', $sale_id);
            $stmt_orig->execute();
            $orig = $stmt_orig->get_result()->fetch_assoc();
            $stmt_orig->close();

            if ($orig) {
                $original_customer = intval($orig['customer_id']);
                $original_balance = floatval($orig['balance']);

                // Deduct previous balance
                $s1 = $conn->prepare("UPDATE customers SET account_balance = account_balance - ? WHERE customer_id = ?");
                $s1->bind_param('di', $original_balance, $original_customer);
                $s1->execute();
                $s1->close();

                // Restock previous items
                $s2 = $conn->prepare("SELECT product_id, quantity FROM sale_items WHERE sale_id = ?");
                $s2->bind_param('i', $sale_id);
                $s2->execute();
                $res_old_items = $s2->get_result();
                $s2->close();

                $s_up_stock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE product_id = ?");
                while ($it = $res_old_items->fetch_assoc()) {
                    $s_up_stock->bind_param('ii', $it['quantity'], $it['product_id']);
                    $s_up_stock->execute();
                }
                $s_up_stock->close();

                // delete old items
                $s_del = $conn->prepare("DELETE FROM sale_items WHERE sale_id = ?");
                $s_del->bind_param('i', $sale_id);
                $s_del->execute();
                $s_del->close();
            }

            // update sale totals
            $s_update_sale = $conn->prepare("UPDATE sales SET total_amount = ?, paid_amount = ?, balance = ? WHERE sale_id = ?");
            $s_update_sale->bind_param('dddi', $subtotal, $paid_amount, $balance, $sale_id);
            $s_update_sale->execute();
            $s_update_sale->close();

            // insert new items & reduce stock
            $s_ins = $conn->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, sold_price) VALUES (?, ?, ?, ?)");
            $s_decr = $conn->prepare("UPDATE products SET stock = stock - ? WHERE product_id = ?");
            for ($i = 0; $i < count($product_ids); $i++) {
                $pid = intval($product_ids[$i]);
                $qty = intval($quantities[$i]);
                $price = floatval($prices[$i]);
                if ($pid && $qty != 0) {
                    $s_ins->bind_param('iiid', $sale_id, $pid, $qty, $price);
                    $s_ins->execute();

                    $s_decr->bind_param('ii', $qty, $pid);
                    $s_decr->execute();
                }
            }
            $s_ins->close();
            $s_decr->close();

            // update customer balance (add new balance)
            if (isset($original_customer)) {
                $s_newbal = $conn->prepare("UPDATE customers SET account_balance = account_balance + ? WHERE customer_id = ?");
                $s_newbal->bind_param('di', $balance, $original_customer);
                $s_newbal->execute();
                $s_newbal->close();
            }

            $conn->commit();
            json_exit(['success' => true, 'message' => 'Invoice saved']);
        } catch (Exception $e) {
            $conn->rollback();
            json_exit(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // Unknown ajax action
    json_exit(['success' => false, 'error' => 'Unknown ajax_action'], 400);
}

// ----------------------
// Normal page render (GET without ajax_action)
// ----------------------

// Validate sale_id in GET
if (!isset($_GET['sale_id']) || !is_numeric($_GET['sale_id'])) {
    header("Location: invoices.php?status=error&message=" . urlencode("Invalid invoice ID."));
    exit();
}
$sale_id = intval($_GET['sale_id']);

// Fetch invoice header
$stmt = $conn->prepare("SELECT s.*, c.name AS customer_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.customer_id WHERE s.sale_id = ? LIMIT 1");
if (!$stmt) { die("DB error: " . $conn->error); }
$stmt->bind_param('i', $sale_id);
$stmt->execute();
$inv_res = $stmt->get_result();
$invoice = $inv_res->fetch_assoc();
$stmt->close();

if (!$invoice) {
    header("Location: invoices.php?status=error&message=" . urlencode("Invoice not found."));
    exit();
}

// 🌟 Fetch items sorted by category sort_order, then by category name, then by product name
$stmt = $conn->prepare("
    SELECT 
        si.sale_item_id, 
        si.quantity, 
        si.sold_price, 
        p.product_id, 
        p.name, 
        p.sku, 
        p.retail_price, 
        p.wholesale_price, 
        p.list_price,
        c.category_name,
        c.category_id
    FROM sale_items si 
    LEFT JOIN products p ON si.product_id = p.product_id 
    LEFT JOIN categories c ON p.category_id = c.category_id
    WHERE si.sale_id = ? 
    ORDER BY c.sort_order ASC, c.category_name ASC, p.name ASC
");
$stmt->bind_param('i', $sale_id);
$stmt->execute();
$items_result = $stmt->get_result();

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Invoice #<?php echo htmlspecialchars($sale_id); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
    /* 1. Reset the counter on the table body */
#itemsBody {
    counter-reset: rowNumber;
}

/* 2. Increment for every row */
#itemsBody tr {
    counter-increment: rowNumber;
}

/* 3. Show the number in the first <td> */
#itemsBody tr td:first-child::before {
    content: counter(rowNumber);
    color: red;
}
.suggestion{
    font-size:12px;
    margin-top:3px;
    font-weight:600;
}

    .search-results { position:absolute; z-index:1200; width:100%; max-height:300px; overflow:auto; background:#fff; border:1px solid #ddd; border-radius:4px; }
    .search-results .list-group-item { cursor:pointer; }
    .item-total { text-align:right; min-width:90px; }
    .small-muted { font-size:.9rem; color:#666; }
    /* If the input is empty (showing the placeholder) or value is 0 */

/* 1. Default State: Make the border red for all price inputs */

</style>
</head>
<body>
<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>
<div class="container my-4">
    <h1 class="mb-3">Edit Invoice #<?php echo htmlspecialchars($sale_id); ?></h1>

    <div class="row">
        <div class="col-md-5">
            <div class="card mb-3">
                <div class="card-body">
                    <label class="form-label">Search product by name or SKU</label>
                    <div class="position-relative">
                        <input id="searchInput" class="form-control" placeholder="Type product name or sku...">
                        <div id="searchResults" class="list-group search-results d-none"></div>
                    </div>
                    <div class="mt-2 small-muted">If product not found, click the red suggestion to add instantly and insert into this invoice (you'll be able to apply a discount for newly created items).</div>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <form id="invoiceForm" method="POST" action="">
                <input type="hidden" name="sale_id" value="<?php echo $sale_id; ?>">
                <div class="card">
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th style="width:90px;">Qty</th>
                                    <th style="width:130px;">Price</th>
                                    <th style="width:110px;">Total</th>
                                    <th style="width:60px;"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                                <?php while ($it = $items_result->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <?php echo htmlspecialchars($it['name']); ?>
                                        <input type="hidden" name="product_id[]" value="<?php echo intval($it['product_id']); ?>">
                                    </td>
                                <td>
    <input type="number" name="quantity[]" class="form-control form-control-sm qty" value="<?php echo intval($it['quantity']); ?>">
    <div class="suggestion"></div>
</td>
                                    <td><input type="number" step="0.01" name="price[]" class="form-control form-control-sm price" value="<?php echo ($it['sold_price'] > 0 ? number_format($it['sold_price'],2,'.','') : ''); ?>"></td>
                                    <td class="item-total">$<?php echo number_format($it['quantity'] * $it['sold_price'], 2); ?></td>
                                    <td><button type="button" class="btn btn-sm btn-danger remove-row">×</button></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td colspan="3" class="text-end"><strong>Subtotal</strong></td>
                                    <td id="subtotalCell" class="fw-bold">$0.00</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="mt-3 d-flex justify-content-between">
                    <div><button type="button" id="addEmptyRow" class="btn btn-outline-primary btn-sm d-none">Add Empty Row</button></div>
                    <div>
                        <div class="mt-3">
    <label class="form-label">Budget</label>
    <input type="number" id="budgetInput" class="form-control form-control-sm" style="width:200px;" placeholder="Enter budget amount">
</div>
                        <label class="me-2">Amount Paid</label>
                        <input type="number" step="0.01" id="paid_amount" name="paid_amount" value="<?php echo number_format($invoice['paid_amount'] ?? 0,2,'.',''); ?>" style="width:140px; display:inline-block;">
                        <button type="button" id="saveInvoice" class="btn btn-primary ms-2">Update Invoice</button>
                        <a href="invoices.php?sale_id=<?php echo $sale_id; ?>" class="btn btn-secondary ms-1">Cancel</a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Discount modal for newly created items -->
<div class="modal fade" id="instantDiscountModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="instantDiscountForm">
        <div class="modal-header">
          <h5 class="modal-title">Apply Discount to New Item</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="modal_product_id">
            <div class="mb-2"><label class="form-label">Product</label>
                <div id="modal_product_name" class="fw-bold"></div>
            </div>
            <div class="mb-2"><label class="form-label">List Price</label>
                <div id="modal_list_price" class="fw-bold"></div>
            </div>
            <div class="mb-2"><label class="form-label">Discount % (flat)</label>
                <input type="number" id="modal_discount_percent" class="form-control" value="0" min="0" max="100" step="0.01">
            </div>
            <div class="mb-2"><label class="form-label">Discounted Price</label>
                <div id="modal_discounted_price" class="fw-bold"></div>
            </div>
            <div class="mb-2"><label class="form-label">Quantity</label>
                <input type="number" id="modal_quantity" class="form-control" value="1" min="1">
            </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button id="modal_apply_btn" type="submit" class="btn btn-success">Apply & Insert</button>
        </div>
      </form>
        
    </div>
  </div>
</div>

<!-- JS -->
<script>

(function(){
    const searchInput = document.getElementById('searchInput');
    const searchResults = document.getElementById('searchResults');
    const itemsBody = document.getElementById('itemsBody');
    const subtotalCell = document.getElementById('subtotalCell');
    const saveBtn = document.getElementById('saveInvoice');

    const instantDiscountModalEl = document.getElementById('instantDiscountModal');
    let instantDiscountModal = null;

    const modalProductId = document.getElementById('modal_product_id');
    const modalProductName = document.getElementById('modal_product_name');
    const modalListPrice = document.getElementById('modal_list_price');
    const modalDiscountPercent = document.getElementById('modal_discount_percent');
    const modalDiscountedPrice = document.getElementById('modal_discounted_price');
    const modalQuantity = document.getElementById('modal_quantity');
    const modalForm = document.getElementById('instantDiscountForm');
    const budgetInput = document.getElementById('budgetInput');

if (budgetInput) {
    budgetInput.addEventListener('input', updateSuggestions);
}

    function formatMoney(n){ return '$' + (parseFloat(n||0).toFixed(2)); }

    function ensureModal() {
        if (!instantDiscountModal) {
            instantDiscountModal = new bootstrap.Modal(instantDiscountModalEl);
        }
    }

    function recalc() {
        let subtotal = 0;

        itemsBody.querySelectorAll('tr').forEach(tr => {
            const q = parseFloat(tr.querySelector('.qty')?.value) || 0;
            const p = parseFloat(tr.querySelector('.price')?.value) || 0;

            const total = q * p;
            subtotal += total;

            tr.querySelector('.item-total').textContent = formatMoney(total);
        });

        subtotalCell.textContent = formatMoney(subtotal);
    }

    document.addEventListener('input', e => {
        if (e.target.classList.contains('qty') || e.target.classList.contains('price')) {
            recalc();
            updateSuggestions();
        }
    });

   document.addEventListener('click', e => {
    if (e.target.classList.contains('remove-row')) {

        if (confirm('Are you sure you want to remove this item?')) {
            e.target.closest('tr').remove();
            recalc();
        }

    }
});

    // SEARCH
    let timer;
    searchInput.addEventListener('input', function(){
        clearTimeout(timer);
        const q = this.value.trim();

        if (q.length < 2) {
            searchResults.classList.add('d-none');
            return;
        }

        timer = setTimeout(() => {
            fetch(`?ajax_action=search_products&query=${encodeURIComponent(q)}`)
            .then(r => r.json())
            .then(data => {
                searchResults.innerHTML = '';

                if (!data.success) return;

                if (data.products.length === 0) {
                    const btn = document.createElement('button');
                    btn.className = 'list-group-item list-group-item-danger';
                    btn.textContent = `Add "${q}"`;
                    btn.onclick = () => instantAddProduct(q);
                    searchResults.appendChild(btn);
                } else {
                    data.products.forEach(p => {
                        const btn = document.createElement('button');
                        btn.className = 'list-group-item list-group-item-action';
                        btn.innerHTML = `${p.name} <small class="float-end">${formatMoney(p.retail_price)}</small>`;
                        btn.onclick = () => {
                            insertRow(p.product_id, p.name, p.retail_price);
                            searchResults.classList.add('d-none');
                            searchInput.value = '';
                        };
                        searchResults.appendChild(btn);
                    });
                }

                searchResults.classList.remove('d-none');
            });
        }, 300);
    });

    function insertRow(id, name, price, qty=1){
        const tr = document.createElement('tr');

        tr.innerHTML = `
            <td>${name}<input type="hidden" name="product_id[]" value="${id}"></td>
            <td><input type="number" class="form-control qty" name="quantity[]" value="${qty}"></td>
            <td><input type="number" class="form-control price" name="price[]" value="${price > 0 ? price : ''}"></td>
            <td class="item-total">${formatMoney(price)}</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-row">×</button></td>
        `;

        itemsBody.appendChild(tr);
        recalc();
    }

    function instantAddProduct(name){
        const fd = new FormData();
        fd.append('ajax_action', 'create_product');
        fd.append('name', name);

        fetch('', { method:'POST', body:fd })
        .then(r => r.json())
        .then(data => {

            if (data.existing) {
                insertRow(data.product_id, data.name, data.retail_price);
                return;
            }

            ensureModal();

            modalProductId.value = data.product_id;
            modalProductName.textContent = data.name;

            let lp = parseFloat(data.list_price) || 0;
            modalListPrice.textContent = formatMoney(lp);

            modalDiscountPercent.value = 0;
            modalQuantity.value = 1;
            modalDiscountedPrice.textContent = formatMoney(lp);

            instantDiscountModalEl.dataset.price = lp;

            instantDiscountModal.show();
        });
    }

    modalDiscountPercent.addEventListener('input', () => {
        const lp = parseFloat(instantDiscountModalEl.dataset.price) || 0;
        const pct = parseFloat(modalDiscountPercent.value) || 0;

        const final = lp * (1 - pct/100);
        modalDiscountedPrice.textContent = formatMoney(final);
    });

    modalForm.addEventListener('submit', function(e){
        e.preventDefault();

        const id = modalProductId.value;
        const name = modalProductName.textContent;
        const lp = parseFloat(instantDiscountModalEl.dataset.price) || 0;
        const pct = parseFloat(modalDiscountPercent.value) || 0;
        const qty = parseInt(modalQuantity.value) || 1;

        const price = lp * (1 - pct/100);

        insertRow(id, name + ` (${pct}% off)`, price, qty);

        instantDiscountModal.hide();
    });

    // SAVE
    saveBtn.onclick = function(){
        const fd = new FormData();
        fd.append('ajax_action', 'save_invoice');
        fd.append('sale_id', <?php echo $sale_id; ?>);
        fd.append('paid_amount', document.getElementById('paid_amount').value);

        document.getElementsByName('product_id[]').forEach(el => fd.append('product_id[]', el.value));
        document.getElementsByName('quantity[]').forEach(el => fd.append('quantity[]', el.value));
        document.getElementsByName('price[]').forEach(el => fd.append('price[]', el.value));

        fetch('', { method:'POST', body:fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('Saved');
                location.reload();
            } else {
                alert(data.error);
            }
        });
    };
// =======================
// 💡 BUDGET + SUGGESTION FEATURE (NEW)
// =======================

function updateSuggestions(){

    const budgetEl = document.getElementById('budgetInput');
    if(!budgetEl) return;

    const budget = parseFloat(budgetEl.value) || 0;

    let currentTotal = 0;

    const rows = itemsBody.querySelectorAll('tr');

    // STEP 1: calculate current total cart value
    rows.forEach(tr => {
        const qty = parseFloat(tr.querySelector('.qty')?.value) || 0;
        const price = parseFloat(tr.querySelector('.price')?.value) || 0;

        currentTotal += (qty * price);
    });

    // STEP 2: remaining budget
    let remaining = budget - currentTotal;

    // STEP 3: per row suggestion
    rows.forEach(tr => {

        let box = tr.querySelector('.suggestion');
        if (!box) {
            box = document.createElement('div');
            box.className = 'suggestion';
            tr.querySelector('td').appendChild(box);
        }

        const price = parseFloat(tr.querySelector('.price')?.value) || 0;

        if (!budget || price <= 0) {
            box.innerHTML = '';
            return;
        }

        // how many units can still fit in remaining budget
        let maxQty = Math.floor((remaining + (price * (parseFloat(tr.querySelector('.qty')?.value) || 0))) / price);

        if (maxQty < 0) maxQty = 0;

        const currentQty = parseInt(tr.querySelector('.qty')?.value) || 0;

        box.innerHTML = `
            <span style="color:green">Max Qty: ${maxQty}</span>
            ${currentQty > maxQty ? `<span style="color:red"> (Over by ${currentQty - maxQty})</span>` : ''}
        `;
    });
}
    recalc();
  
updateSuggestions();

})();
document.querySelectorAll('input.price').forEach(input => {

function checkPrice() {
    let value = input.value.trim();

    if (value === '' || parseFloat(value) === 0) {
        input.style.border = '1px solid red';
    } else {
        input.style.border = '';
    }
}

// Run on load
checkPrice();

// Run while typing
input.addEventListener('input', checkPrice);
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
