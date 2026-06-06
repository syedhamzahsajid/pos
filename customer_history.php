<?php
include 'db_connect.php';

// --- 1️⃣ SEARCH PRODUCT BY CUSTOMER ---
$search_results = null;
$customer_name_search = $_GET['customer_name_search'] ?? null;
$product_query = $_GET['product_query'] ?? null;

if ($customer_name_search && $product_query) {
    $customer_name_search = $conn->real_escape_string($customer_name_search);
    $product_query = $conn->real_escape_string($product_query);

    $stmt_customer = $conn->prepare("SELECT customer_id FROM customers WHERE name = ? LIMIT 1");
    $stmt_customer->bind_param("s", $customer_name_search);
    $stmt_customer->execute();
    $result_customer = $stmt_customer->get_result();

    if ($result_customer->num_rows > 0) {
        $customer_id = $result_customer->fetch_assoc()['customer_id'];

        $sql_search = "
            SELECT 
                p.name AS product_name, 
                si.quantity, 
                si.sold_price,
                si.type,
                s.sale_date
            FROM 
                sale_items si
            JOIN 
                sales s ON si.sale_id = s.sale_id
            JOIN 
                products p ON si.product_id = p.product_id
            WHERE 
                s.customer_id = ?
            AND 
                (p.name LIKE ? OR p.sku LIKE ?)
            ORDER BY 
                s.sale_date DESC;
        ";
        $stmt_search = $conn->prepare($sql_search);
        $like_query = '%' . $product_query . '%';
        $stmt_search->bind_param("iss", $customer_id, $like_query, $like_query);
        $stmt_search->execute();
        $search_results = $stmt_search->get_result();
    }
}

// --- 2️⃣ CUSTOMER HISTORY ---
$sql_customers = "SELECT customer_id, name FROM customers ORDER BY name ASC";
$result_customers = $conn->query($sql_customers);
$customers = $result_customers->fetch_all(MYSQLI_ASSOC);

$customer_id_history = $_GET['customer_id_history'] ?? null;
$customer_name_history = null;
$history_results = null;

if ($customer_id_history) {
    $customer_id_history = $conn->real_escape_string($customer_id_history);
    $res = $conn->query("SELECT name FROM customers WHERE customer_id = '$customer_id_history'");
    if ($res->num_rows > 0) {
        $customer_name_history = $res->fetch_assoc()['name'];
        $sql_history = "
            SELECT 
                p.name AS product_name, 
                si.sold_price,
                si.quantity,
                s.sale_date
            FROM 
                sales s
            JOIN 
                sale_items si ON s.sale_id = si.sale_id
            JOIN 
                products p ON si.product_id = p.product_id
            WHERE 
                s.customer_id = '$customer_id_history'
            ORDER BY 
                s.sale_date DESC;
        ";
        $history_results = $conn->query($sql_history);
    }
}

// --- 3️⃣ SIMPLE PRODUCT SEARCH (ALL CUSTOMERS) ---
$product_search_results = null;
$product_only_query = $_GET['product_only_query'] ?? null;

if ($product_only_query) {
    $product_only_query = $conn->real_escape_string($product_only_query);
    $sql_product_search = "
        SELECT 
            p.name AS product_name,
            si.quantity,
            si.sold_price,
            s.sale_date,
            c.name AS customer_name
        FROM 
            sale_items si
        JOIN 
            sales s ON si.sale_id = s.sale_id
        JOIN 
            customers c ON s.customer_id = c.customer_id
        JOIN 
            products p ON si.product_id = p.product_id
        WHERE 
            p.name LIKE '%$product_only_query%' OR p.sku LIKE '%$product_only_query%'
        ORDER BY 
            s.sale_date DESC;
    ";
    $product_search_results = $conn->query($sql_product_search);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zahid Autos | History & Search Tools</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { border: none; border-radius: 12px; transition: transform 0.2s; }
        .card-header { background: #fff; border-bottom: 1px solid #eee; border-radius: 12px 12px 0 0 !important; font-weight: bold; color: #333; }
        .btn-primary { background-color: #007bff; border: none; padding: 10px 20px; border-radius: 8px; }
        .btn-primary:hover { background-color: #0056b3; }
        .search-results { position: absolute; width: 100%; z-index: 1000; max-height: 250px; overflow-y: auto; box-shadow: 0 4px 10px rgba(0,0,0,0.1); border-radius: 0 0 8px 8px; background: white; }
        .highlight { background-color: #007bff; color: white !important; }
        .table thead { background-color: #f8f9fa; }
        .badge-custom { font-size: 0.85rem; padding: 5px 10px; }
        @media print { .no-print { display: none; } body { background: white; } .card { box-shadow: none; } }
    </style>
</head>
<body>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h2 class="fw-bold text-dark"><i class="fas fa-history text-primary"></i> Sale History Tools</h2>
            <p class="text-muted">Analyze rates and customer purchase patterns</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-shopping-cart"></i> Back to POS</a>
            <button onclick="window.print()" class="btn btn-dark"><i class="fas fa-print"></i> Print Report</button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3"><i class="fas fa-user-tag me-2"></i> Specific Customer Search</div>
                <div class="card-body position-relative">
                    <form action="" method="GET" autocomplete="off">
                        <div class="mb-3 position-relative">
                            <label class="small fw-bold text-muted text-uppercase">Customer Name</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="fas fa-user"></i></span>
                                <input type="text" name="customer_name_search" id="customer-search-input" class="form-control" placeholder="Search customer..." required value="<?php echo htmlspecialchars($customer_name_search ?? ''); ?>">
                            </div>
                            <div id="customer-results" class="list-group search-results"></div>
                        </div>

                        <div class="mb-3 position-relative">
                            <label class="small fw-bold text-muted text-uppercase">Product / SKU</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="fas fa-box"></i></span>
                                <input type="text" name="product_query" id="product-search-input" class="form-control" placeholder="Product name or SKU..." required value="<?php echo htmlspecialchars($product_query ?? ''); ?>">
                            </div>
                            <div id="product-results" class="list-group search-results"></div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex">
                            <button type="submit" class="btn btn-primary flex-grow-1"><i class="fas fa-search me-1"></i> Search Sales</button>
                            <?php if($customer_name_search): ?>
                                <a href="?" class="btn btn-light border">Clear</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if ($search_results): ?>
                        <div class="mt-4">
                            <hr>
                            <h6 class="fw-bold mb-3 text-primary">Found <?php echo $search_results->num_rows; ?> matches</h6>
                            <?php if ($search_results->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle border">
                                        <thead class="table-light" style="font-size: 0.75rem;">
                                            <tr><th>Date</th><th>Product</th><th>Qty</th><th>Rate</th><th>Type</th></tr>
                                        </thead>
                                        <tbody style="font-size: 0.9rem;">
                                            <?php while($row = $search_results->fetch_assoc()): ?>
                                                <tr>
                                                    <td><small><?php echo date('d-M-y', strtotime($row['sale_date'])); ?></small></td>
                                                    <td class="fw-bold"><?php echo htmlspecialchars($row['product_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['quantity']); ?></td>
                                                    <td class="text-primary fw-bold"><?php echo number_format($row['sold_price']); ?></td>
                                                    <td><span class="badge bg-info text-dark badge-custom"><?php echo ucfirst(htmlspecialchars($row['type'])); ?></span></td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning py-2">No items found for this customer.</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3"><i class="fas fa-list-ul me-2"></i> Full Purchase Ledger</div>
                <div class="card-body">
                    <form action="" method="GET">
                        <label class="small fw-bold text-muted text-uppercase">Select Customer</label>
                        <div class="input-group mb-3">
                            <select name="customer_id_history" class="form-select" required>
                                <option value="">-- Choose from List --</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo htmlspecialchars($customer['customer_id']); ?>" 
                                        <?php echo ($customer_id_history == $customer['customer_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($customer['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary px-4"><i class="fas fa-eye"></i> View</button>
                        </div>
                    </form>

                    <?php if ($customer_name_history): ?>
                        <div class="mt-2">
                            <div class="alert alert-dark py-2 mb-3">
                                <strong>Ledger for:</strong> <?php echo htmlspecialchars($customer_name_history); ?>
                            </div>
                            <?php if ($history_results && $history_results->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover border">
                                        <thead class="table-light" style="font-size: 0.75rem;">
                                            <tr><th>Date</th><th>Product</th><th>Qty</th><th>Rate</th></tr>
                                        </thead>
                                        <tbody style="font-size: 0.9rem;">
                                            <?php while($row = $history_results->fetch_assoc()): ?>
                                                <tr>
                                                    <td><small><?php echo date('d-M-y', strtotime($row['sale_date'])); ?></small></td>
                                                    <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['quantity']); ?></td>
                                                    <td class="text-primary fw-bold"><?php echo number_format($row['sold_price']); ?></td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-light border py-2">No history records found.</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header py-3 bg-white d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-globe me-2"></i> Global Product Search (Who bought this?)</span>
                </div>
                <div class="card-body position-relative">
                    <form action="" method="GET" autocomplete="off">
                        <div class="position-relative">
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-white"><i class="fas fa-search"></i></span>
                                <input type="text" name="product_only_query" id="product-only-input" class="form-control" placeholder="Search product name across ALL customers..." value="<?php echo htmlspecialchars($product_only_query ?? ''); ?>">
                                <button type="submit" class="btn btn-primary px-4">Search Rates</button>
                            </div>
                            <div id="product-only-results" class="list-group search-results"></div>
                        </div>
                    </form>

                    <?php if ($product_search_results && $product_search_results->num_rows > 0): ?>
                        <div class="table-responsive mt-4">
                            <table class="table table-bordered table-striped align-middle">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Sale Date</th>
                                        <th>Product Name</th>
                                        <th>Qty</th>
                                        <th>Rate (PKR)</th>
                                        <th>Customer Name</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($row = $product_search_results->fetch_assoc()): ?>
                                        <tr>
                                            <td><small><?php echo date('d-M-Y', strtotime($row['sale_date'])); ?></small></td>
                                            <td class="fw-bold text-dark"><?php echo htmlspecialchars($row['product_name']); ?></td>
                                            <td><?php echo htmlspecialchars($row['quantity']); ?></td>
                                            <td class="text-primary fw-bold"><?php echo number_format($row['sold_price'], 2); ?></td>
                                            <td class="text-success fw-bold">
                                                <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($row['customer_name']); ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif($product_only_query): ?>
                        <div class="alert alert-info mt-3"><i class="fas fa-info-circle me-2"></i> No sales records found for this product.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Suggestion logic for specific customer search
function enableLiveSearch(input, resultsDiv, endpoint) {
    let index = -1;
    input.addEventListener('keyup', (e) => {
        const items = resultsDiv.querySelectorAll('.list-group-item');
        if (['ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) {
            if (e.key === 'ArrowDown') index = (index + 1) % items.length;
            if (e.key === 'ArrowUp') index = (index - 1 + items.length) % items.length;
            items.forEach((it, i) => it.classList.toggle('highlight', i === index));
            if (e.key === 'Enter' && index >= 0 && items[index]) {
                items[index].click();
                resultsDiv.innerHTML = '';
            }
            return;
        }

        const query = input.value.trim();
        if (query.length < 2) return resultsDiv.innerHTML = '';
        fetch(`${endpoint}?query=${encodeURIComponent(query)}`)
            .then(r => r.json())
            .then(list => {
                resultsDiv.innerHTML = '';
                index = -1;
                if (list.length) {
                    list.forEach(obj => {
                        const a = document.createElement('a');
                        a.href = '#';
                        a.classList.add('list-group-item', 'list-group-item-action');
                        a.innerHTML = obj.name ? `<strong>${obj.name}</strong> (SKU: ${obj.sku})` : `<strong>${obj.value}</strong>`;
                        a.onclick = e => {
                            e.preventDefault();
                            input.value = obj.name || obj.value;
                            resultsDiv.innerHTML = '';
                        };
                        resultsDiv.appendChild(a);
                    });
                } else resultsDiv.innerHTML = '<div class="alert alert-info py-2">No matches.</div>';
            });
    });
}

enableLiveSearch(document.getElementById('customer-search-input'), document.getElementById('customer-results'), 'search_customers.php');
enableLiveSearch(document.getElementById('product-search-input'), document.getElementById('product-results'), 'search_products.php');

// Suggestion logic for global product search
const productOnlyInput = document.getElementById('product-only-input');
const productOnlyResults = document.getElementById('product-only-results');

productOnlyInput.addEventListener('keyup', () => {
    const query = productOnlyInput.value.trim();
    if (query.length < 2) { productOnlyResults.innerHTML = ''; return; }
    fetch(`search_products_all.php?query=${encodeURIComponent(query)}`)
        .then(r => r.json())
        .then(products => {
            productOnlyResults.innerHTML = '';
            if (products.length > 0) {
                products.forEach(p => {
                    const div = document.createElement('div');
                    div.classList.add('list-group-item', 'list-group-item-action');
                    div.textContent = p.product_name;
                    div.onclick = () => {
                        productOnlyInput.value = p.product_name;
                        productOnlyResults.innerHTML = '';
                    };
                    productOnlyResults.appendChild(div);
                });
            } else {
                productOnlyResults.innerHTML = '<div class="list-group-item">No products found</div>';
            }
        });
});
</script>
</body>
</html>