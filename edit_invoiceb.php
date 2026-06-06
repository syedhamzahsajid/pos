<?php
session_start();
include 'db_connect.php';

// Check for valid sale_id
if (!isset($_GET['sale_id']) || !is_numeric($_GET['sale_id'])) {
    header("Location: invoices.php?status=error&message=" . urlencode("Invalid invoice ID."));
    exit();
}
$sale_id = $conn->real_escape_string($_GET['sale_id']);

// Handle form submission for editing the invoice
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_id = $_POST['customer_id'];
    $paid_amount = floatval($_POST['paid_amount']);
    $item_ids = $_POST['item_id'];
    $product_ids = $_POST['product_id'];
    $quantities = $_POST['quantity'];
    $prices = $_POST['price'];

    $subtotal = 0;
    foreach ($prices as $key => $price) {
        $subtotal += floatval($price) * intval($quantities[$key]);
    }
    $balance = $paid_amount - $subtotal;

    // Start transaction to ensure data integrity
    $conn->begin_transaction();
    
    try {
        // Step 1: Get original sale and customer data to revert changes
        $sql_original = "SELECT customer_id, balance, total_amount FROM sales WHERE sale_id = ?";
        $stmt_original = $conn->prepare($sql_original);
        $stmt_original->bind_param("i", $sale_id);
        $stmt_original->execute();
        $original_sale_data = $stmt_original->get_result()->fetch_assoc();
        
        $original_customer_id = $original_sale_data['customer_id'];
        $original_balance = $original_sale_data['balance'];

        // Get original sale items to revert stock changes
        $sql_original_items = "SELECT product_id, quantity FROM sale_items WHERE sale_id = ?";
        $stmt_original_items = $conn->prepare($sql_original_items);
        $stmt_original_items->bind_param("i", $sale_id);
        $stmt_original_items->execute();
        $original_items = $stmt_original_items->get_result();
        
        // Step 2: Revert changes from original sale
        // Revert customer balance
        $sql_revert_balance = "UPDATE customers SET account_balance = account_balance - ? WHERE customer_id = ?";
        $stmt_revert_balance = $conn->prepare($sql_revert_balance);
        $stmt_revert_balance->bind_param("di", $original_balance, $original_customer_id);
        $stmt_revert_balance->execute();
        
        // Revert product stock
        $sql_revert_stock = "UPDATE products SET stock = stock + ? WHERE product_id = ?";
        $stmt_revert_stock = $conn->prepare($sql_revert_stock);
        while ($item = $original_items->fetch_assoc()) {
            $stmt_revert_stock->bind_param("ii", $item['quantity'], $item['product_id']);
            $stmt_revert_stock->execute();
        }
        
        // Step 3: Delete old sale items
        $sql_delete_items = "DELETE FROM sale_items WHERE sale_id = ?";
        $stmt_delete_items = $conn->prepare($sql_delete_items);
        $stmt_delete_items->bind_param("i", $sale_id);
        $stmt_delete_items->execute();

        // Step 4: Update the main sales record with new totals
        $sql_update_sale = "UPDATE sales SET total_amount = ?, paid_amount = ?, balance = ? WHERE sale_id = ?";
        $stmt_update_sale = $conn->prepare($sql_update_sale);
        $stmt_update_sale->bind_param("dddi", $subtotal, $paid_amount, $balance, $sale_id);
        $stmt_update_sale->execute();
        
        // Step 5: Insert new sale items and update stock
        $sql_insert_item = "INSERT INTO sale_items (sale_id, product_id, quantity, sold_price) VALUES (?, ?, ?, ?)";
        $sql_update_stock = "UPDATE products SET stock = stock - ? WHERE product_id = ?";
        $stmt_insert_item = $conn->prepare($sql_insert_item);
        $stmt_update_stock = $conn->prepare($sql_update_stock);
        
        foreach ($product_ids as $key => $product_id) {
            $qty = intval($quantities[$key]);
            $price = floatval($prices[$key]);
            
            $stmt_insert_item->bind_param("iiid", $sale_id, $product_id, $qty, $price);
            $stmt_insert_item->execute();
            
            $stmt_update_stock->bind_param("ii", $qty, $product_id);
            $stmt_update_stock->execute();
        }
        
        // Step 6: Update customer balance with the new sale's balance
        $sql_update_new_balance = "UPDATE customers SET account_balance = account_balance + ? WHERE customer_id = ?";
        $stmt_update_new_balance = $conn->prepare($sql_update_new_balance);
        $stmt_update_new_balance->bind_param("di", $balance, $original_customer_id);
        $stmt_update_new_balance->execute();

        $conn->commit();
        $message = urlencode("Invoice updated successfully!");
        header("Location: invoices.php?sale_id=$sale_id&status=success&message=$message");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        $error_message = urlencode("Error updating invoice: " . $e->getMessage());
        header("Location: invoices.php?sale_id=$sale_id&status=error&message=$error_message");
        exit();
    }
}

// Fetch invoice data for form display
$sql_invoice = "SELECT s.*, c.name AS customer_name FROM sales s JOIN customers c ON s.customer_id = c.customer_id WHERE s.sale_id = ?";
$stmt_invoice = $conn->prepare($sql_invoice);
$stmt_invoice->bind_param("i", $sale_id);
$stmt_invoice->execute();
$invoice_data = $stmt_invoice->get_result()->fetch_assoc();

if (!$invoice_data) {
    header("Location: invoices.php?status=error&message=" . urlencode("Invoice not found."));
    exit();
}

$sql_items = "SELECT si.sale_item_id, si.quantity, si.sold_price, p.product_id, p.name, p.sku FROM sale_items si JOIN products p ON si.product_id = p.product_id WHERE si.sale_id = ?";
$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param("i", $sale_id);
$stmt_items->execute();
$items_result = $stmt_items->get_result();

// Get list of all products for adding new items
$sql_products = "SELECT product_id, name, sku FROM products ORDER BY name";
$products_result = $conn->query($sql_products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Invoice #<?php echo htmlspecialchars($invoice_data['sale_id']); ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
         
        .container { max-width: 900px; }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    <div class="container">
        <h1 class="mb-4 text-center">Edit Invoice #<?php echo htmlspecialchars($invoice_data['sale_id']); ?></h1>
        <div class="card">
            <div class="card-header">
                <h4>Invoice Details</h4>
            </div>
            <div class="card-body">
                <form action="edit_invoice.php?sale_id=<?php echo htmlspecialchars($invoice_data['sale_id']); ?>" method="POST">
                    <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($invoice_data['customer_id']); ?>">
                    <div class="row mb-3">
                        <div class="col-md-6"><strong>Customer:</strong> <?php echo htmlspecialchars($invoice_data['customer_name']); ?></div>
                        <div class="col-md-6"><strong>Date:</strong> <?php echo htmlspecialchars($invoice_data['sale_date']); ?></div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Quantity</th>
                                    <th>Price</th>
                                    <th>Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="invoice-items">
                                <?php $counter = 0; while($item = $items_result->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <input type="hidden" name="item_id[]" value="<?php echo htmlspecialchars($item['sale_item_id']); ?>">
                                        <input type="hidden" name="product_id[]" value="<?php echo htmlspecialchars($item['product_id']); ?>">
                                        <?php echo htmlspecialchars($item['name']); ?>
                                    </td>
                                    <td><input type="number" name="quantity[]" class="form-control quantity-input" value="<?php echo htmlspecialchars($item['quantity']); ?>" required min="1"></td>
                                    <td><input type="number" step="0.01" name="price[]" class="form-control price-input" value="<?php echo htmlspecialchars($item['sold_price']); ?>" required min="0"></td>
                                    <td class="item-total"><?php echo number_format($item['quantity'] * $item['sold_price'], 2); ?></td>
                                    <td><button type="button" class="btn btn-danger btn-sm remove-item">Remove</button></td>
                                </tr>
                                <?php $counter++; endwhile; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                    <td class="fw-bold" id="subtotal-display"><?php echo number_format($invoice_data['total_amount'], 2); ?></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    
                    <div class="input-group mb-3">
    <input type="text" id="product-search" class="form-control" placeholder="Search for products to add...">
    <button class="btn btn-secondary" type="button" id="search-product-btn">Search</button>
</div>

<div id="search-results" class="mb-3 list-group">
    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <label for="paid_amount" class="form-label">Amount Paid</label>
                            <input type="number" step="0.01" name="paid_amount" id="paid_amount" class="form-control" value="<?php echo htmlspecialchars($invoice_data['paid_amount']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center mt-4">
                        <button type="submit" class="btn btn-primary btn-lg">Update Invoice</button>
                        <a href="invoices.php?sale_id=<?php echo htmlspecialchars($invoice_data['sale_id']); ?>" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const itemContainer = document.getElementById('invoice-items');
    const paidAmountInput = document.getElementById('paid_amount');
    const subtotalDisplay = document.getElementById('subtotal-display');
    const productSearchInput = document.getElementById('product-search');
    const searchResultsDiv = document.getElementById('search-results');
    const searchProductBtn = document.getElementById('search-product-btn');

    function updateTotals() {
        let subtotal = 0;
        itemContainer.querySelectorAll('tr').forEach(row => {
            const quantity = parseFloat(row.querySelector('.quantity-input').value);
            const price = parseFloat(row.querySelector('.price-input').value);
            if (!isNaN(quantity) && !isNaN(price)) {
                const itemTotal = quantity * price;
                row.querySelector('.item-total').textContent = `$${itemTotal.toFixed(2)}`;
                subtotal += itemTotal;
            }
        });
        subtotalDisplay.textContent = `$${subtotal.toFixed(2)}`;
    }

    function addEventListenersToRow(row) {
        row.querySelector('.quantity-input').addEventListener('input', updateTotals);
        row.querySelector('.price-input').addEventListener('input', updateTotals);
        row.querySelector('.remove-item').addEventListener('click', () => {
            row.remove();
            updateTotals();
        });
    }

    // Add event listeners to existing rows
    itemContainer.querySelectorAll('tr').forEach(addEventListenersToRow);
    
    // Event listeners for the search functionality
    searchProductBtn.addEventListener('click', performSearch);
    productSearchInput.addEventListener('keyup', (event) => {
        if (event.key === 'Enter') {
            performSearch();
        } else if (event.key.length > 0) { // to prevent clearing results on every keystroke
            if (productSearchInput.value.trim().length > 2) {
                performSearch();
            } else {
                searchResultsDiv.innerHTML = '';
            }
        }
    });

    function performSearch() {
        const query = productSearchInput.value.trim();
        if (query.length < 2) {
            searchResultsDiv.innerHTML = '<div class="alert alert-warning">Please enter at least 2 characters.</div>';
            return;
        }
        
        // Fetch products from the new search API
        fetch(`search_products.php?query=${encodeURIComponent(query)}`)
            .then(response => response.json())
            .then(products => {
                searchResultsDiv.innerHTML = '';
                if (products.length > 0) {
                    products.forEach(product => {
                        const productItem = document.createElement('a');
                        productItem.href = '#';
                        productItem.classList.add('list-group-item', 'list-group-item-action');
                        productItem.innerHTML = `<strong>${product.name}</strong> (SKU: ${product.sku}) - Retail: $${parseFloat(product.retail_price).toFixed(2)} | Wholesale: $${parseFloat(product.wholesale_price).toFixed(2)}`;
                        productItem.addEventListener('click', () => {
                            addNewItem(product);
                            productSearchInput.value = '';
                            searchResultsDiv.innerHTML = '';
                        });
                        searchResultsDiv.appendChild(productItem);
                    });
                } else {
                    searchResultsDiv.innerHTML = '<div class="alert alert-info">No products found.</div>';
                }
            })
            .catch(error => {
                searchResultsDiv.innerHTML = '<div class="alert alert-danger">Error searching for products.</div>';
                console.error('Error:', error);
            });
    }

    function addNewItem(product) {
        const newRow = document.createElement('tr');
        newRow.innerHTML = `
            <td>
                <input type="hidden" name="product_id[]" value="${product.product_id}">
                ${product.name} (${product.sku})
            </td>
            <td><input type="number" name="quantity[]" class="form-control quantity-input" value="1" required min="1"></td>
            <td><input type="number" step="0.01" name="price[]" class="form-control price-input" value="${parseFloat(product.retail_price).toFixed(2)}" required min="0"></td>
            <td class="item-total">$${parseFloat(product.retail_price).toFixed(2)}</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-item">Remove</button></td>
        `;
        itemContainer.appendChild(newRow);
        addEventListenersToRow(newRow);
        updateTotals();
    }
    
    // Initial call to set up totals
    updateTotals();
});
</script>
</body>
</html>