<?php
session_start();
include 'db_connect.php'; // Your database connection file

// Force connection charset to utf8mb4 just in case
$conn->set_charset("utf8mb4");

echo "<h3>Starting Database Scrambled Character Cleanup...</h3>";

// 1. Fetch all products
$query = "SELECT product_id, name, name_urdu FROM products";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    $update_stmt = $conn->prepare("UPDATE products SET name = ?, name_urdu = ? WHERE product_id = ?");
    $fixed_count = 0;

    while ($row = $result->fetch_assoc()) {
        $pid = $row['product_id'];
        $original_name = $row['name'];
        $original_urdu = $row['name_urdu'];

        // Regex pattern identifying the scrambled Mojibake characters
        $mojibake_pattern = '/[øùúûýª²³¹ºáâãäåæçèéêëìíîïðñòóôõö×÷øùúûüýþÿ]/u';

        $needs_update = false;
        $new_name = $original_name;
        $new_urdu = $original_urdu;

        // Clean the English name column if it contains scrambled junk
        if (preg_match($mojibake_pattern, $original_name)) {
            $new_name = preg_replace($mojibake_pattern, '', $original_name);
            // Clean up double spaces left behind by stripped characters
            $new_name = preg_replace('/\s+/', ' ', $new_name); 
            $new_name = trim($new_name);
            $needs_update = true;
        }

        // Clean the Urdu name column if it contains scrambled junk
        if (preg_match($mojibake_pattern, $original_urdu)) {
            $new_urdu = preg_replace($mojibake_pattern, '', $original_urdu);
            $new_urdu = preg_replace('/\s+/', ' ', $new_urdu);
            $new_urdu = trim($new_urdu);
            
            // If cleaning the Urdu column leaves it blank, set it to NULL 
            // so the Dictionary page knows it needs a fresh translation
            if (empty($new_urdu)) {
                $new_urdu = null;
            }
            $needs_update = true;
        }

        // If changes were made, save them back to the row
        if ($needs_update) {
            $update_stmt->bind_param("ssi", $new_name, $new_urdu, $pid);
            $update_stmt->execute();
            $fixed_count++;
            
            echo "Fixed ID $pid: Cluttered text converted to: <strong>" . htmlspecialchars($new_name) . "</strong><br>";
        }
    }
    
    $update_stmt->close();
    echo "<br><strong>Done! Successfully cleaned up $fixed_count items in your database.</strong>";
} else {
    echo "No products found to clean.";
}
?>