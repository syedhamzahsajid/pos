<?php
include 'db_connect.php';
header('Content-Type: application/json');

// Validate input
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sale_id     = $_POST['sale_id'] ?? null;
    $product_id  = $_POST['product_id'] ?? null;
    $quantity    = $_POST['quantity'] ?? 1;
    $sold_price  = $_POST['sold_price'] ?? 0;
    $type        = $_POST['type'] ?? 'discounted';

    if (!$sale_id || !$product_id) {
        echo json_encode(['status' => 'error', 'message' => 'Missing sale_id or product_id']);
        exit;
    }

    // Insert discounted item
    $sql = "INSERT INTO sale_items (sale_id, product_id, quantity, sold_price, type)
            VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiids", $sale_id, $product_id, $quantity, $sold_price, $type);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Discounted item added']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }

    $stmt->close();
    $conn->close();
}
?>
