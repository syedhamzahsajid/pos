<?php
include 'db_connect.php';

// --- 1️⃣ HANDLE FORM SUBMISSION ---
$message = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {
    $name = $conn->real_escape_string($_POST['name']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $email = $conn->real_escape_string($_POST['email']);
    $address = $conn->real_escape_string($_POST['address']);

    $sql = "INSERT INTO customers (name, phone, email, address) VALUES ('$name', '$phone', '$email', '$address')";

    if ($conn->query($sql) === TRUE) {
        $message = "<div class='alert alert-success shadow-sm'><i class='fas fa-check-circle'></i> Customer added successfully!</div>";
    } else {
        $message = "<div class='alert alert-danger shadow-sm'>Error: " . $conn->error . "</div>";
    }
}

// --- 2️⃣ FETCH CUSTOMERS WITH LAST PURCHASE DATE ---
$sql_list = "
    SELECT 
        c.customer_id, 
        c.name, 
        c.phone, 
        c.account_balance, 
        MAX(s.sale_date) AS last_purchase 
    FROM customers c 
    LEFT JOIN sales s ON c.customer_id = s.customer_id 
    GROUP BY c.customer_id 
    ORDER BY c.name ASC";
$result_list = $conn->query($sql_list);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zahid Autos | Customer Management</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', sans-serif; }
        .card { border: none; border-radius: 12px; }
        .card-header { background: #fff; font-weight: bold; border-bottom: 1px solid #eee; border-radius: 12px 12px 0 0 !important; }
        .table-container { max-height: 500px; overflow-y: auto; }
        .btn-edit { color: #0d6efd; background: #e7f1ff; border: none; padding: 5px 10px; border-radius: 6px; }
        .btn-edit:hover { background: #0d6efd; color: white; }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container-fluid mt-4 px-4">
    <div class="row g-4">
        
        <div class="col-lg-4 col-md-5">
            <div class="card shadow-sm">
                <div class="card-header py-3">
                    <i class="fas fa-user-plus text-primary me-2"></i> Add New Customer
                </div>
                <div class="card-body">
                    <?php echo $message; ?>
                    <form action="add_customer.php" method="POST">
                        <input type="hidden" name="add_customer" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Customer Name</label>
                            <input type="text" class="form-control" name="name" required placeholder="e.g. Ali Khan">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Phone Number</label>
                            <input type="text" class="form-control" name="phone" placeholder="03xx-xxxxxxx">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Email (Optional)</label>
                            <input type="email" class="form-control" name="email" placeholder="customer@email.com">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Address</label>
                            <textarea class="form-control" name="address" rows="2" placeholder="Shop/Home Address"></textarea>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Customer</button>
                            <a href="index.php" class="btn btn-outline-secondary">Back to POS</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8 col-md-7">
            <div class="card shadow-sm h-100">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-users text-primary me-2"></i> Customer Directory</span>
                    <input type="text" id="custSearch" class="form-control form-control-sm w-50" placeholder="Quick search name...">
                </div>
                <div class="card-body">
                    <div class="table-responsive table-container">
                        <table class="table table-hover align-middle" id="customerTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Name</th>
                                    <th>Phone</th>
                                    <th>Balance</th>
                                    <th>Last Purchase</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result_list->num_rows > 0): while($row = $result_list->fetch_assoc()): ?>
                                    <tr>
                                        <td class="fw-bold"><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                        <td>
                                            <span class="fw-bold <?php echo ($row['account_balance'] >= 0) ? 'text-success' : 'text-danger'; ?>">
                                                PKR <?php echo number_format($row['account_balance']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small class="text-muted">
                                                <?php echo $row['last_purchase'] ? date('d-M-Y', strtotime($row['last_purchase'])) : '<span class="text-warning">No history</span>'; ?>
                                            </small>
                                        </td>
                                        <td class="text-center">
                                            <a href="edit_customer.php?id=<?php echo $row['customer_id']; ?>" class="btn-edit" title="Edit Balance & Info">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="5" class="text-center text-muted">No customers found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
// Simple Filter for Customer Table
document.getElementById('custSearch').addEventListener('keyup', function() {
    let filter = this.value.toLowerCase();
    let rows = document.querySelectorAll('#customerTable tbody tr');
    
    rows.forEach(row => {
        let name = row.cells[0].innerText.toLowerCase();
        row.style.display = name.includes(filter) ? "" : "none";
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>