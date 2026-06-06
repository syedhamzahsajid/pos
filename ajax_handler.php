<?php
// ajax_handler.php
session_start();
include 'db_connect.php'; // $conn is mysqli connection

header('Content-Type: application/json; charset=utf-8');

// ------------------------
// Ensure cart exists
// ------------------------
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// ------------------------
// Helper: unified JSON response
// ------------------------
function json_response($arr) {
    echo json_encode($arr);
    exit;
}

// ------------------------
// Helper: render cart HTML
// ------------------------
function render_cart_html() {
    $subtotal = 0.0;
    ob_start();

    if (empty($_SESSION['cart'])) {
        echo "<div class='alert alert-info'>Your cart is empty. Please add some products.</div>";
    } else {
        echo "<table class='table table-bordered h-table'>";
        echo "<thead><tr><th>Item</th><th>Price</th><th>Qty</th><th>Total</th><th>Action</th></tr></thead>";
        echo "<tbody id='cart-table-body' class='cart-table-body'>";

        foreach ($_SESSION['cart'] as $idx => $it) {
            $product_id = htmlspecialchars($it['product_id']);
            $name = htmlspecialchars($it['name']);
            $price = number_format((float)$it['price'], 2, '.', '');
            $quantity = intval($it['quantity']);
            $type = htmlspecialchars($it['type'] ?? 'retail');
            $item_total = (float)$it['price'] * $quantity;
            $subtotal += $item_total;

            $type_label = ($type === 'discount') ? '<span class="badge bg-warning text-dark ms-2">Discounted</span>' : '';

            echo "<tr data-product-id=\"{$product_id}\">";
            echo "<td>{$name}{$type_label}</td>";

            $disabled = ($type === 'discount') ? 'disabled' : '';
            $hidden_price_input = ($type === 'discount') ? "<input type='hidden' name='price' value='{$price}'>" : "";
            $hidden_type_input = ($type === 'discount') ? "<input type='hidden' name='type' value='discount'>" : "";

            echo "<form style='display:contents;' class='cart-update-form'>";
            echo "<input type='hidden' name='action' value='update_cart'>";
            echo "<input type='hidden' name='product_id' value='{$product_id}'>";
            echo "<td style='width:30%'>";
            echo "<input type='number' step='0.01' name='price' class='form-control form-control-sm price-input' value='{$price}' {$disabled}>";
            echo $hidden_price_input;
            echo "<select name='type' class='form-select form-select-sm mt-1 type-select' {$disabled}>";
            echo "<option value='retail' " . ($type === 'retail' ? 'selected' : '') . ">Retail</option>";
            echo "<option value='wholesale' " . ($type === 'wholesale' ? 'selected' : '') . ">Wholesale</option>";
            echo "<option value='discount' " . ($type === 'discount' ? 'selected' : '') . " disabled>Discount</option>";
            echo "</select>";
            echo $hidden_type_input;
            echo "</td>";

            echo "<td style='width:15%'>";
            echo "<input type='number' name='quantity' class='form-control form-control-sm qty-input' value='{$quantity}' min='1'>";
            echo "</td>";

            echo "<td class='item-total-display'>" . number_format($item_total, 2) . "</td>";
            echo "</form>";

            echo "<td>";
            echo "<form style='display:inline;' class='cart-remove-form'>";
            echo "<input type='hidden' name='action' value='remove_item'>";
            echo "<input type='hidden' name='product_id' value='{$product_id}'>";
            echo "<button type='submit' class='btn btn-danger btn-sm mt-1'>Remove</button>";
            echo "</form>";
            echo "</td>";

            echo "</tr>";
        }

        echo "</tbody>";
        echo "<tfoot>";
        echo "<tr>";
        echo "<td colspan='3' class='text-end'><strong>Subtotal:</strong></td>";
        echo "<td><strong id='grand-subtotal'>" . number_format($subtotal, 2) . "</strong></td>";
        echo "<td></td>";
        echo "</tr>";
        echo "</tfoot>";
        echo "</table>";

        if (!empty($_SESSION['current_customer_id']) && !empty($_SESSION['cart'])) {
            $customer_id = intval($_SESSION['current_customer_id']);
            echo '<form action="process_sale.php" method="POST">';
            echo '<input type="hidden" name="customer_id" value="' . $customer_id . '">';
            echo '<div class="mb-3">';
            echo '<label for="paid_amount" class="form-label">Amount Paid</label>';
            echo '<input type="number" step="0.01" name="paid_amount" id="paid_amount" class="form-control" required>';
            echo '</div>';
            echo '<button type="submit" class="btn btn-success w-100">Process Sale</button>';
            echo '</form>';
        } else {
            echo "<div class='alert alert-warning'>Please select a customer and add at least one item to the cart to process a sale.</div>";
        }
    }

    $html = ob_get_clean();
    return ['html' => $html, 'subtotal' => $subtotal];
}

// ------------------------
// Helper: render current customer
// ------------------------
function render_current_customer_html() {
    global $conn;
    if (isset($_SESSION['current_customer_id'])) {
        $cid = intval($_SESSION['current_customer_id']);
        $stmt = $conn->prepare("SELECT name, account_balance FROM customers WHERE customer_id = ? LIMIT 1");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $balance_class = ($row['account_balance'] >= 0) ? 'text-success' : 'text-danger';
            $name = htmlspecialchars($row['name']);
            $bal = number_format($row['account_balance'], 2);
            $stmt->close();
            return "<div class='alert alert-success'>Current Customer: <strong>{$name}</strong><br>Account Balance: <strong class='{$balance_class}'>{$bal}</strong></div>";
        }
        $stmt->close();
    }
    return "";
}

// ------------------------
// Get action
// ------------------------
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ------------------------
// ACTION HANDLERS
// ------------------------

// ---- Search Products ----
if ($action === 'search_product') {
    $term = trim($_POST['term'] ?? $_GET['term'] ?? '');
    if ($term === '') json_response(['status'=>'error','message'=>'Empty search term']);

    $like = "%{$term}%";
    $stmt = $conn->prepare("
        SELECT product_id, name, sku, retail_price, wholesale_price, stock
        FROM products
        WHERE name LIKE ? OR sku LIKE ?
        ORDER BY name ASC
        LIMIT 20
    ");
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    $results = [];
    while ($row = $res->fetch_assoc()) {
        $row['product_id'] = (int)$row['product_id'];
        $row['retail_price'] = (float)$row['retail_price'];
        $row['wholesale_price'] = (float)$row['wholesale_price'];
        $row['stock'] = (int)$row['stock'];
        $results[] = $row;
    }
    $stmt->close();
    json_response(['status'=>'success','results'=>$results]);
}

// ---- Search Customers ----
if ($action === 'search_customers') {
    $term = trim($_POST['term'] ?? $_GET['term'] ?? '');
    $results = [];
    if ($term !== '') {
        $like = "%{$term}%";
        $stmt = $conn->prepare("SELECT customer_id, name, account_balance FROM customers WHERE name LIKE ? OR phone LIKE ? ORDER BY name ASC LIMIT 20");
        $stmt->bind_param("ss", $like, $like);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $row['customer_id'] = (int)$row['customer_id'];
            $row['account_balance'] = (float)$row['account_balance'];
            $results[] = $row;
        }
        $stmt->close();
    }
    json_response(['status'=>'success', 'results'=>$results]);
}

// ---- Add Customer Instant ----
if ($action === 'add_customer_instant') {
    $name = trim($_POST['new_customer_name'] ?? '');
    if ($name === '') json_response(['status'=>'error','message'=>'Customer name is required']);
    $stmt = $conn->prepare("INSERT INTO customers (name) VALUES (?)");
    $stmt->bind_param("s", $name);
    if ($stmt->execute()) {
        $id = $stmt->insert_id;
        $_SESSION['current_customer_id'] = $id;
        $_SESSION['current_customer_name'] = $name;
        $stmt->close();
        $render = render_cart_html();
        $customer_html = render_current_customer_html();
        json_response([
            'status'=>'success',
            'message'=>'Customer added',
            'customer_id'=>$id,
            'customer_name'=>$name,
            'cart_html'=>$render['html'],
            'grand_subtotal'=>number_format($render['subtotal'],2),
            'customer_html'=>$customer_html
        ]);
    } else {
        $stmt->close();
        json_response(['status'=>'error','message'=>$conn->error]);
    }
}

// ---- Select Customer ----
if ($action === 'select_customer') {
    $cid = intval($_POST['customer_id'] ?? $_GET['customer_id'] ?? 0);
    if ($cid <= 0) json_response(['status'=>'error','message'=>'Invalid customer ID']);
    $stmt = $conn->prepare("SELECT customer_id, name FROM customers WHERE customer_id=? LIMIT 1");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $_SESSION['current_customer_id'] = $row['customer_id'];
        $_SESSION['current_customer_name'] = $row['name'];
        $stmt->close();
        $render = render_cart_html();
        $customer_html = render_current_customer_html();
        json_response([
            'status'=>'success',
            'message'=>'Customer selected',
            'customer_id'=>$row['customer_id'],
            'customer_name'=>$row['name'],
            'cart_html'=>$render['html'],
            'grand_subtotal'=>number_format($render['subtotal'],2),
            'customer_html'=>$customer_html
        ]);
    } else {
        $stmt->close();
        json_response(['status'=>'error','message'=>'Customer not found']);
    }
}

// ---- Add Product Instant ----
if ($action === 'add_product_instant') {
    $name = trim($_POST['new_product_name'] ?? $_POST['name'] ?? '');
    $name_urdu = trim($_POST['new_product_name_urdu'] ?? '');
    $sku = trim($_POST['new_product_sku'] ?? '');
    $retail = floatval($_POST['new_product_price'] ?? 0);
    $wholesale = floatval($_POST['new_product_wholesale_price'] ?? $retail);
    $stock = intval($_POST['new_product_stock'] ?? 0);
    $supplier = trim($_POST['new_product_supplier'] ?? '');
    $category = trim($_POST['new_product_category'] ?? '');

    if ($name === '') json_response(['status'=>'error','message'=>'Product name required']);
    if ($sku === '') {
        $sku = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($name));
        $sku = trim($sku, '-');
    }

    $category_id = null;
    if ($category !== '') {
        $cstmt = $conn->prepare("SELECT category_id FROM categories WHERE category_name=? LIMIT 1");
        $cstmt->bind_param("s", $category);
        $cstmt->execute();
        $cres = $cstmt->get_result();
        if ($crow = $cres->fetch_assoc()) {
            $category_id = $crow['category_id'];
        } else {
            $ins = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
            $ins->bind_param("s", $category);
            $ins->execute();
            $category_id = $ins->insert_id;
            $ins->close();
        }
        $cstmt->close();
    }

    $supplier_id = null;
    if ($supplier !== '') {
        $sstmt = $conn->prepare("SELECT supplier_id FROM suppliers WHERE supplier_name=? LIMIT 1");
        $sstmt->bind_param("s", $supplier);
        $sstmt->execute();
        $sres = $sstmt->get_result();
        if ($srow = $sres->fetch_assoc()) {
            $supplier_id = $srow['supplier_id'];
        } else {
            $ins2 = $conn->prepare("INSERT INTO suppliers (supplier_name) VALUES (?)");
            $ins2->bind_param("s", $supplier);
            $ins2->execute();
            $supplier_id = $ins2->insert_id;
            $ins2->close();
        }
        $sstmt->close();
    }

    if ($category_id === null) {
        $query = $conn->prepare("INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, stock, category_id) VALUES (?, ?, ?, ?, ?, ?, NULL)");
        $query->bind_param("sssddi", $name, $name_urdu, $sku, $retail, $wholesale, $stock);
    } else {
        $query = $conn->prepare("INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, stock, category_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $query->bind_param("sssddii", $name, $name_urdu, $sku, $retail, $wholesale, $stock, $category_id);
    }

    if ($query->execute()) {
        $pid = $query->insert_id;
        if ($supplier_id) {
            $insps = $conn->prepare("INSERT INTO product_suppliers (product_id, supplier_id) VALUES (?, ?)");
            $insps->bind_param("ii", $pid, $supplier_id);
            $insps->execute();
            $insps->close();
        }
        $query->close();
        json_response(['status'=>'success','message'=>'Product added','product_id'=>$pid]);
    } else {
        $query->close();
        json_response(['status'=>'error','message'=>$conn->error]);
    }
}

// ---- Add To Cart ----
if ($action === 'add_to_cart') {
    $product_id = intval($_POST['product_id'] ?? $_POST['id'] ?? 0);
    $qty = max(1, intval($_POST['qty'] ?? $_POST['quantity'] ?? 1));
    $type = $_POST['type'] ?? 'retail';
    if ($product_id <= 0) json_response(['status'=>'error','message'=>'Invalid product id']);

    $stmt = $conn->prepare("SELECT product_id, name, retail_price, wholesale_price FROM products WHERE product_id=? LIMIT 1");
    $stmt->bind_param("i",$product_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $price = ($type==='wholesale')?(float)$row['wholesale_price']:(float)$row['retail_price'];
        $found=false;
        foreach ($_SESSION['cart'] as $k=>$it) {
            if ($it['product_id']==$product_id && $it['type']==$type) {
                $_SESSION['cart'][$k]['quantity']+=$qty;
                $found=true;
                break;
            }
        }
        if (!$found) {
            $_SESSION['cart'][]=[
                'product_id'=>$product_id,
                'name'=>$row['name'],
                'retail_price'=>$row['retail_price'],
                'wholesale_price'=>$row['wholesale_price'],
                'price'=>$price,
                'quantity'=>$qty,
                'type'=>$type
            ];
        }
        $render=render_cart_html();
        json_response(['status'=>'success','message'=>'Added to cart','cart_html'=>$render['html'],'grand_subtotal'=>number_format($render['subtotal'],2)]);
    } else {
        json_response(['status'=>'error','message'=>'Product not found']);
    }
}

// ---- Add Items With Discount ----
if ($action==='add_items_with_discount') {
    $ids=$_POST['product_id']??[];
    $names=$_POST['name']??[];
    $prices=$_POST['calculated_price']??[];
    $qtys=$_POST['quantity']??[];
    $count=max(count($ids),count($names),count($prices),count($qtys));
    for($i=0;$i<$count;$i++){
        $pid=intval($ids[$i]??0);
        $nm=$names[$i]??'Item';
        $pr=floatval($prices[$i]??0);
        $q=max(1,intval($qtys[$i]??1));
        $found=false;
        foreach($_SESSION['cart'] as $k=>$it){
            if($it['product_id']==$pid && $it['name']==$nm){
                $_SESSION['cart'][$k]['quantity']+=$q;
                $found=true;
                break;
            }
        }
        if(!$found){
            $_SESSION['cart'][]=[
                'product_id'=>$pid,
                'name'=>$nm,
                'retail_price'=>0,
                'wholesale_price'=>0,
                'price'=>$pr,
                'quantity'=>$q,
                'type'=>'discount'
            ];
        }
    }
    $render=render_cart_html();
    json_response(['status'=>'success','message'=>'Discounted items added','cart_html'=>$render['html'],'grand_subtotal'=>number_format($render['subtotal'],2)]);
}

// ---- Update Cart ----
if ($action==='update_cart') {
    $product_id=intval($_POST['product_id']??0);
    $new_qty=max(1,intval($_POST['quantity']??1));
    $new_price=floatval($_POST['price']??0);
    $new_type=$_POST['type']??'retail';
    foreach($_SESSION['cart'] as $k=>$it){
        if($it['product_id']==$product_id && ($it['type']!=='discount' || $it['name']==($_POST['name']??$it['name']))){
            $_SESSION['cart'][$k]['quantity']=$new_qty;
            if($it['type']!=='discount'){
                $_SESSION['cart'][$k]['price']=$new_price;
                $_SESSION['cart'][$k]['type']=$new_type;
            }
            break;
        }
    }
    $render=render_cart_html();
    json_response(['status'=>'success','message'=>'Cart updated','cart_html'=>$render['html'],'grand_subtotal'=>number_format($render['subtotal'],2)]);
}

// ---- Remove Item ----
if ($action==='remove_item') {
    $product_id=intval($_POST['product_id']??0);
    $_SESSION['cart']=array_values(array_filter($_SESSION['cart'],fn($it)=>$it['product_id']!=$product_id));
    $render=render_cart_html();
    json_response(['status'=>'success','message'=>'Item removed','cart_html'=>$render['html'],'grand_subtotal'=>number_format($render['subtotal'],2)]);
}

// ---- Discount Products ----
if ($action==='discount_products') {
    $res=$conn->query("SELECT product_id, name, IFNULL(retail_price,0) AS price FROM products ORDER BY name ASC");
    $results=[];
    while($row=$res->fetch_assoc()){
        $row['product_id']=(int)$row['product_id'];
        $row['price']=(float)$row['price'];
        $results[]=$row;
    }
    json_response(['status'=>'success','results'=>$results]);
}

json_response(['status'=>'error','message'=>'Invalid action']);
