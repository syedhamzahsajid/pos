<?php
session_start();
include 'db_connect.php';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'])) {
    $customer_id = $_POST['customer_id'];
    $amount = floatval($_POST['amount']);
    $transaction_type = $_POST['transaction_type'];

    if ($amount > 0) {
        $conn->begin_transaction();
        
        try {
            // Update the customer's account balance
            if ($transaction_type == 'add') {
                $sql_update_balance = "UPDATE customers SET account_balance = account_balance + ? WHERE customer_id = ?";
            } else { // 'withdraw'
                $sql_update_balance = "UPDATE customers SET account_balance = account_balance - ? WHERE customer_id = ?";
            }
            $stmt_update = $conn->prepare($sql_update_balance);
            $stmt_update->bind_param("di", $amount, $customer_id);
            $stmt_update->execute();
            
            $conn->commit();
            $message = urlencode("Balance updated successfully!");
            header("Location: manage_balance.php?status=success&message={$message}");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $error_message = urlencode("Transaction failed: " . $e->getMessage());
            header("Location: manage_balance.php?status=error&message={$error_message}");
            exit();
        }
    } else {
        $error_message = urlencode("Amount must be greater than zero.");
        header("Location: manage_balance.php?status=error&message={$error_message}");
        exit();
    }
}

// Fetch customers for the dropdown
$sql_customers = "SELECT customer_id, name, account_balance FROM customers ORDER BY name";
$result_customers = $conn->query($sql_customers);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customer Balance</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
         
        .container { max-width: 800px; }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container">
        <h1 class="mb-4 text-center">Manage Customer Balance</h1>

        <?php if (isset($_GET['message'])): ?>
            <div class="alert alert-<?php echo htmlspecialchars($_GET['status']); ?>">
                <?php echo htmlspecialchars(urldecode($_GET['message'])); ?>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header">
                <h4>Adjust Customer Account</h4>
            </div>
            <div class="card-body">
                <form action="manage_balance.php" method="POST">
                    <div class="mb-3">
                        <label for="customer_id" class="form-label">Select Customer</label>
                        <select name="customer_id" id="customer_id" class="form-select" required onchange="updateBalanceDisplay(this)">
                            <option value="">-- Select a customer --</option>
                            <?php while ($row = $result_customers->fetch_assoc()): ?>
                                <option value="<?php echo htmlspecialchars($row['customer_id']); ?>" data-balance="<?php echo htmlspecialchars($row['account_balance']); ?>">
                                    <?php echo htmlspecialchars($row['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="current_balance" class="form-label">Current Balance</label>
                        <input type="text" id="current_balance" class="form-control" readonly>
                    </div>

                    <div class="mb-3">
                        <label for="amount" class="form-label">Amount</label>
                        <input type="number" step="0.01" name="amount" id="amount" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label for="transaction_type" class="form-label">Transaction Type</label>
                        <select name="transaction_type" id="transaction_type" class="form-select" required>
                            <option value="add">Add Money (Credit)</option>
                            <option value="withdraw">Withdraw Money (Debit)</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100">Adjust Balance</button>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateBalanceDisplay(selectElement) {
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            const balance = selectedOption.getAttribute('data-balance');
            const balanceInput = document.getElementById('current_balance');
            
            if (balance !== null) {
                const formattedBalance = parseFloat(balance).toFixed(2);
                balanceInput.value = `${formattedBalance}`;
                if (parseFloat(balance) < 0) {
                    balanceInput.style.color = 'red';
                } else {
                    balanceInput.style.color = 'green';
                }
            } else {
                balanceInput.value = '';
                balanceInput.style.color = '';
            }
        }
    </script>
</body>
</html>