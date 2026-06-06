<?php
include 'db_connect.php';

if (isset($_POST['order']) && is_array($_POST['order'])) {
    foreach ($_POST['order'] as $index => $category_id) {
        $stmt = $conn->prepare("UPDATE categories SET sort_order = ? WHERE category_id = ?");
        $stmt->bind_param("ii", $index, $category_id);
        $stmt->execute();
    }
    echo "Category order updated!";
} else {
    echo "No order received.";
}
