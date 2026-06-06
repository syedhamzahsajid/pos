<?php
include 'db_connect.php';

header('Content-Type: application/json');

$search_term = '';
if (isset($_GET['query'])) {
    $search_term = $_GET['query'];
} elseif (isset($_GET['q'])) {
    $search_term = $_GET['q'];
}

$query = $conn->real_escape_string($search_term);
$products = [];

if (strlen($query) > 1) {
    // We join the new tables to retrieve the category name and a list of all suppliers
    $sql = "
        SELECT
            p.product_id,
            p.name,
            p.name_urdu,
            p.sku,
            p.wholesale_price,
            p.retail_price,
            p.stock,
            p.list_price,
            c.category_name,
            GROUP_CONCAT(s.supplier_name SEPARATOR ', ') AS suppliers
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN product_suppliers ps ON p.product_id = ps.product_id
        LEFT JOIN suppliers s ON ps.supplier_id = s.supplier_id
        WHERE p.name LIKE '%$query%' OR p.sku LIKE '%$query%'
        GROUP BY p.product_id
        LIMIT 10
    ";
    
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
    }
}

echo json_encode($products);
$conn->close();
?>