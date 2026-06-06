<?php
include 'db_connect.php';

$query = $_GET['query'] ?? '';
$data = [];

if (strlen($query) >= 2) {
    $query = $conn->real_escape_string($query);
    $sql = "
        SELECT DISTINCT 
            p.name AS product_name
        FROM 
            sale_items si
        JOIN sales s ON si.sale_id = s.sale_id
        JOIN products p ON si.product_id = p.product_id
        WHERE 
            p.name LIKE '%$query%'
        ORDER BY p.name ASC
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
