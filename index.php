<?php
   session_start();
   include 'db_connect.php';
   
   // --- Handle POST requests first, as they modify the session ---
   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
       if ($_POST['action'] == 'add_customer_instant') {
           $new_customer_name = $conn->real_escape_string($_POST['new_customer_name']);
           
           // Insert new customer
           $sql_add_customer = "INSERT INTO customers (name) VALUES ('$new_customer_name')";
           if ($conn->query($sql_add_customer) === TRUE) {
               $customer_id = $conn->insert_id;
               $_SESSION['current_customer_id'] = $customer_id;
               $_SESSION['current_customer_name'] = $new_customer_name;
               // The header redirect will reload the page with the new session data
               header("Location: index.php?customer_name=" . urlencode($new_customer_name));
               exit();
           } else {
               echo "<div class='alert alert-danger'>Error adding customer: " . $conn->error . "</div>";
           }
           
       } elseif ($_POST['action'] == 'add_product_instant') {
           $name = $conn->real_escape_string($_POST['new_product_name']);
           $name_urdu = $conn->real_escape_string(isset($_POST['new_product_name_urdu']) ? $_POST['new_product_name_urdu'] : '');
           $sku = $conn->real_escape_string(isset($_POST['new_product_sku']) ? $_POST['new_product_sku'] : '');
           $retail_price = $conn->real_escape_string(isset($_POST['new_product_price']) ? $_POST['new_product_price'] : 0);
           $wholesale_price = $conn->real_escape_string(isset($_POST['new_product_wholesale_price']) ? $_POST['new_product_wholesale_price'] : $retail_price);
           $stock = $conn->real_escape_string(isset($_POST['new_product_stock']) ? $_POST['new_product_stock'] : 0);
           $supplier_name = $conn->real_escape_string(isset($_POST['new_product_supplier']) ? $_POST['new_product_supplier'] : '');
           $category_name = $conn->real_escape_string(isset($_POST['new_product_category']) ? $_POST['new_product_category'] : '');
           
           // If SKU is not provided from the form, generate it.
           if (empty($sku)) {
               $sku = str_replace(' ', '-', strtolower($name));
           }
           
           // Get or create category
           $category_id = null;
           if (!empty($category_name)) {
               $sql_category = "SELECT category_id FROM categories WHERE category_name = '$category_name' LIMIT 1";
               $result_category = $conn->query($sql_category);
               if ($result_category->num_rows > 0) {
                   $category_id = $result_category->fetch_assoc()['category_id'];
               } else {
                   $conn->query("INSERT INTO categories (category_name) VALUES ('$category_name')");
                   $category_id = $conn->insert_id;
               }
           }
           
           // Get or create supplier
           $supplier_id = null;
           if (!empty($supplier_name)) {
               $sql_supplier = "SELECT supplier_id FROM suppliers WHERE supplier_name = '$supplier_name' LIMIT 1";
               $result_supplier = $conn->query($sql_supplier);
               if ($result_supplier->num_rows > 0) {
                   $supplier_id = $result_supplier->fetch_assoc()['supplier_id'];
               } else {
                   $conn->query("INSERT INTO suppliers (supplier_name) VALUES ('$supplier_name')");
                   $supplier_id = $conn->insert_id;
               }
           }
           
           $sql_add_product = "INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, stock, category_id) VALUES ('$name', '$name_urdu', '$sku', '$retail_price', '$wholesale_price', '$stock', " . ($category_id ? $category_id : "NULL") . ")";
           
           if ($conn->query($sql_add_product) === TRUE) {
               $product_id = $conn->insert_id;
               if ($supplier_id) {
                   $conn->query("INSERT INTO product_suppliers (product_id, supplier_id) VALUES ('$product_id', '$supplier_id')");
               }
           } else {
               echo "<div class='alert alert-danger'>Error adding product: " . $conn->error . "</div>";
           }
           header("Location: index.php?customer_name=" . urlencode(isset($_SESSION['current_customer_name']) ? $_SESSION['current_customer_name'] : '') . "&product_query=" . urlencode($name));
           exit();
           
       } if (isset($_POST['action']) && $_POST['action'] === 'add_to_cart') {
        $product_id = intval($_POST['product_id'] ?? 0);
        $type = $_POST['type'] ?? 'retail';
        $qty = intval($_POST['qty'] ?? 1);
        if ($qty < 1) $qty = 1;
    
        $sql = "SELECT * FROM products WHERE product_id = $product_id LIMIT 1";
        $res = $conn->query($sql);
        if ($res && $res->num_rows > 0) {
            $product = $res->fetch_assoc();
    
            $price = ($type === 'wholesale') ? $product['wholesale_price'] : $product['retail_price'];
    
            if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];
    
            // If already in cart, increase quantity instead of adding duplicate
            $found = false;
            foreach ($_SESSION['cart'] as &$item) {
                if ($item['product_id'] == $product_id && $item['type'] == $type) {
                    $item['quantity'] += $qty; // ✅ add qty properly
                    $found = true;
                    break;
                }
            }
            unset($item);
    
            if (!$found) {
                $_SESSION['cart'][] = [
                    'product_id' => $product_id,
                    'name' => $product['name'],
                    'price' => $price,
                    'quantity' => $qty,
                    'type' => $type
                ];
            }
        }
    
        header("Location: index.php");
        exit;
    }
    elseif ($_POST['action'] == 'add_to_cart_last_rate') {
    $product_id = intval($_POST['product_id'] ?? 0);
    $price = floatval($_POST['price'] ?? 0);
    $qty = intval($_POST['qty'] ?? 1);
    if ($qty < 1) $qty = 1;

    $sql = "SELECT * FROM products WHERE product_id = $product_id LIMIT 1";
    $res = $conn->query($sql);

    if ($res && $res->num_rows > 0) {
        $product = $res->fetch_assoc();

        if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

        $found = false;

        foreach ($_SESSION['cart'] as &$item) {
            if ($item['product_id'] == $product_id && $item['type'] == 'last_rate') {
                $item['quantity'] += $qty;
                $found = true;
                break;
            }
        }
        unset($item);

        if (!$found) {
            $_SESSION['cart'][] = [
                'product_id' => $product_id,
                'name' => $product['name'] . " (Last Rate)",
                'price' => $price,
                'quantity' => $qty,
                'type' => 'last_rate'
            ];
        }
    }

    header("Location: index.php");
    exit;
}
        elseif ($_POST['action'] == 'add_items_with_discount') { // <-- NEW ACTION HANDLER FOR MULTIPLE ITEMS
           
           // This handles the array of discounted items submitted from the modal
           $product_ids = isset($_POST['product_id']) ? $_POST['product_id'] : [];
           $names = isset($_POST['name']) ? $_POST['name'] : [];
           $calculated_prices = isset($_POST['calculated_price']) ? $_POST['calculated_price'] : [];
           $quantities = isset($_POST['quantity']) ? $_POST['quantity'] : [];
           
           for ($i = 0; $i < count($product_ids); $i++) {
               $product_id = $product_ids[$i];
               $name = $names[$i];
               $calculated_price = (float)$calculated_prices[$i];
               $quantity = (int)$quantities[$i];
               
               // Add to cart with the final calculated price
               $item_exists = false;
               foreach ($_SESSION['cart'] as $key => $item) {
                   // We use the full name as a differentiator here to allow different discount % of the same item
                   if ($item['product_id'] == $product_id && $item['name'] == $name) { 
                       $_SESSION['cart'][$key]['quantity'] += $quantity;
                       $item_exists = true;
                       break;
                   }
               }
               
               if (!$item_exists) {
                   $_SESSION['cart'][] = [
                       'product_id' => $product_id,
                       'name' => $name,
                       'retail_price' => 0, 
                       'wholesale_price' => 0, 
                       'price' => $calculated_price, // The FINAL price after discount
                       'quantity' => $quantity,
                       'type' => 'discount' // Mark it clearly
                   ];
               }
           }
           
       } elseif ($_POST['action'] == 'update_cart') {
           $product_id = $_POST['product_id'];
           $new_qty = $_POST['quantity'];
           $new_price = $_POST['price'];
           $new_type = $_POST['type'];
           
           foreach ($_SESSION['cart'] as $key => $item) {
               if ($item['product_id'] == $product_id) {
                   $_SESSION['cart'][$key]['quantity'] = max(1, (int)$new_qty);
                   $_SESSION['cart'][$key]['price'] = (float)$new_price;
                   $_SESSION['cart'][$key]['type'] = $new_type;
                   break;
               }
           }
       } elseif ($_POST['action'] == 'remove_item') {
           $product_id_to_remove = $_POST['product_id'];
           
           // The original logic used array_filter which removes ALL instances of the item, which might be correct 
           // if the user wants to remove all items with that ID regardless of price/type.
           $_SESSION['cart'] = array_filter($_SESSION['cart'], function($item) use ($product_id_to_remove) {
               return $item['product_id'] != $product_id_to_remove;
           });
           
           // Re-index the array after filtering
           $_SESSION['cart'] = array_values($_SESSION['cart']);
           
       }
       // Redirect after handling POST to prevent resubmission
       header("Location: " . $_SERVER['HTTP_REFERER']);
       exit();
   }
   
   // --- Now determine if a customer is found based on GET or SESSION ---
   $customer_found = false;
   $customer_id = null;
   $customer_name_search = isset($_GET['customer_name']) ? $conn->real_escape_string($_GET['customer_name']) : null;
   $customer_id_get = isset($_GET['customer_id']) ? $_GET['customer_id'] : null;
   
   if ($customer_id_get) {
       // This part handles the selection from the live search
       $sql_customer = "SELECT customer_id, name, account_balance FROM customers WHERE customer_id = '{$customer_id_get}' LIMIT 1";
       $result_customer = $conn->query($sql_customer);
       
       if ($result_customer->num_rows > 0) {
           $customer_data = $result_customer->fetch_assoc();
           $customer_found = true;
           $customer_id = $customer_data['customer_id'];
           $_SESSION['current_customer_id'] = $customer_id;
           $_SESSION['current_customer_name'] = $customer_data['name'];
       }
   } elseif ($customer_name_search) {
       // This part is for the traditional form submission
       $sql_customer = "SELECT customer_id, name, account_balance FROM customers WHERE name LIKE '%$customer_name_search%' LIMIT 1";
       $result_customer = $conn->query($sql_customer);
       
       if ($result_customer->num_rows > 0) {
           $customer_data = $result_customer->fetch_assoc();
           $customer_found = true;
           $customer_id = $customer_data['customer_id'];
           $_SESSION['current_customer_id'] = $customer_id;
           $_SESSION['current_customer_name'] = $customer_data['name'];
           
       } else {
           unset($_SESSION['current_customer_id']);
           unset($_SESSION['current_customer_name']);
       }
   } elseif (isset($_SESSION['current_customer_id'])) {
       $customer_found = true;
       $customer_id = $_SESSION['current_customer_id'];
   }
   // Initialize the cart if it doesn't exist
   if (!isset($_SESSION['cart'])) {
       $_SESSION['cart'] = [];
   }
   ?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>POS</title>
      <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
      <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
      <style>
          /* Reset the counter on the cart table body */
#cart-table-body {
    counter-reset: itemCounter;
}

/* Increment counter and set style for the first cell of every row */
#cart-table-body tr {
    counter-increment: itemCounter;
}

/* Target the first column to show the red number */
#cart-table-body tr td:first-child::before {
    content: counter(itemCounter);
    color: red;
    font-weight: bold;
}
         .search-container { position: relative; }
         .search-results {
         position: absolute;
         width: 100%;
         z-index: 1000;
         }
         .urdu-text { font-family: 'Noto Nastaliq Urdu', sans-serif; }
         /* Custom style to make the discount button stand out */
         .discount-btn {
         background-color: #ffc107; /* Yellow color */
         color: #333;
         border-color: #ffc107;
         }
         .discount-btn:hover {
         background-color: #e0a800;
         border-color: #e0a800;
         }
         /* Make tbody scrollable with fixed height */
         .cart-table-body {
         display: block;          /* allows height & scroll */
         height: 280px;           /* fixed height */
         overflow-y: auto;        /* vertical scroll */
         }
         /* Keep table rows aligned */
         .cart-table-body tr {
         display: table;          /* maintain row layout */
         width: 100%;
         table-layout: fixed;     /* keep column widths aligned */
         }
         /* Ensure thead and tfoot remain proper table layout */
         .h-table thead, table tfoot {
         display: table;
         width: 100%;
         table-layout: fixed;
         }
         /* Optional scrollbar styling */
         .cart-table-body::-webkit-scrollbar {
         width: 6px;
         }
         .cart-table-body::-webkit-scrollbar-thumb {
         background-color: rgba(0,0,0,0.2);
         border-radius: 3px;
         }
      </style>
      <script>
         document.addEventListener('DOMContentLoaded', function() {
             // The original cartTable change listener is mostly for form submission handling
             // We will rely on the forms having the onchange='this.form.submit()' attribute in HTML.
         });
      </script>
   </head>
   <body>
      <?php include 'navbar.php'; ?>
      <div class="container-fluid mt-2">
         
         <div class="row">
            <div class="col-md-6">
               <div class="card">
                  <div class="card-header d-flex justify-content-between align-items-center">
                     <h4>Customer and Product Search</h4>
                     <div>
                        <button class="btn btn-sm btn-outline-success me-2" data-bs-toggle="modal" data-bs-target="#addItemModal">
                        <i class="fas fa-plus-circle me-1"></i> Add Item Instantly
                        </button>
                        <button class="btn btn-sm discount-btn" data-bs-toggle="modal" data-bs-target="#discountSearchModal">
                        <i class="fas fa-percent me-1"></i> Discount Search
                        </button>
                     </div>
                  </div>
                  <div class="card-body">
                     <div class="search-container mb-3">
                        <input type="text" id="customer-search-input" class="form-control" placeholder="Search for customer...">
                        <div id="customer-results" class="list-group search-results"></div>
                     </div>
                     <?php
                        if ($customer_name_search && !$customer_found) {
                            echo "<div class='alert alert-danger'>Customer not found.</div>";
                            echo "<div class='alert alert-info'>Would you like to add a new customer with this name?</div>";
                            // Form to add customer instantly
                            echo "<form action='index.php' method='POST' class='mb-3'>";
                            echo "<input type='hidden' name='action' value='add_customer_instant'>";
                            echo "<input type='hidden' name='new_customer_name' value='" . htmlspecialchars($customer_name_search) . "'>";
                            echo "<button type='submit' class='btn btn-success'>Add '<strong>" . htmlspecialchars($customer_name_search) . "</strong>' as new customer</button>";
                            echo "</form>";
                        } elseif(isset($_SESSION['current_customer_id'])) {
                            // Display customer and their balance if found
                            $sql_balance = "SELECT name, account_balance FROM customers WHERE customer_id = '{$_SESSION['current_customer_id']}'";
                            $result_balance = $conn->query($sql_balance);
                            $customer_data = $result_balance->fetch_assoc();
                            $balance_class = ($customer_data['account_balance'] >= 0) ? 'text-success' : 'text-danger';
                            echo "<div class='alert alert-success'>Current Customer: <strong>" . htmlspecialchars($customer_data['name']) . "</strong><br>Account Balance: <strong class='$balance_class'>" . number_format($customer_data['account_balance'], 2) . "</strong></div>";
                        }
                        ?>
                     <div class="search-container mb-3">
                        <input type="text" id="product-search-input" class="form-control" placeholder="Search product by name or SKU">
                        <div id="product-results" class="list-group search-results"></div>
                     </div>
                     <?php
$product_query = isset($_GET['product_query']) ? $conn->real_escape_string($_GET['product_query']) : null;
$product_found_flag = false;

if ($product_query) {
    $sql_product = "SELECT * FROM products WHERE name LIKE '%$product_query%' OR sku LIKE '%$product_query%'";
    $result_product = $conn->query($sql_product);
    
    if ($result_product->num_rows > 0) {
        $product_found_flag = true;
        
        echo "<div class='card shadow-sm border-0 mb-4'>";
        echo "  <div class='card-header bg-light py-2'>";
        echo "      <h6 class='card-title mb-0 text-secondary fw-bold'><i class='bi bi-box-seam me-2'></i>Products Found</h6>";
        echo "  </div>";
        echo "  <div class='card-body p-2'>";

        // Gather product IDs for last rate query
        $product_ids = [];
        while($row = $result_product->fetch_assoc()) {
            $product_ids[] = $row['product_id'];
        }
        $result_product->data_seek(0);

        $last_rates = [];
        if ($customer_found && !empty($product_ids)) {
            $product_ids_str = implode(',', $product_ids);
            $sql_last_rates = "SELECT product_id, sold_price FROM sale_items
                               JOIN sales ON sale_items.sale_id = sales.sale_id
                               WHERE sales.customer_id = '{$_SESSION['current_customer_id']}' 
                               AND sale_items.product_id IN ($product_ids_str)
                               ORDER BY sales.sale_date DESC";
            $result_last_rates = $conn->query($sql_last_rates);
            while ($rate_row = $result_last_rates->fetch_assoc()) {
                if (!isset($last_rates[$rate_row['product_id']])) {
                    $last_rates[$rate_row['product_id']] = $rate_row['sold_price'];
                }
            }
        }

        // Loop and render products as vertical blocks
        while($row = $result_product->fetch_assoc()) {
            $pid = htmlspecialchars($row['product_id']);
            
            echo "<div class='p-3 mb-3 border rounded bg-white shadow-sm'>";
            
            // Row 1: Product Name & Stock
            $stock_qty = intval($row['stock']);
            $stock_badge = ($stock_qty <= 0) ? 'bg-danger text-white' : (($stock_qty < 5) ? 'bg-warning text-dark' : 'bg-success text-white');
            
            echo "  <div class='d-flex justify-content-between align-items-start border-bottom pb-2 mb-2'>";
            echo "      <div class='fw-bold fs-6 text-dark text-wrap' style='max-width: 75%;'>" . htmlspecialchars($row['name']) . "</div>";
            echo "      <span class='badge $stock_badge px-2 py-1 small' title='Current Stock'>Stock: $stock_qty</span>";
            echo "  </div>";
            
            // Row 2: Pricing & History metrics 
            echo "  <div class='row g-2 align-items-center mb-3'>";
            
            // Prices column
            echo "      <div class='col-6 border-end'>";
            echo "          <div class='small text-muted mb-1'><span class='badge bg-secondary-subtle text-secondary me-1'>W</span> Wholesale: <strong class='text-dark'>" . number_format($row['wholesale_price'], 0) . "</strong></div>";
            echo "          <div class='small text-muted'><span class='badge bg-info-subtle text-info me-1'>R</span> Retail: <strong class='text-dark'>" . number_format($row['retail_price'], 0) . "</strong></div>";
            echo "      </div>";
            
            // Last Rate Column
            echo "      <div class='col-6 ps-3'>";
            echo "          <div class='small text-muted mb-1 fw-semibold'>Last Rates:</div>";
            if ($customer_found) {
                if (isset($last_rates[$pid]) && $last_rates[$pid] > 0) {
                    $last_rate_display = number_format($last_rates[$pid], 0);
                    $rate_val = $last_rates[$pid];
                    echo "  <span class='last-rate-click badge bg-primary px-2 py-1 fs-7' 
                                  data-id='" . intval($pid) . "' 
                                  data-rate='" . floatval($rate_val) . "' 
                                  style='cursor:pointer;' title='Click to use rate'>
                                  $last_rate_display
                            </span>";
                } else {
                    $fallback_rates = [];
                    try {
                        $stmt_fallback = $conn->prepare("
                            SELECT DISTINCT sold_price 
                            FROM sale_items 
                            WHERE product_id = ? 
                            ORDER BY sale_item_id DESC 
                            LIMIT 2
                        ");
                        if ($stmt_fallback) {
                            $stmt_fallback->bind_param("i", $pid);
                            $stmt_fallback->execute();
                            $res_fallback = $stmt_fallback->get_result();
                            while ($f_row = $res_fallback->fetch_assoc()) {
                                $fallback_rates[] = $f_row['sold_price'];
                            }
                            $stmt_fallback->close();
                        }
                    } catch (mysqli_sql_exception $e) {
                        $fallback_rates = [];
                    }

                    if (!empty($fallback_rates)) {
                        foreach ($fallback_rates as $index => $fallback_rate) {
                            $display_rate = number_format($fallback_rate, 0);
                            if ($index === 0) {
                                echo "<span class='last-rate-click badge bg-warning text-dark me-1 border border-warning fs-7' 
                                            data-id='" . intval($pid) . "' 
                                            data-rate='" . floatval($fallback_rate) . "' 
                                            style='cursor:pointer;' title='Last Store Rate'>
                                            $display_rate 🔥
                                      </span>";
                            } else {
                                echo "<span class='last-rate-click badge bg-light text-secondary border fs-7' 
                                            data-id='" . intval($pid) . "' 
                                            data-rate='" . floatval($fallback_rate) . "' 
                                            style='cursor:pointer;'>
                                            $display_rate
                                      </span>";
                            }
                        }
                    } else {
                        echo "  <span class='text-muted small'>—</span>";
                    }
                }
            } else {
                echo "      <span class='text-muted small'>—</span>";
            }
            echo "      </div>";
            echo "  </div>";
            
            // Row 3: Action Controls Container (Spaced input field + Split Action Buttons)
            echo "  <div class='row g-2 align-items-center bg-light p-2 rounded'>";
            echo "      <div class='col-4'>";
            echo "          <div class='input-group'>";
            echo "              <span class='input-group-text py-2 px-2 bg-white border-secondary-subtle small text-muted fw-bold' style='font-size: 11px;'>Qty</span>";
            echo "              <input type='number' id='qty_$pid' value='1' 
                                       class='form-control text-center fw-bold border-secondary-subtle' 
                                       style='font-size: 16px; height: 42px; padding: 6px; letter-spacing: 1px;'>";
            echo "          </div>";
            echo "      </div>";
            echo "      <div class='col-8'>";
            echo "          <div class='d-flex gap-2'>";
            echo "              <button type='button' class='btn btn-outline-info add-to-cart fw-bold w-50 py-2' style='height: 42px;' data-id='$pid' data-type='retail'>Retail</button>";
            echo "              <button type='button' class='btn btn-dark add-to-cart fw-bold w-50 py-2' style='height: 42px;' data-id='$pid' data-type='wholesale'>Whsl</button>";
            echo "          </div>";
            echo "      </div>";
            echo "  </div>";
            
            echo "</div>"; // End product card block
        }

        echo "  </div>";
        echo "</div>";
    } else {
        echo "<div class='alert bg-info-subtle text-info border-0 p-3 shadow-sm d-flex align-items-center' role='alert'>
                <i class='bi bi-info-circle-fill me-2 fs-5'></i> No products matched your query.
              </div>";
    }
}
?>
                     <script>
                        document.addEventListener('DOMContentLoaded', function(){
                          document.body.addEventListener('click', function(e){
                            const btn = e.target.closest('.add-to-cart');
                            if(!btn) return;
                        
                            const pid = btn.dataset.id;
                            const type = btn.dataset.type;
                            const qtyEl = document.getElementById('qty_'+pid);
                            let qty = parseInt(qtyEl?.value || 1, 10);
                            if(isNaN(qty) || qty < 1) qty = 1;
                        
                            // Build and submit a form dynamically
                            const form = document.createElement('form');
                            form.method = 'POST';
                            form.action = 'index.php';
                            [['action','add_to_cart'],['product_id',pid],['type',type],['qty',qty]].forEach(([n,v])=>{
                              const input=document.createElement('input');
                              input.type='hidden'; input.name=n; input.value=v;
                              form.appendChild(input);
                            });
                            document.body.appendChild(form);
                            form.submit();
                          });
                        });
                     </script>
                  </div>
               </div>
            </div>
            <div class="col-md-6">
               <div class="card">
                  <div class="card-header">
                     <h4>Current Sale</h4>
                  </div>
                  <div class="card-body">
                     <?php
                        $subtotal = 0;
                        if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
                            echo "<table class='table table-bordered h-table'>";
                            echo "<thead><tr><th>Item</th><th>Price</th><th>Qty</th><th>Total</th><th>Action</th></tr></thead>";
                            echo "<tbody id='cart-table-body' class='cart-table-body'>";
                            foreach ($_SESSION['cart'] as $key => $item) {
                                $item_total = $item['price'] * $item['quantity'];
                                $subtotal += $item_total;
                                echo "<tr>";
                                // Check if item is a discounted item for display
                                $item_name_display = htmlspecialchars($item['name']);
                                $item_type_label = $item['type'] == 'discount' ? '<span class="badge bg-warning text-dark ms-2">Discounted</span>' : '';
                                echo "<td>" . $item_name_display . $item_type_label . "</td>";
                                
                                echo "<form action='index.php' method='POST' style='display:contents;'>";
                                echo "<input type='hidden' name='action' value='update_cart'>";
                                echo "<input type='hidden' name='product_id' value='" . htmlspecialchars($item['product_id']) . "'>";
                                echo "<td>";
                                
                                // Lock price and type fields for discounted items to prevent accidental change
                                $disabled_attribute = $item['type'] == 'discount' ? 'disabled' : '';
                                $hidden_price = $item['type'] == 'discount' ? "<input type='hidden' name='price' value='" . htmlspecialchars($item['price']) . "'>" : "";
                                $hidden_type = $item['type'] == 'discount' ? "<input type='hidden' name='type' value='" . htmlspecialchars($item['type']) . "'>" : "";
                                
                                echo "<input type='number' step='0.01' name='price' onchange='this.form.submit()' class='form-control form-control-sm price-input' value='" . htmlspecialchars($item['price']) . "' $disabled_attribute>";
                                echo $hidden_price;
                                // echo "<select name='type' onchange='this.form.submit()' class='form-select form-select-sm mt-1 type-select' $disabled_attribute>";
                                // echo "<option value='retail' " . ($item['type'] == 'retail' ? 'selected' : '') . ">Retail</option>";
                                // echo "<option value='wholesale' " . ($item['type'] == 'wholesale' ? 'selected' : '') . ">Wholesale</option>";
                                // echo "<option value='discount' " . ($item['type'] == 'discount' ? 'selected' : '') . " disabled>Discount</option>"; // Disable manual selection
                                // echo "</select>";
                                echo $hidden_type;
                                
                                echo "</td>";
                                echo "<td>";
                                echo "<input type='number' name='quantity' onchange='this.form.submit()' class='form-control form-control-sm qty-input' value='" . htmlspecialchars($item['quantity']) . "'>";
                                echo "</td>";
                                echo "<td class='item-total-display'>" . number_format($item_total, 2) . "</td>";
                                echo "</form>";
                                echo "<td>";
                                echo "<form action='index.php' method='POST' style='display:inline;'>";
                                echo "<input type='hidden' name='action' value='remove_item'>";
                                echo "<input type='hidden' name='product_id' value='" . htmlspecialchars($item['product_id']) . "'>";
                                echo "<button type='submit' class='btn btn-danger btn-sm mt-1'>X</button>";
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
                        } else {
                            echo "<div class='alert alert-info'>Your cart is empty. Please add some products.</div>";
                        }
                        ?>
                     <?php if ($customer_found && !empty($_SESSION['cart'])): ?>
                     <form action="process_sale.php" method="POST">
                        <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($customer_id); ?>">
                        <div class="mb-3">
                           <label for="paid_amount" class="form-label d-none">Amount Paid</label>
                           <input type="number" step="0.01" name="paid_amount" id="paid_amount" class="form-control" placeholder="Amount paid" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Process Sale</button>
                     </form>
                     <?php else: ?>
                     <div class="alert alert-warning">Please select a customer and add at least one item to the cart to process a sale.</div>
                     <?php endif; ?>
                  </div>
               </div>
            </div>
         </div>
      </div>
      <div class="modal fade" id="addItemModal" tabindex="-1" aria-labelledby="addItemModalLabel" aria-hidden="true">
         <div class="modal-dialog">
            <div class="modal-content">
               <div class="modal-header">
                  <h5 class="modal-title" id="addItemModalLabel">Add New Product Instantly</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
               </div>
               <form action="index.php" method="POST">
                  <input type='hidden' name='action' value='add_product_instant'>
                  <div class="modal-body">
                     <div class="mb-3">
                        <label for="modal_product_name" class="form-label">Product Name</label>
                        <input type="text" class="form-control" id="modal_product_name" name="new_product_name" required>
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_name_urdu" class="form-label">Product Name (Urdu)</label>
                        <input type="text" class="form-control urdu-text" id="modal_product_name_urdu" name="new_product_name_urdu">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_sku" class="form-label">SKU</label>
                        <input type="text" class="form-control" id="modal_product_sku" name="new_product_sku">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_category" class="form-label">Category</label>
                        <input type="text" class="form-control" id="modal_product_category" name="new_product_category">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_supplier" class="form-label">Supplier</label>
                        <input type="text" class="form-control" id="modal_product_supplier" name="new_product_supplier">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_price" class="form-label">Price (Retail)</label>
                        <input type="number" step="0.01" class="form-control" id="modal_product_price" name="new_product_price">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_wholesale_price" class="form-label">Price (Wholesale)</label>
                        <input type="number" step="0.01" class="form-control" id="modal_product_wholesale_price" name="new_product_wholesale_price">
                     </div>
                     <div class="mb-3">
                        <label for="modal_product_stock" class="form-label">Stock</label>
                        <input type="number" class="form-control" id="modal_product_stock" name="new_product_stock" >
                     </div>
                  </div>
                  <div class="modal-footer">
                     <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                     <button type="submit" class="btn btn-primary">Add Product</button>
                  </div>
               </form>
            </div>
         </div>
      </div>
      <div class="modal fade" id="discountSearchModal" tabindex="-1" aria-labelledby="discountSearchModalLabel" aria-hidden="true">
         <div class="modal-dialog modal-lg">
            <div class="modal-content">
               <div class="modal-header">
                  <h5 class="modal-title" id="discountSearchModalLabel"><i class="fas fa-tags me-2"></i>Apply Flat Discount</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
               </div>
               <div class="modal-body">
                  <div class="search-container mb-3">
                     <input type="text" id="discount-product-search-input" class="form-control" placeholder="Search product for discount by name or SKU">
                     <div id="discount-product-results" class="list-group search-results"></div>
                  </div>
                  <div class="mb-3">
                     <label for="flat_discount_percent" class="form-label">Flat Discount Percentage (%)</label>
                     <input type="number" step="0.01" id="flat_discount_percent" class="form-control" value="10" min="0" max="100">
                  </div>
                  <h6 class="mt-4">Items to Discount:</h6>
                  <div class="table-responsive">
                     <table class="table table-bordered table-striped" id="discount-table">
                        <thead>
                           <tr>
                              <th>Item</th>
                              <!-- <th>Retail Price</th>
                                 <th>Wholesale Price</th> -->
                              <th>Price Used</th>
                              <th>Qty</th>
                              <th>Discounted Price</th>
                              <th>Action</th>
                           </tr>
                        </thead>
                        <tbody id="discount-table-body">
                        </tbody>
                     </table>
                  </div>
               </div>
               <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                  <button type="button" class="btn btn-success" id="add-discounted-items-btn" disabled>Add Selected Items to Cart</button>
               </div>
            </div>
         </div>
      </div>
      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
      <script>
         document.addEventListener("DOMContentLoaded", function () {
             const customerSearchInput = document.getElementById("customer-search-input");
             const customerResultsDiv = document.getElementById("customer-results");
             const productSearchInput = document.getElementById("product-search-input");
             const productResultsDiv = document.getElementById("product-results");
             
             // NEW: Discount Modal elements
             const discountSearchInput = document.getElementById(
                 "discount-product-search-input"
             );
             const discountResultsDiv = document.getElementById(
                 "discount-product-results"
             );
             const discountTableBody = document.getElementById("discount-table-body");
             const discountPercentInput = document.getElementById("flat_discount_percent");
             const addDiscountedItemsBtn = document.getElementById(
                 "add-discounted-items-btn"
             );
             
             // This is the new customer search function
             function performCustomerSearch() {
                 const query = customerSearchInput.value.trim();
                 if (query.length < 2) {
                     customerResultsDiv.innerHTML = "";
                     return;
                 }
                 
                 fetch(`search_customers.php?query=${encodeURIComponent(query)}`)
                 .then((response) => response.json())
                 .then((customers) => {
                     customerResultsDiv.innerHTML = "";
                     if (customers.length > 0) {
                         customers.forEach((customer) => {
                             const customerItem = document.createElement("a");
                             customerItem.href = `index.php?customer_id=${customer.data}`; // Correctly uses 'data' for the ID
                             customerItem.classList.add(
                                 "list-group-item",
                                 "list-group-item-action"
                             );
                             customerItem.innerHTML = `<strong>${customer.value}</strong>`; // Correctly uses 'value' for the name
                             customerResultsDiv.appendChild(customerItem);
                         });
                     } else {
                         customerResultsDiv.innerHTML =
                         '<div class="alert alert-info">No customers found. Click search to add.</div>';
                     }
                 })
                 .catch((error) => {
                     customerResultsDiv.innerHTML =
                     '<div class="alert alert-danger">Error searching for customers.</div>';
                     console.error("Error:", error);
                 });
             }
             
             // This is the product search function, updated to display all new info
             function performProductSearch() {
                 const query = productSearchInput.value.trim();
                 if (query.length < 2) {
                     productResultsDiv.innerHTML = "";
                     return;
                 }
                 
                 fetch(`search_products.php?q=${encodeURIComponent(query)}`)
                 .then((response) => response.json())
                 .then((products) => {
                     productResultsDiv.innerHTML = "";
                     if (products.length > 0) {
                         products.forEach((product) => {
                             const customerId = "<?php echo $customer_id; ?>";
                             // Redirect to itself with product_query to trigger the PHP table rendering
                             const productItem = document.createElement("a");
                             productItem.href = `index.php?${
                                 customerId ? "customer_id=" + customerId + "&" : ""
                             }product_query=${encodeURIComponent(product.name)}`;
                             
                             productItem.classList.add(
                                 "list-group-item",
                                 "list-group-item-action"
                             );
                             
                             // Build the display string with all the new data
                             let displayContent = `<strong>${product.name}</strong>`;
                             displayContent += `<br><small>Retail: ${product.retail_price} | Wholesale: ${product.wholesale_price}`;
                             
                             if (product.category_name) {
                                 displayContent += ` | Category: ${product.category_name}`;
                             }
                             displayContent += `</small>`;
                             
                             productItem.innerHTML = displayContent;
                             productResultsDiv.appendChild(productItem);
                         });
                     } else {
                         productResultsDiv.innerHTML =
                         '<div class="alert alert-info">No products found. Click search to add.</div>';
                     }
                 })
                 .catch((error) => {
                     productResultsDiv.innerHTML =
                     '<div class="alert alert-danger">Error searching for products.</div>';
                     console.error("Error:", error);
                 });
             }
             
             customerSearchInput.addEventListener("keyup", performCustomerSearch);
             productSearchInput.addEventListener("keyup", performProductSearch);
             
             // --- JavaScript for SKU, Category, and Supplier generation ---
             
             // For the "No products found" form
             const productNameInputNoResults = document.getElementById(
                 "new_product_name_no_results"
             );
             const productSkuInputNoResults = document.getElementById(
                 "new_product_sku_no_results"
             );
             
             // For the modal
             const productNameInputModal = document.getElementById("modal_product_name");
             const productSkuInputModal = document.getElementById("modal_product_sku");
             
             function generateSku(event) {
                 const name = event.target.value;
                 const sku = name
                 .toLowerCase()
                 .replace(/\s+/g, "-")
                 .replace(/[^a-z0-9-]/g, "");
                 
                 // This will work for both the modal and the "no results" form
                 if (
                     event.target === productNameInputNoResults &&
                     productSkuInputNoResults
                     ) {
                         productSkuInputNoResults.value = sku;
                     } else if (event.target === productNameInputModal && productSkuInputModal) {
                         productSkuInputModal.value = sku;
                     }
                 }
                 
                 if (productNameInputNoResults) {
                     productNameInputNoResults.addEventListener("input", generateSku);
                 }
                 
                 if (productNameInputModal) {
                     productNameInputModal.addEventListener("input", generateSku);
                 }
                 
                 // ==========================================================
                 // === DISCOUNT MODAL (LIST PRICE ONLY + AJAX UPDATE) ========
                 // ==========================================================
                 
                 // Array to hold products selected in the discount modal
                 let discountedProducts = [];
                 
                 function updateDiscountTable() {
                     const discount = parseFloat(discountPercentInput.value) / 100 || 0;
                     discountTableBody.innerHTML = "";
                     let hasItems = false;
                     
                     discountedProducts.forEach((product, index) => {
                         hasItems = true;
                         const priceUsed = parseFloat(product.list_price) || 0;
                         const quantity = parseInt(product.quantity) || 1;
                         const finalPrice = priceUsed * (1 - discount);
                         
                         const row = `
                         <tr data-product-id="${product.product_id}" data-index="${index}">
                         <td>${product.name}</td>
                         <td>
                         <input type="number" step="0.01" value="${priceUsed.toFixed(2)}"
                         class="form-control form-control-sm list-price-input"
                         data-product-id="${product.product_id}"
                         data-index="${index}" style="width:90px;">
                         </td>
                         <td>
                         <input type="number" value="${quantity}" min="1"
                         class="form-control form-control-sm qty-input-discount"
                         data-index="${index}" style="width:70px;">
                         </td>
                         <td class="fw-bold text-success"
                         data-final-price="${finalPrice.toFixed(2)}">
                         ${finalPrice.toFixed(2)}
                         </td>
                         <td>
                         <button type="button" class="btn btn-danger btn-sm remove-discount-item"
                         data-index="${index}"><i class="fas fa-trash"></i></button>
                         </td>
                         </tr>
                         `;
                         discountTableBody.innerHTML += row;
                     });
                     
                     addDiscountedItemsBtn.disabled = !hasItems;
                 }
                 
                 function performDiscountProductSearch() {
                     const query = discountSearchInput.value.trim();
                     if (query.length < 2) {
                         discountResultsDiv.innerHTML = "";
                         return;
                     }
                     
                     fetch(`search_products.php?q=${encodeURIComponent(query)}`)
                     .then((response) => response.json())
                     .then((products) => {
                         discountResultsDiv.innerHTML = "";
                         const resultGroup = document.createElement("div");
                         resultGroup.classList.add("list-group");
                         
                         if (products.length > 0) {
                             products.forEach((product) => {
                                 // Fallback if list_price is not returned
                                 const listPrice = parseFloat(product.list_price) || 0;
                                 const stock = product.stock ?? "N/A";
                                 
                                 const productItem = document.createElement("a");
                                 productItem.href = "#";
                                 productItem.classList.add(
                                     "list-group-item",
                                     "list-group-item-action",
                                     "add-to-discount-list"
                                 );
                                 productItem.setAttribute(
                                     "data-product",
                                     JSON.stringify({
                                         product_id: product.product_id,
                                         name: product.name,
                                         list_price: listPrice,
                                         stock: stock,
                                     })
                                 );
                                 
                                 productItem.innerHTML = `
                                 <strong>${product.name}</strong>
                                 <span class="badge bg-secondary ms-2">Stock: ${stock}</span><br>
                                 <small>List Price: $${listPrice.toFixed(2)}</small>
                                 `;
                                 resultGroup.appendChild(productItem);
                             });
                         } else {
                             resultGroup.innerHTML =
                             '<div class="alert alert-info m-0">No products found.</div>';
                         }
                         discountResultsDiv.appendChild(resultGroup);
                     })
                     .catch((err) => {
                         console.error("Search error:", err);
                         discountResultsDiv.innerHTML =
                         '<div class="alert alert-danger m-0">Error loading products.</div>';
                     });
                 }
                 
                 // Add product to discount list
                 discountResultsDiv.addEventListener("click", function (event) {
                     const item = event.target.closest(".add-to-discount-list");
                     if (!item) return;
                     
                     event.preventDefault();
                     const productData = JSON.parse(item.getAttribute("data-product"));
                     const existingIndex = discountedProducts.findIndex(
                         (p) => p.product_id === productData.product_id
                     );
                     
                     if (existingIndex > -1) {
                         discountedProducts[existingIndex].quantity += 1;
                     } else {
                         discountedProducts.push({
                             product_id: productData.product_id,
                             name: productData.name,
                             list_price: parseFloat(productData.list_price) || 0,
                             quantity: 1,
                         });
                     }
                     
                     updateDiscountTable();
                     discountSearchInput.value = "";
                     discountResultsDiv.innerHTML = "";
                 });
                 
                 // Update discount table on discount % change
                 discountPercentInput.addEventListener("input", updateDiscountTable);
                 
                 // Listen for qty or price change
                 discountTableBody.addEventListener("change", function (event) {
                     const target = event.target;
                     const index = target.getAttribute("data-index");
                     
                     if (target.classList.contains("qty-input-discount")) {
                         discountedProducts[index].quantity = parseInt(target.value) || 1;
                         updateDiscountTable();
                     }
                     
                     if (target.classList.contains("list-price-input")) {
                         const newPrice = parseFloat(target.value) || 0;
                         const productId = target.getAttribute("data-product-id");
                         
                         discountedProducts[index].list_price = newPrice;
                         updateDiscountTable();
                         
                         // AJAX update to DB
                         fetch("update_list_price.php", {
                             method: "POST",
                             headers: { "Content-Type": "application/x-www-form-urlencoded" },
                             body: `product_id=${productId}&list_price=${newPrice}`,
                         })
                         .then((res) => res.text())
                         .then((msg) => console.log("List price updated:", msg))
                         .catch((err) => console.error("Update error:", err));
                     }
                 });
                 
                 // Remove product from discount list
                 discountTableBody.addEventListener("click", function (event) {
                     const removeBtn = event.target.closest(".remove-discount-item");
                     if (!removeBtn) return;
                     
                     const index = removeBtn.getAttribute("data-index");
                     discountedProducts.splice(index, 1);
                     updateDiscountTable();
                 });
                 
                 // Submit discounted items to main cart
                 addDiscountedItemsBtn.addEventListener("click", function () {
                     if (discountedProducts.length === 0) return;
                     
                     const form = document.createElement("form");
                     form.method = "POST";
                     form.action = "index.php";
                     
                     const actionInput = document.createElement("input");
                     actionInput.type = "hidden";
                     actionInput.name = "action";
                     actionInput.value = "add_items_with_discount";
                     form.appendChild(actionInput);
                     
                     const discount = parseFloat(discountPercentInput.value) / 100 || 0;
                     
                     discountedProducts.forEach((product) => {
                         const finalPrice = (product.list_price || 0) * (1 - discount);
                         const discountPercent = (discount * 100).toFixed(0);
                         
                         [
                             ["product_id[]", product.product_id],
                             ["name[]", `${product.name} (${discountPercent}% Off)`],
                             ["calculated_price[]", finalPrice.toFixed(2)],
                             ["quantity[]", product.quantity],
                             ].forEach(([name, value]) => {
                                 const input = document.createElement("input");
                                 input.type = "hidden";
                                 input.name = name;
                                 input.value = value;
                                 form.appendChild(input);
                             });
                         });
                         
                         document.body.appendChild(form);
                         form.submit();
                     });
                     
                     // Bind search input
                     discountSearchInput.addEventListener("keyup", performDiscountProductSearch);
                     
                     // ==========================================================
                     // === END DISCOUNT MODAL ==================================
                     // ==========================================================
                     
                     // --- Real-time total calculation function and form submission ---
                     document
                     .querySelectorAll(".price-input, .qty-input, .type-select")
                     .forEach((input) => {
                         input.addEventListener("input", function () {
                             const row = this.closest("tr");
                             const priceInput = row.querySelector(".price-input");
                             const qtyInput = row.querySelector(".qty-input");
                             const totalDisplay = row.querySelector(".item-total-display");
                             
                             const price = parseFloat(priceInput.value);
                             const quantity = parseInt(qtyInput.value);
                             
                             if (!isNaN(price) && !isNaN(quantity)) {
                                 const total = price * quantity;
                                 totalDisplay.textContent = `$${total.toFixed(2)}`;
                             }
                             
                             updateGrandSubtotal();
                         });
                     });
                     
                     function updateGrandSubtotal() {
                         let grandTotal = 0;
                         document
                         .querySelectorAll("#cart-table-body .item-total-display")
                         .forEach((totalElement) => {
                             const totalString = totalElement.textContent
                             .replace("$", "")
                             .replace(/,/g, "");
                             const parsedTotal = parseFloat(totalString);
                             if (!isNaN(parsedTotal)) {
                                 grandTotal += parsedTotal;
                             }
                         });
                         document.getElementById(
                             "grand-subtotal"
                             ).textContent = `${grandTotal.toFixed(2)}`;
                         }
                         
                         // Initial grand total calculation on page load
                         updateGrandSubtotal();
                     });
                     // ===== Enter-key "instant add" handler (paste inside your DOMContentLoaded callback) =====
                     (function () {
                         const customerInput = document.getElementById("customer-search-input");
                         const productInput = document.getElementById("product-search-input");
                         const noResultsProductInput = document.getElementById(
                             "new_product_name_no_results"
                         );
                         const modalProductInput = document.getElementById("modal_product_name");
                         
                         // Helper: find a form that contains input[name="action"] with a specific value
                         function findFormByActionValue(actionValue) {
                             return (
                                 Array.from(document.forms).find((frm) => {
                                     const a = frm.querySelector("input[name='action']");
                                     return a && a.value === actionValue;
                                 }) || null
                             );
                         }
                         
                         // Submit a small POST form (used when add form isn't present on page)
                         function postToIndex(dataObj) {
                             const f = document.createElement("form");
                             f.method = "POST";
                             f.action = "index.php";
                             for (const key in dataObj) {
                                 const inp = document.createElement("input");
                                 inp.type = "hidden";
                                 inp.name = key;
                                 inp.value = dataObj[key];
                                 f.appendChild(inp);
                             }
                             document.body.appendChild(f);
                             f.submit();
                         }
                         
                         if (customerInput) {
                             customerInput.addEventListener("keydown", function (e) {
                                 if (e.key === "Enter") {
                                     e.preventDefault();
                                     const q = this.value.trim();
                                     if (!q) return;
                                     
                                     // If server-rendered "add customer" form exists, submit that
                                     const addCustForm = findFormByActionValue("add_customer_instant");
                                     if (addCustForm) {
                                         // If it has a new_customer_name input, update it then submit
                                         const nameInp = addCustForm.querySelector(
                                             "input[name='new_customer_name']"
                                         );
                                         if (nameInp) nameInp.value = q;
                                         addCustForm.submit();
                                         return;
                                     }
                                     
                                     // Otherwise create a minimal POST to add customer instantly
                                     postToIndex({ action: "add_customer_instant", new_customer_name: q });
                                 }
                             });
                         }
                         
                         if (productInput) {
                             productInput.addEventListener("keydown", function (e) {
                                 if (e.key === "Enter") {
                                     e.preventDefault();
                                     const q = this.value.trim();
                                     if (!q) return;
                                     
                                     // If a visible "add product" form exists, fill its new_product_name (if present) and submit
                                     const addProdForm = findFormByActionValue("add_product_instant");
                                     if (addProdForm) {
                                         const nameInp = addProdForm.querySelector(
                                             "input[name='new_product_name']"
                                         );
                                         if (nameInp) nameInp.value = q;
                                         addProdForm.submit();
                                         return;
                                     }
                                     
                                     // Otherwise create a minimal POST to add product instantly (server will generate SKU if empty)
                                     postToIndex({ action: "add_product_instant", new_product_name: q });
                                 }
                             });
                         }
                         
                         // If user presses Enter inside the "no results" product name input (the form is present), submit the form
                         if (noResultsProductInput) {
                             noResultsProductInput.addEventListener("keydown", function (e) {
                                 if (e.key === "Enter") {
                                     e.preventDefault();
                                     const frm = this.closest("form");
                                     if (frm) frm.submit();
                                 }
                             });
                         }
                         
                         // Modal product name: pressing Enter should submit the modal form
                         if (modalProductInput) {
                             modalProductInput.addEventListener("keydown", function (e) {
                                 if (e.key === "Enter") {
                                     e.preventDefault();
                                     const frm = this.closest("form");
                                     if (frm) frm.submit();
                                 }
                             });
                         }
                     })();
          document.body.addEventListener('click', function(e){
    const el = e.target.closest('.last-rate-click');
    if(!el) return;

    const pid = el.dataset.id;
    const rate = parseFloat(el.dataset.rate);

    if(!rate || rate <= 0){
        alert('No last rate available');
        return;
    }

    const qtyEl = document.getElementById('qty_'+pid);
    let qty = parseInt(qtyEl?.value || 1, 10);
    if(isNaN(qty) || qty < 1) qty = 1;

    // Create form
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'index.php';

    [
        ['action','add_to_cart_last_rate'],
        ['product_id',pid],
        ['price',rate],
        ['qty',qty]
    ].forEach(([n,v])=>{
        const input=document.createElement('input');
        input.type='hidden';
        input.name=n;
        input.value=v;
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
});
                     
                     const tbody = document.getElementById('cart-table-body');
                     tbody.scrollTop = tbody.scrollHeight;  // scroll to bottom
         
      </script>
   </body>
</html>
<?php
// Remove session_start() or include 'db_connect.php' if they are already declared at the top of your index page!
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include_once 'db_connect.php';

// Hardcoded view configuration tailored specifically for dashboard quick access
$sql_recent = "SELECT s.sale_id, c.name AS customer_name, c.account_balance, s.sale_date, s.total_amount, s.paid_amount, s.balance 
               FROM sales s 
               JOIN customers c ON s.customer_id = c.customer_id 
               ORDER BY s.sale_date DESC, s.sale_id DESC 
               LIMIT 5";

$result_recent = $conn->query($sql_recent);
?>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
        <h6 class="card-title mb-0 text-secondary fw-bold">
            <i class="fas fa-history me-2"></i>Recent 5 Invoices
        </h6>
        <a href="invoices.php" class="btn btn-xs btn-outline-secondary btn-sm fw-semibold">View All</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-center" style="font-size: 14px;">
            <thead class="table-light text-muted small text-uppercase">
                <tr>
                    <th>#</th>
                    <th class="text-start">Customer</th>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Paid</th>
                    <th>Inv. Bal</th>
                    <th>Cust. Bal</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_recent && $result_recent->num_rows > 0): ?>
                    <?php while($row = $result_recent->fetch_assoc()): ?>
                        <tr>
                            <td class="fw-bold text-secondary"><?php echo $row['sale_id']; ?></td>
                            <td class="text-start fw-semibold text-dark"><?php echo htmlspecialchars($row['customer_name']); ?></td>
                            <td class="text-muted" style="font-size: 13px;"><?php echo date('Y-m-d', strtotime($row['sale_date'])); ?></td>
                            <td class="fw-semibold">PKR <?php echo number_format($row['total_amount'], 0); ?></td>
                            <td class="text-success">PKR <?php echo number_format($row['paid_amount'], 0); ?></td>
                            <td class="fw-bold <?php echo ($row['balance'] > 0) ? 'text-danger' : 'text-muted'; ?>">
                                <?php echo number_format($row['balance'], 0); ?>
                            </td>
                            <td class="fw-bold <?php echo ($row['account_balance'] >= 0) ? 'text-success' : 'text-danger'; ?>">
                                <?php echo number_format($row['account_balance'], 0); ?>
                            </td>
                            <td>
                                <div class="btn-group" role="group">
                                    <a href="invoices.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-info btn-sm text-white" title="View"><i class="fas fa-eye"></i></a>
                                   . <a href="edit_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-warning btn-sm text-dark" title="Edit Standard"><i class="fas fa-edit"></i></a>
                                   .  <a href="send_whatsapp_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-success btn-sm text-white" title="Edit Standard"><i class="fas fa-camera"></i></a>
                                   . <a href="edit_invoice_sort.php?sale_id=<?php echo $row['sale_id']; ?>" class="btn btn-secondary btn-sm" title="Edit Sorted"><i class="fas fa-sort-amount-down"></i></a>
                                   . <a href="print_invoice.php?sale_id=<?php echo $row['sale_id']; ?>" target="_blank" class="btn btn-primary btn-sm" title="Standard Print"><i class="fas fa-print"></i></a>
                                  .  <a href="print_invoice_retail.php?sale_id=<?php echo $row['sale_id']; ?>" target="_blank" class="btn btn-outline-primary btn-sm" title="Retail Receipt"><i class="fas fa-receipt"></i></a>
                                    <button class="btn btn-success btn-sm" onclick="sendWhatsAppBillFromIndex(<?php echo $row['sale_id']; ?>)" title="WhatsApp Bill"><i class="fab fa-whatsapp"></i></button>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="text-muted py-4">No recent invoices discovered.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Append script safely to keep index operational context scope separate -->
<script>
function sendWhatsAppBillFromIndex(saleId) {
    if (!saleId) return;
    fetch(`whatsapp_bill.php?sale_id=${saleId}`)
        .then(res => {
            if(!res.ok) throw new Error();
            return res.text();
        })
        .then(msg => {
            window.open(`https://wa.me/?text=${encodeURIComponent(msg)}`, '_blank');
        })
        .catch(() => alert('Failed to prepare WhatsApp message payload.'));
}
</script>