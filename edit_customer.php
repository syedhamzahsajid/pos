<?php
include 'db_connect.php';

$message = "";
$customer_id = $_GET['id'] ?? null;

if (!$customer_id) {
    header("Location: add_customer.php");
    exit;
}

// --- 1️⃣ HANDLE UPDATE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_customer'])) {
    $name = $conn->real_escape_string($_POST['name']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $balance = $conn->real_escape_string($_POST['balance']);
    $address = $conn->real_escape_string($_POST['address']);

    $sql = "UPDATE customers SET name='$name', phone='$phone', account_balance='$balance', address='$address' WHERE customer_id='$customer_id'";

    if ($conn->query($sql) === TRUE) {
        $message = "<div class='alert alert-success shadow-sm'><i class='fas fa-check-circle'></i> Customer updated successfully!</div>";
    } else {
        $message = "<div class='alert alert-danger'>Error updating record: " . $conn->error . "</div>";
    }
}

// --- 2️⃣ FETCH CURRENT DATA ---
$sql = "SELECT * FROM customers WHERE customer_id = '$customer_id'";
$result = $conn->query($sql);
$customer = $result->fetch_assoc();

if (!$customer) {
    echo "Customer not found.";
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Customer | Zahid Autos</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', sans-serif; }
        .card { border: none; border-radius: 12px; }
        .balance-box { background: #e9ecef; border-radius: 8px; padding: 15px; border-left: 5px solid #0d6efd; }
    </style>
</head>
<body>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 fw-bold">
                    <i class="fas fa-user-edit text-primary me-2"></i> Edit Customer Details
                </div>
                <div class="card-body">
                    <?php echo $message; ?>

                    <form action="" method="POST">
                        <input type="hidden" name="update_customer" value="1">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold small">CUSTOMER NAME</label>
                                <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($customer['name']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold small">PHONE NUMBER</label>
                                <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($customer['phone']); ?>">
                            </div>
                        </div>

                        <div class="balance-box mb-4">
                            <label class="form-label fw-bold text-primary">CURRENT ACCOUNT BALANCE (PKR)</label>
                            <input type="number" step="0.01" class="form-control form-control-lg fw-bold" name="balance" id="main_balance" value="<?php echo $customer['account_balance']; ?>">
                            <div class="mt-2">
                                <small class="text-muted">Use negative (-) for credit/dues and positive (+) for advance payments.</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">ADDRESS</label>
                            <textarea class="form-control" name="address" rows="2"><?php echo htmlspecialchars($customer['address']); ?></textarea>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <a href="add_customer.php" class="btn btn-light border text-muted"><i class="fas fa-arrow-left"></i> Cancel</a>
                            <button type="submit" class="btn btn-primary px-5 fw-bold">Update Customer</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm mt-3 border-0">
                <div class="card-body py-2 bg-light rounded">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="small fw-bold">Quick Adjust:</span>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-danger" onclick="adjustBalance(-100)">-100</button>
                            <button class="btn btn-outline-danger" onclick="adjustBalance(-500)">-500</button>
                            <button class="btn btn-outline-success" onclick="adjustBalance(100)">+100</button>
                            <button class="btn btn-outline-success" onclick="adjustBalance(500)">+500</button>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
// Logic to adjust balance without manual typing
function adjustBalance(amount) {
    const input = document.getElementById('main_balance');
    let currentVal = parseFloat(input.value) || 0;
    input.value = currentVal + amount;
}
</script>

</body>
</html>