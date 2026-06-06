<?php
session_start();
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if paid_amount is set and is a valid number
    if (!isset($_POST['paid_amount']) || !is_numeric($_POST['paid_amount'])) {
        $error_message = urlencode("Invalid amount paid. Please enter a valid number.");
        header("Location: index.php?customer_name=" . urlencode($_SESSION['current_customer_name']) . "&status=error&message={$error_message}");
        exit();
    }
    
    $customer_id = $_POST['customer_id'];
    $paid_amount = floatval($_POST['paid_amount']);
    $subtotal = 0;

    if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }

        // Calculate balance and status
        $total_due = $subtotal;
        $balance = $paid_amount - $total_due;

        // Start transaction
        $conn->begin_transaction();
        $success = true;

        try {
            // 1. Insert into sales table
            $sql_sale = "INSERT INTO sales (customer_id, sale_date, total_amount, paid_amount, balance) VALUES (?, NOW(), ?, ?, ?)";
            $stmt_sale = $conn->prepare($sql_sale);
            if (!$stmt_sale) {
                throw new Exception("Error preparing sale statement: " . $conn->error);
            }
            $stmt_sale->bind_param("iddd", $customer_id, $total_due, $paid_amount, $balance);
            $stmt_sale->execute();
            $sale_id = $conn->insert_id;

            // 2. Insert into sale_items table and update product stock
            $sql_item = "INSERT INTO sale_items (sale_id, product_id, quantity, sold_price) VALUES (?, ?, ?, ?)";
            $sql_update_stock = "UPDATE products SET stock = stock - ? WHERE product_id = ?";

            $stmt_item = $conn->prepare($sql_item);
            $stmt_update_stock = $conn->prepare($sql_update_stock);

            if (!$stmt_item || !$stmt_update_stock) {
                throw new Exception("Error preparing item/stock statement: " . $conn->error);
            }

            foreach ($_SESSION['cart'] as $item) {
                $stmt_item->bind_param("iiid", $sale_id, $item['product_id'], $item['quantity'], $item['price']);
                $stmt_item->execute();

                $stmt_update_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                $stmt_update_stock->execute();
            }

            // 3. Update the customer's account balance
            // New balance is the existing balance PLUS the new balance from this sale
            $sql_update_customer_balance = "UPDATE customers SET account_balance = account_balance + ? WHERE customer_id = ?";
            $stmt_update_balance = $conn->prepare($sql_update_customer_balance);
            if (!$stmt_update_balance) {
                throw new Exception("Error preparing balance update statement: " . $conn->error);
            }
            $stmt_update_balance->bind_param("di", $balance, $customer_id);
            $stmt_update_balance->execute();
            
            // Commit the transaction
            $conn->commit();

            // Clear the cart session
            unset($_SESSION['cart']);

            // Redirect with success message
            $message = urlencode("Sale processed successfully! Invoice #{$sale_id}. Change due: $" . number_format($paid_amount - $subtotal, 2));
            header("Location: index.php?customer_name=" . urlencode($_SESSION['current_customer_name']) . "&status=success&message={$message}");
            exit();

        } catch (Exception $e) {
            // Rollback the transaction on error
            $conn->rollback();
            $error_message = urlencode("Transaction failed: " . $e->getMessage());
            header("Location: index.php?customer_name=" . urlencode($_SESSION['current_customer_name']) . "&status=error&message={$error_message}");
            exit();
        }

    } else {
        $message = urlencode("Cart is empty. Please add products to the cart first.");
        header("Location: index.php?customer_name=" . urlencode($_SESSION['current_customer_name']) . "&status=warning&message={$message}");
        exit();
    }
}
?>