<?php
include 'db_connect.php';

$query = $_GET['query'] ?? '';
$data = [];

if (strlen($query) >= 2) {
    $query = $conn->real_escape_string($query);
    $sql = "
        SELECT 
            p.name AS product_name,
            si.quantity,
            s.sale_date,
            c.name AS customer_name
        FROM 
            sale_items si
        JOIN sales s ON si.sale_id = s.sale_id
        JOIN customers c ON s.customer_id = c.customer_id
        JOIN products p ON si.product_id = p.product_id
        WHERE 
            p.name LIKE '%$query%' OR p.sku LIKE '%$query%'
        ORDER BY s.sale_date DESC
        LIMIT 10;
    ";
    $result = $conn->query($sql);
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
}

header('Content-Type: application/json');
echo json_encode($data);
?>
