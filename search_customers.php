<?php
include 'db_connect.php';

$query = $_GET['query'];
$sql = "SELECT customer_id, name FROM customers WHERE name LIKE '%$query%' ORDER BY name ASC";
$result = $conn->query($sql);

$customers = [];
while($row = $result->fetch_assoc()) {
    $customers[] = [
        'value' => $row['name'],
        'data' => $row['customer_id']
    ];
}

echo json_encode($customers);

$conn->close();
?>