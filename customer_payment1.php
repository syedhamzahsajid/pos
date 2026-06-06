<?php
session_start();
include 'db_connect.php';

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'process_payment') {
    $customer_id = $conn->real_escape_string($_POST['customer_id']);
    $amount = $conn->real_escape_string($_POST['amount']);

    if ($customer_id && $amount > 0) {
        // Start a transaction for data integrity
        $conn->begin_transaction();

        try {
            // Update the customer's account balance
            $sql_update_balance = "UPDATE customers SET account_balance = account_balance + '$amount' WHERE customer_id = '$customer_id'";
            if (!$conn->query($sql_update_balance)) {
                throw new Exception("Error updating customer balance: " . $conn->error);
            }

            // Record the payment in the customer_payments table
            $sql_record_payment = "INSERT INTO customer_payments (customer_id, amount) VALUES ('$customer_id', '$amount')";
            if (!$conn->query($sql_record_payment)) {
                throw new Exception("Error recording payment: " . $conn->error);
            }

            $conn->commit();
            $success_message = "Payment of $" . number_format($amount, 2) . " successfully added to the customer's account.";
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Payment failed. " . $e->getMessage();
        }
    } else {
        $error_message = "Please select a customer and enter a valid amount.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Payment</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container mt-5">
        <h1 class="mb-4">Process Customer Payment</h1>

        <?php
        if ($success_message) {
            echo "<div class='alert alert-success'>$success_message</div>";
        }
        if ($error_message) {
            echo "<div class='alert alert-danger'>$error_message</div>";
        }
        ?>

        <div class="card">
            <div class="card-header">
                <h4>Add Payment to Account</h4>
            </div>
            <div class="card-body">
                <form action="customer_payment.php" method="POST">
                    <input type="hidden" name="action" value="process_payment">
                    <div class="mb-3">
                        <label for="customer_id" class="form-label">Select Customer</label>
                        <select name="customer_id" id="customer_id" class="form-select" required>
                            <option value="">-- Select a Customer --</option>
                            <?php
                            $sql = "SELECT customer_id, name FROM customers ORDER BY name ASC";
                            $result = $conn->query($sql);
                            if ($result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    echo "<option value='" . htmlspecialchars($row['customer_id']) . "'>" . htmlspecialchars($row['name']) . "</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="amount" class="form-label">Payment Amount</label>
                        <input type="number" step="0.01" name="amount" id="amount" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Process Payment</button>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>