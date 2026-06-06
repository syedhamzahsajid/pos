<?php
include 'db_connect.php'; // or db.php depending on your connection

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = intval($_POST['product_id']);
    $list_price = floatval($_POST['list_price']);

    $stmt = $conn->prepare("UPDATE products SET list_price = ? WHERE id = ?");
    $stmt->bind_param("di", $list_price, $product_id);

    if ($stmt->execute()) {
        echo "List price updated successfully";
    } else {
        echo "Error updating list price";
    }

    $stmt->close();
    $conn->close();
}
?>
