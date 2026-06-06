<?php
include 'db_connect.php';

header('Content-Type: application/json');

$customer_id = $_GET['customer_id'];
$product_id = $_GET['product_id'];

$sql = "SELECT sold_price FROM sale_items 
        JOIN sales ON sale_items.sale_id = sales.sale_id
        WHERE sales.customer_id = '$customer_id' AND sale_items.product_id = '$product_id'
        ORDER BY sales.sale_date DESC LIMIT 1";

$result = $conn->query($sql);

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo json_encode(['last_rate' => $row['sold_price']]);
} else {
    echo json_encode(['last_rate' => null]);
}

$conn->close();
?>