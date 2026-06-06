<?php
include 'db_connect.php';

if (!isset($_GET['sale_id'])) {
    exit('Sale ID missing');
}

$sale_id = (int) $_GET['sale_id'];
$store_name = "Zahid Autos";

// Fetch sale details
$stmt = $conn->prepare("SELECT s.total_amount, s.sale_date, c.name AS customer_name 
                        FROM sales s 
                        JOIN customers c ON s.customer_id = c.customer_id 
                        WHERE s.sale_id = ?");
$stmt->bind_param("i", $sale_id);
$stmt->execute();
$sale = $stmt->get_result()->fetch_assoc();

// Fetch sale items
$sql_items = "SELECT 
                COALESCE(NULLIF(p.name_urdu, ''), p.name) AS product_name,
                si.quantity, si.sold_price
              FROM sale_items si
              JOIN products p ON si.product_id = p.product_id
              WHERE si.sale_id = $sale_id";
$items = $conn->query($sql_items);

// Build message
$message  = "$store_name\n";
$message .= "Invoice #$sale_id\n";
$message .= "Date: " . date('d-M-Y', strtotime($sale['sale_date'])) . "\n";
$message .= "Customer: " . $sale['customer_name'] . "\n\n";
$message .= "*Items:*\n";

while ($row = $items->fetch_assoc()) {
    $message .= "• " . $row['product_name'] . " — Qty: " . $row['quantity'] . " × " . $row['sold_price'] . "\n";
}

$message .= "\n *Total:* PKR " . number_format($sale['total_amount'], 2);


echo $message;
