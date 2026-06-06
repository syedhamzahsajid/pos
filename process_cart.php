<?php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Invalid request.', 'cart' => []];

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    $action = $_POST['action'];

    switch ($action) {
        case 'add_to_cart':
            if (isset($_POST['product_id']) && isset($_POST['quantity']) && isset($_POST['type'])) {
                $product_id = intval($_POST['product_id']);
                $quantity = intval($_POST['quantity']);
                $type = $_POST['type'];

                $stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
                $stmt->bind_param("i", $product_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $product_info = $result->fetch_assoc();
                    $price = ($type == 'wholesale') ? $product_info['wholesale_price'] : $product_info['retail_price'];
                    
                    $item_exists = false;
                    foreach ($_SESSION['cart'] as $key => $item) {
                        if ($item['product_id'] == $product_id && $item['type'] == $type) {
                            $_SESSION['cart'][$key]['quantity'] += $quantity;
                            $item_exists = true;
                            break;
                        }
                    }
                    
                    if (!$item_exists) {
                        $_SESSION['cart'][] = [
                            'product_id' => $product_id,
                            'name' => $product_info['name'],
                            'price' => $price,
                            'quantity' => $quantity,
                            'type' => $type
                        ];
                    }
                    $response = ['status' => 'success', 'message' => 'Item added to cart.', 'cart' => array_values($_SESSION['cart'])];
                } else {
                    $response['message'] = 'Product not found.';
                }
                $stmt->close();
            }
            break;

        case 'update_cart':
            if (isset($_POST['product_id']) && isset($_POST['quantity']) && isset($_POST['price']) && isset($_POST['type'])) {
                $product_id = intval($_POST['product_id']);
                $new_qty = intval($_POST['quantity']);
                $new_price = floatval($_POST['price']);
                $new_type = $_POST['type'];

                foreach ($_SESSION['cart'] as $key => $item) {
                    if ($item['product_id'] == $product_id) {
                        $_SESSION['cart'][$key]['quantity'] = max(1, $new_qty);
                        $_SESSION['cart'][$key]['price'] = $new_price;
                        $_SESSION['cart'][$key]['type'] = $new_type;
                        break;
                    }
                }
                $response = ['status' => 'success', 'message' => 'Cart updated.', 'cart' => array_values($_SESSION['cart'])];
            }
            break;

        case 'remove_item':
            if (isset($_POST['product_id'])) {
                $product_id_to_remove = intval($_POST['product_id']);
                $_SESSION['cart'] = array_values(array_filter($_SESSION['cart'], function($item) use ($product_id_to_remove) {
                    return $item['product_id'] != $product_id_to_remove;
                }));
                $response = ['status' => 'success', 'message' => 'Item removed from cart.', 'cart' => array_values($_SESSION['cart'])];
            }
            break;
    }
}

echo json_encode($response);
$conn->close();
?>