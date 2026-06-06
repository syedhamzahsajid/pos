<?php
session_start();
include 'db_connect.php';

// --- Search and Pagination setup ---
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$records_per_page = isset($_GET['limit']) ? ($_GET['limit'] == 'all' ? 'all' : (int)$_GET['limit']) : 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;

// Build the WHERE clause
$where_clause = "";
if ($search !== '') {
    $where_clause = " WHERE c.name LIKE '%$search%' ";
}

// Count total records with filter
$total_result = $conn->query("SELECT COUNT(*) AS total FROM sales s JOIN customers c ON s.customer_id = c.customer_id $where_clause");
$total_row = $total_result->fetch_assoc();
$total_records = $total_row['total'];

$view_single_invoice = isset($_GET['sale_id']) && is_numeric($_GET['sale_id']);

if ($view_single_invoice) {
    // Single Invoice View Logic
    $sale_id = $conn->real_escape_string($_GET['sale_id']);
    $sql_sale = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
                 FROM sales s JOIN customers c ON s.customer_id = c.customer_id WHERE s.sale_id = '$sale_id'";
    $result_sale = $conn->query($sql_sale);
    
    $sql_items = "SELECT COALESCE(NULLIF(p.name_urdu, ''), p.name) AS product_name, p.sku, si.quantity, si.sold_price 
                  FROM sale_items si JOIN products p ON si.product_id = p.product_id WHERE si.sale_id = '$sale_id'";
    $result_items = $conn->query($sql_items);
} else {
    // List View Logic
    $total_pages = ($records_per_page === 'all') ? 1 : ceil($total_records / $records_per_page);
    $offset = ($page - 1) * ($records_per_page === 'all' ? 0 : $records_per_page);
    
    $limit_sql = ($records_per_page === 'all') ? "" : " LIMIT $records_per_page OFFSET $offset";
    
    $sql = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
            FROM sales s JOIN customers c ON s.customer_id = c.customer_id $where_clause 
            ORDER BY s.sale_date DESC $limit_sql";
    
    $result_list = $conn->query($sql);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoices | Zahid Autos</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        @media print {
            .btn, .navbar, .no-print, #searchInput, .pagination, select, .input-group { display: none !important; }
            body { background: white; padding: 0; }
            .card { border: none !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container mt-4">
        <h1 class="mb-4 text-center no-print">Invoices</h1>

        <?php if (!$view_single_invoice): ?>
        <div class="input-group mb-3 no-print">
            <input type="text" id="searchInput" class="form-control form-control-lg" 
                   placeholder="Search customer name in database..." value="<?php echo htmlspecialchars($search); ?>">
            <button class="btn btn-primary" onclick="executeSearch()"><i class="fas fa-search"></i> Search</button>
            <?php if ($search !== ''): ?>
                <a href="invoices.php" class="btn btn-danger">Clear</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($view_single_invoice && $result_sale->num_rows > 0): 
            $sale = $result_sale->fetch_assoc();
            $balance_class = ($sale['account_balance'] >= 0) ? 'text-success' : 'text-danger';
        ?>
            <div class="d-flex justify-content-between mb-3 no-print">
                <a href="invoices.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Print This Invoice</button>
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="text-center mb-3">
                        <h3 class="fw-bold">🌿 Zahid Autos</h3>
                        <p>Inv #<?php echo $sale['sale_id']; ?> | Date: <?php echo $sale['sale_date']; ?></p>
                        <h5>Customer: <?php echo htmlspecialchars($sale['customer_name']); ?></h5>
                        <hr>
                    </div>
                    <table class="table table-bordered">
                        <thead><tr><th>Product</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                        <tbody>
                            <?php while($item = $result_items->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                <td><?php echo $item['quantity']; ?></td>
                                <td><?php echo number_format($item['sold_price'], 2); ?></td>
                                <td><?php echo number_format($item['quantity'] * $item['sold_price'], 2); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <div class="text-end mt-3">
                        <h6>Total Due: PKR <?php echo number_format($sale['total_amount'], 2); ?></h6>
                        <h6>Paid: PKR <?php echo number_format($sale['paid_amount'], 2); ?></h6>
                        <h4 class="<?php echo $balance_class; ?>">Closing Balance: PKR <?php echo number_format($sale['account_balance'], 2); ?></h4>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
                        <div>
                            Show: 
                            <select class="form-select d-inline-block w-auto" onchange="changeLimit(this.value)">
                                <option value="10" <?php echo ($records_per_page == 10) ? 'selected' : ''; ?>>10</option>
                                <option value="25" <?php echo ($records_per_page == 25) ? 'selected' : ''; ?>>25</option>
                                <option value="all" <?php echo ($records_per_page === 'all') ? 'selected' : ''; ?>>All</option>
                            </select>
                        </div>
                        <span class="text-muted">Records: <?php echo $total_records; ?></span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover text-center">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th><th>Customer</th><th>Date</th><th>Total</th><th>Paid</th><th>Inv. Bal</th><th>Cust. Bal</th><th class="no-print">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result_list->num_rows > 0): while($row = $result_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $row['sale_id']; ?></td>
                                        <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                                        <td><?php echo $row['sale_date']; ?></td>
                                        <td><?php echo number_format($row['total_amount'], 2); ?></td>
                                        <td><?php echo number_format($row['paid_amount'], 2); ?></td>
                                        <td class="fw-bold"><?php echo number_format($row['balance'], 2); ?></td>
                                        <td class="fw-bold <?php echo ($row['account_balance'] >= 0) ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo number_format($row['account_balance'], 2); ?>
                                        </td>
                                        <td class="no-print">
                                            <div class="btn-group">
                                   
                                                <a href="edit_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-warning btn-sm" title="Edit"><i class="fas fa-edit"></i></a>.
                                                 <a href="edit_invoice_sort.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-warning btn-sm" title="Edit"><i class="fas fa-edit"></i>s</a>.
                                                
                                                <a href="send_whatsapp_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" target="_blank" class="btn btn-primary btn-sm" title="Standard Print"><i class="fas fa-camera"></i></a>.
                                                <a href="print_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" target="_blank" class="btn btn-primary btn-sm" title="Standard Print"><i class="fas fa-print"></i></a>.
                                                <a href="print_invoice_retail.php?sale_id=<?php echo $row['sale_id']; ?>" target="_blank" class="btn btn-outline-primary btn-sm" title="Retail Receipt"><i class="fas fa-receipt"></i></a>.
                                                
                                                <button class="btn btn-success btn-sm" onclick="sendWhatsAppBill(<?php echo $row['sale_id']; ?>)"><i class="fab fa-whatsapp"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="8">No invoices found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($records_per_page !== 'all' && $total_pages > 1): ?>
                    <nav class="mt-3 no-print">
                        <ul class="pagination justify-content-center flex-wrap">
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&limit=<?php echo $records_per_page; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
    <script>
    function executeSearch() {
        const query = document.getElementById('searchInput').value.trim();
        const urlParams = new URLSearchParams(window.location.search);
        if (query !== "") {
            urlParams.set('search', query);
            urlParams.set('page', 1);
        } else {
            urlParams.delete('search');
        }
        window.location.search = urlParams.toString();
    }

    document.getElementById('searchInput')?.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') executeSearch();
    });

    function changeLimit(limit) {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('limit', limit);
        urlParams.set('page', 1);
        window.location.search = urlParams.toString();
    }

    function sendWhatsAppBill(saleId) {
        fetch(`whatsapp_bill.php?sale_id=${saleId}`)
            .then(res => res.text())
            .then(msg => {
                window.open(`https://wa.me/?text=${encodeURIComponent(msg)}`, '_blank');
            });
    }
    </script>
    
</body>
</html>