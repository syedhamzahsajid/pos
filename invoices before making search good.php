<?php
session_start();
include 'db_connect.php';

// Check if a specific sale_id is provided in the URL
$view_single_invoice = isset($_GET['sale_id']) && is_numeric($_GET['sale_id']);

if ($view_single_invoice) {
    // Fetch single invoice details
    $sale_id = $conn->real_escape_string($_GET['sale_id']);
    
    // Fetch main sale details
    $sql_sale = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
                 FROM sales s 
                 JOIN customers c ON s.customer_id = c.customer_id 
                 WHERE s.sale_id = '$sale_id'";
    $result_sale = $conn->query($sql_sale);
    
    // Fetch sale items (with Urdu name fallback)
    $sql_items = "SELECT 
                    COALESCE(NULLIF(p.name_urdu, ''), p.name) AS product_name,
                    p.sku, si.quantity, si.sold_price 
                  FROM sale_items si 
                  JOIN products p ON si.product_id = p.product_id 
                  WHERE si.sale_id = '$sale_id'";
    $result_items = $conn->query($sql_items);

} else {
    // --- Pagination setup ---
    $records_per_page = isset($_GET['limit']) ? ($_GET['limit'] == 'all' ? 'all' : (int)$_GET['limit']) : 10;
    $page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;

    // Count total invoices
    $total_result = $conn->query("SELECT COUNT(*) AS total FROM sales");
    $total_row = $total_result->fetch_assoc();
    $total_records = $total_row['total'];

    if ($records_per_page === 'all') {
        $sql = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
                FROM sales s 
                JOIN customers c ON s.customer_id = c.customer_id 
                ORDER BY s.sale_date DESC";
    } else {
        $offset = ($page - 1) * $records_per_page;
        $sql = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
                FROM sales s 
                JOIN customers c ON s.customer_id = c.customer_id 
                ORDER BY s.sale_date DESC 
                LIMIT $records_per_page OFFSET $offset";
    }
    $result_list = $conn->query($sql);
    $total_pages = ($records_per_page === 'all') ? 1 : ceil($total_records / $records_per_page);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoices</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        @media print {
            .btn, .navbar, a[href], .card-header, .no-print {
                display: none !important;
            }
            body {
                background: white;
            }
            .card {
                border: none !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container">
        <h1 class="mb-4 text-center">Invoices</h1>

        <?php if ($view_single_invoice && $result_sale->num_rows > 0): 
            $sale = $result_sale->fetch_assoc();
            $balance_class = ($sale['account_balance'] >= 0) ? 'text-success' : 'text-danger';
        ?>
            <a href="invoices.php" class="btn btn-secondary mb-3 no-print"><i class="fas fa-arrow-left me-2"></i> Back to All Invoices</a>
            <div class="card">
                <div class="card-header">
                    <h4>Invoice Details #<?php echo htmlspecialchars($sale['sale_id']); ?></h4>
                </div>
                <div class="card-body">
                    <!-- Header Info -->
                    <div class="text-center mb-3">
                        <h3 class="fw-bold">🌿 Your Shop Name</h3>
                        <p class="mb-0">Invoice Date: <?php echo htmlspecialchars($sale['sale_date']); ?></p>
                        <p class="mb-0">Customer: <?php echo htmlspecialchars($sale['customer_name']); ?></p>
                        <hr>
                    </div>
                    <!-- Items Table -->
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Quantity</th>
                                <th>Price</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($item = $result_items->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($item['sku']); ?></td>
                                <td><?php echo htmlspecialchars($item['quantity']); ?></td>
                                <td>PKR <?php echo number_format($item['sold_price'], 2); ?></td>
                                <td>PKR <?php echo number_format($item['quantity'] * $item['sold_price'], 2); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>

                    <!-- Totals -->
                    <div class="row text-end">
                        <div class="col-md-12">
                            <h5 class="my-0">Total Due: <span class="fw-bold">PKR <?php echo number_format($sale['total_amount'], 2); ?></span></h5>
                            <h5 class="my-0">Received: <span class="fw-bold">PKR <?php echo number_format($sale['paid_amount'], 2); ?></span></h5>
                            <h5 class="my-0">Invoice Balance: <span class="fw-bold <?php echo $balance_class; ?>">PKR <?php echo number_format($sale['balance'], 2); ?></span></h5>
                            <hr class="my-2">
                            <h4>Customer Account Balance: <span class="fw-bold <?php echo $balance_class; ?>">PKR <?php echo number_format($sale['account_balance'], 2); ?></span></h4>
                        </div>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <!-- Invoice List -->
            <div class="card">
                <div class="card-body">

                    <div class="mb-3">
                        <input type="text" id="searchInput" class="form-control" placeholder="Search by customer name...">
                    </div>

                    <!-- Rows per page selector -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <label for="limitSelect" class="form-label mb-0 me-2">Show:</label>
                            <select id="limitSelect" class="form-select d-inline-block w-auto" onchange="changeLimit(this.value)">
                                <option value="10" <?php echo ($records_per_page === 10) ? 'selected' : ''; ?>>10</option>
                                <option value="25" <?php echo ($records_per_page === 25) ? 'selected' : ''; ?>>25</option>
                                <option value="50" <?php echo ($records_per_page === 50) ? 'selected' : ''; ?>>50</option>
                                <option value="all" <?php echo ($records_per_page === 'all') ? 'selected' : ''; ?>>All</option>
                            </select>
                            <span class="ms-2 text-muted">invoices per page</span>
                        </div>
                        <div>
                            <span class="text-muted">Total: <?php echo $total_records; ?> invoices</span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped text-center">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Customer</th>
                                    <th>Date</th>
                                    <th>Total Amount</th>
                                    <th>Received</th>
                                    <th>Invoice Balance</th>
                                    <th>Customer Balance</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (isset($result_list) && $result_list->num_rows > 0):
                                    while($row = $result_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($row['sale_id']); ?></td>
                                        <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['sale_date']); ?></td>
                                        <td><?php echo number_format($row['total_amount'], 2); ?></td>
                                        <td><?php echo number_format($row['paid_amount'], 2); ?></td>
                                        <?php $invoice_balance_class = ($row['balance'] >= 0) ? 'text-success' : 'text-danger'; ?>
                                        <td class='fw-bold <?php echo $invoice_balance_class; ?>'><?php echo number_format($row['balance'], 2); ?></td>
                                        <?php $account_balance_class = ($row['account_balance'] >= 0) ? 'text-success' : 'text-danger'; ?>
                                        <td class='fw-bold <?php echo $account_balance_class; ?>'><?php echo number_format($row['account_balance'], 2); ?></td>
                                        <td class="text-center">
                                            <a href="edit_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-warning btn-sm me-1">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="print_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" 
                                                target="_blank" 
                                                class="btn btn-primary btn-sm">
                                                <i class="fas fa-print"></i>
                                            </a>
                                            <a href="print_invoice_retail.php?sale_id=<?php echo $row['sale_id']; ?>" 
                                                target="_blank" 
                                                class="btn btn-primary btn-sm">
                                                <i class="fas fa-print">R</i>
                                            </a>
                                            <button class="btn btn-success btn-sm" onclick="sendWhatsAppBill(<?php echo $row['sale_id']; ?>)">
                                                <i class="fab fa-whatsapp"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile;
                                else: ?>
                                <tr><td colspan='8' class='text-center'>No invoices found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($records_per_page !== 'all' && $total_pages > 1): ?>
                    <nav aria-label="Page navigation" class="mt-3">
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&limit=<?php echo $records_per_page; ?>">Previous</a>
                                </li>
                            <?php endif; ?>

                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&limit=<?php echo $records_per_page; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&limit=<?php echo $records_per_page; ?>">Next</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>

                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
    function sendWhatsAppBill(saleId) {
        fetch(`whatsapp_bill.php?sale_id=${saleId}`)
            .then(response => response.text())
            .then(message => {
                const encodedMessage = encodeURIComponent(message);
                const whatsappUrl = `https://wa.me/?text=${encodedMessage}`;
                window.open(whatsappUrl, 'whatsappTab');
            })
            .catch(err => alert('Error preparing WhatsApp message.'));
    }

    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchInput');
        const tableBody = document.querySelector('tbody');

        if (searchInput && tableBody) {
            searchInput.addEventListener('input', function() {
                const filter = this.value.toLowerCase().trim();
                const rows = tableBody.querySelectorAll('tr');

                rows.forEach(row => {
                    const nameCell = row.querySelector('td:nth-child(2)');
                    const customerName = nameCell ? nameCell.textContent.toLowerCase() : '';
                    if (customerName.includes(filter)) {
                        row.classList.remove('d-none');
                    } else {
                        row.classList.add('d-none');
                    }
                });
            });
        }
    });

    function changeLimit(limit) {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('limit', limit);
        urlParams.set('page', 1);
        window.location.search = urlParams.toString();
    }
    </script>
</body>
</html>
