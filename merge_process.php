<?php
session_start();
include 'db_connect.php';

$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$records_per_page = isset($_GET['limit']) ? ($_GET['limit'] == 'all' ? 'all' : (int)$_GET['limit']) : 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;

$where_clause = "";
if ($search !== '') {
    $where_clause = " WHERE c.name LIKE '%$search%' ";
}

// --- DATABASE MERGE ACTION PROCESSING ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selected_sales'])) {
    $selected_ids = array_map('intval', $_POST['selected_sales']);
    
    if (count($selected_ids) >= 2) {
        // Sort IDs so the oldest/first invoice ID is chosen as the "Master" invoice target
        sort($selected_ids);
        $master_id = array_shift($selected_ids); // e.g. Invoice 1
        $discard_ids = $selected_ids;           // e.g. Invoice 2, 3
        $discard_string = implode(',', $discard_ids);

        // Start a database transaction to keep data safe
        $conn->begin_transaction();

        try {
            // 1. Reassign all items from the discarded invoices to the master invoice
            $conn->query("UPDATE sale_items SET sale_id = $master_id WHERE sale_id IN ($discard_string)");

            // 2. Sum up totals and paid amounts from the discarded invoices to add to the master
            $sum_query = $conn->query("SELECT SUM(total_amount) as extra_total, SUM(paid_amount) as extra_paid FROM sales WHERE sale_id IN ($discard_string)");
            $extra_amounts = $sum_query->fetch_assoc();
            
            $extra_total = $extra_amounts['extra_total'] ?? 0;
            $extra_paid = $extra_amounts['extra_paid'] ?? 0;

            // 3. Update the master invoice totals and balance recalculations
            $conn->query("UPDATE sales SET 
                            total_amount = total_amount + $extra_total, 
                            paid_amount = paid_amount + $extra_paid,
                            balance = (total_amount) - (paid_amount)
                          WHERE sale_id = $master_id");

            // 4. Delete the original discarded invoices since they are no longer needed
            $conn->query("DELETE FROM sales WHERE sale_id IN ($discard_string)");

            // Commit all operations safely
            $conn->commit();

            // Redirect instantly to the print page for the newly modified single master invoice!
            header("Location: merge_process.php");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            echo "<div class='alert alert-danger m-3'>Database Error during processing: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Total records lookup logic
$total_result = $conn->query("SELECT COUNT(*) AS total FROM sales s JOIN customers c ON s.customer_id = c.customer_id $where_clause");
$total_row = $total_result->fetch_assoc();
$total_records = $total_row['total'];

$total_pages = ($records_per_page === 'all') ? 1 : ceil($total_records / $records_per_page);
$offset = ($page - 1) * ($records_per_page === 'all' ? 0 : $records_per_page);
$limit_sql = ($records_per_page === 'all') ? "" : " LIMIT $records_per_page OFFSET $offset";

$sql = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
        FROM sales s JOIN customers c ON s.customer_id = c.customer_id $where_clause 
        ORDER BY s.sale_date DESC $limit_sql";

$result_list = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permanent Invoice Merger | Zahid Autos</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container mt-4">
        <h1 class="mb-2 text-center text-danger fw-bold">Permanent Invoice Merger</h1>
        <p class="text-center text-muted mb-4">Warning: Items will be consolidated into the oldest invoice, and empty invoices will be deleted permanently.</p>
        
        <div class="input-group mb-3">
            <input type="text" id="searchInput" class="form-control form-control-lg" 
                   placeholder="Search customer name to clean up invoices..." value="<?php echo htmlspecialchars($search); ?>">
            <button class="btn btn-primary" onclick="executeSearch()"><i class="fas fa-search"></i> Search</button>
            <?php if ($search !== ''): ?>
                <a href="merge_process.php" class="btn btn-danger">Clear</a>
            <?php endif; ?>
        </div>

        <form action="merge_process.php" method="POST" onsubmit="return confirmMerge();">
            <div class="card shadow-sm border-danger">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            Show: 
                            <select class="form-select d-inline-block w-auto" onchange="changeLimit(this.value)">
                                <option value="10" <?php echo ($records_per_page == 10) ? 'selected' : ''; ?>>10</option>
                                <option value="25" <?php echo ($records_per_page == 25) ? 'selected' : ''; ?>>25</option>
                                <option value="all" <?php echo ($records_per_page === 'all') ? 'selected' : ''; ?>>All</option>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-danger btn-lg fw-bold"><i class="fas fa-combine"></i> Merge permanently into 1 Invoice</button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover text-center align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th style="width: 50px;">Select</th>
                                    <th>Inv #</th>
                                    <th>Customer</th>
                                    <th>Date</th>
                                    <th>Total Amount</th>
                                    <th>Paid Amount</th>
                                    <th>Invoice Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result_list->num_rows > 0): while($row = $result_list->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <input class="form-check-input invoice-checkbox" type="checkbox" name="selected_sales[]" value="<?php echo $row['sale_id']; ?>">
                                        </td>
                                        <td class="fw-bold">#<?php echo $row['sale_id']; ?></td>
                                        <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                                        <td><?php echo $row['sale_date']; ?></td>
                                        <td>PKR <?php echo number_format($row['total_amount'], 2); ?></td>
                                        <td>PKR <?php echo number_format($row['paid_amount'], 2); ?></td>
                                        <td class="fw-bold text-danger">PKR <?php echo number_format($row['balance'], 2); ?></td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="7">No matching open invoices found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($records_per_page !== 'all' && $total_pages > 1): ?>
                    <nav class="mt-3">
                        <ul class="pagination justify-content-center">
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
        </form>
    </div>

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

    function confirmMerge() {
        const checkboxes = document.querySelectorAll('.invoice-checkbox:checked');
        if (checkboxes.length < 2) {
            alert('Please check at least 2 invoices to run a merge combination.');
            return false;
        }
        
        let checkedIds = [];
        checkboxes.forEach(box => checkedIds.push("#" + box.value));
        
        return confirm("Are you sure you want to merge " + checkedIds.join(', ') + "?\n\nThis will shift all items to the lowest ID invoice and completely DELETE the remaining empty choices.");
    }
    </script>
</body>
</html>
