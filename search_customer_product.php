<?php
include 'db_connect.php';

// Variables to hold search results
$search_results = null;
$customer_name = null;
$customer_id = isset($_GET['customer_id']) ? $_GET['customer_id'] : null;
$product_query = isset($_GET['product_query']) ? $_GET['product_query'] : null;

// Handle form submission
if ($customer_id && $product_query) {
    $customer_id = $conn->real_escape_string($customer_id);
    $product_query = $conn->real_escape_string($product_query);
    
    // Fetch customer name for display
    $sql_customer = "SELECT name FROM customers WHERE customer_id = ?";
    $stmt_customer = $conn->prepare($sql_customer);
    $stmt_customer->bind_param("i", $customer_id);
    $stmt_customer->execute();
    $result_customer = $stmt_customer->get_result();
    if ($result_customer->num_rows > 0) {
        $customer_name = $result_customer->fetch_assoc()['name'];
    }

    // SQL query to find if a product was sold to a customer
    $sql_search = "
        SELECT 
            p.name AS product_name, 
            si.quantity, 
            si.sold_price,
            si.type,
            s.sale_date
        FROM 
            sale_items si
        JOIN 
            sales s ON si.sale_id = s.sale_id
        JOIN 
            products p ON si.product_id = p.product_id
        WHERE 
            s.customer_id = ?
        AND 
            (p.name LIKE ? OR p.sku LIKE ?)
        ORDER BY 
            s.sale_date DESC;
    ";
    
    $stmt_search = $conn->prepare($sql_search);
    $like_query = "%" . $product_query . "%";
    $stmt_search->bind_param("iss", $customer_id, $like_query, $like_query);
    $stmt_search->execute();
    $search_results = $stmt_search->get_result();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Product by Customer</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <style>
        body { padding-top: 20px; }
        .container { max-width: 900px; }
        .search-container { position: relative; }
        .search-results {
            position: absolute;
            width: 100%;
            z-index: 1000;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4 text-center">Search Product Sold to a Customer</h1>
        <a href="index.php" class="btn btn-secondary mb-3">Go to POS</a>
        
        <form action="search_customer_product.php" method="GET" class="mb-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="search-container">
                        <input type="text" id="customer-search-input" class="form-control" placeholder="Search for customer...">
                        <div id="customer-results" class="list-group search-results"></div>
                        <input type="hidden" name="customer_id" id="customer-id-input" required value="<?php echo htmlspecialchars($customer_id); ?>">
                    </div>
                    <small class="text-muted mt-2 d-block" id="selected-customer-display"><?php echo $customer_name ? "Selected: <strong>" . htmlspecialchars($customer_name) . "</strong>" : ''; ?></small>
                </div>
                <div class="col-md-6">
                    <div class="search-container">
                        <input type="text" name="product_query" id="product-search-input" class="form-control" placeholder="Enter Product Name or SKU" required value="<?php echo htmlspecialchars($product_query); ?>">
                        <div id="product-results" class="list-group search-results"></div>
                    </div>
                </div>
            </div>
            <div class="mt-3 text-center">
                <button type="submit" class="btn btn-primary">Search</button>
            </div>
        </form>

        <?php if ($search_results): ?>
            <?php if ($search_results->num_rows > 0): ?>
                <h2 class="mb-3">Results for <?php echo htmlspecialchars($product_query); ?> sold to <?php echo htmlspecialchars($customer_name); ?></h2>
                <table class='table table-bordered table-striped'>
                    <thead>
                        <tr>
                            <th>Sale Date</th>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Price Paid</th>
                            <th>Sale Type</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $search_results->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['sale_date']); ?></td>
                                <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['quantity']); ?></td>
                                <td>$<?php echo number_format($row['sold_price'], 2); ?></td>
                                <td><?php echo ucfirst(htmlspecialchars($row['type'])); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class='alert alert-info'>The specified product has not been sold to this customer.</div>
            <?php endif; ?>
        <?php elseif (isset($_GET['customer_id']) || isset($_GET['product_query'])): ?>
            <div class='alert alert-danger'>Customer or product not found.</div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const customerSearchInput = document.getElementById('customer-search-input');
        const customerResultsDiv = document.getElementById('customer-results');
        const customerIdInput = document.getElementById('customer-id-input');
        const productSearchInput = document.getElementById('product-search-input');
        const productResultsDiv = document.getElementById('product-results');
        const selectedCustomerDisplay = document.getElementById('selected-customer-display');

        function performCustomerSearch() {
            const query = customerSearchInput.value.trim();
            if (query.length < 2) {
                customerResultsDiv.innerHTML = '';
                return;
            }
            
            fetch(`search_customers.php?query=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(customers => {
                    customerResultsDiv.innerHTML = '';
                    if (customers.length > 0) {
                        customers.forEach(customer => {
                            const customerItem = document.createElement('a');
                            customerItem.href = '#';
                            customerItem.classList.add('list-group-item', 'list-group-item-action');
                            // Use customer.value and customer.data to match your search_customers.php file
                            customerItem.innerHTML = `<strong>${customer.value}</strong>`;
                            customerItem.addEventListener('click', (e) => {
                                e.preventDefault();
                                // Use customer.data for the ID and customer.value for the name
                                customerIdInput.value = customer.data;
                                selectedCustomerDisplay.innerHTML = `Selected: <strong>${customer.value}</strong>`;
                                customerResultsDiv.innerHTML = '';
                                customerSearchInput.value = '';
                            });
                            customerResultsDiv.appendChild(customerItem);
                        });
                    } else {
                        customerResultsDiv.innerHTML = '<div class="alert alert-info">No customers found.</div>';
                    }
                })
                .catch(error => {
                    customerResultsDiv.innerHTML = '<div class="alert alert-danger">Error searching for customers.</div>';
                    console.error('Error:', error);
                });
        }
    
        function performProductSearch() {
            const query = productSearchInput.value.trim();
            if (query.length < 2) {
                productResultsDiv.innerHTML = '';
                return;
            }
            
            fetch(`search_products.php?query=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(products => {
                    productResultsDiv.innerHTML = '';
                    if (products.length > 0) {
                        products.forEach(product => {
                            const productItem = document.createElement('a');
                            productItem.href = '#';
                            productItem.classList.add('list-group-item', 'list-group-item-action');
                            productItem.innerHTML = `<strong>${product.name}</strong> (SKU: ${product.sku})`;
                            productItem.addEventListener('click', (e) => {
                                e.preventDefault();
                                productSearchInput.value = product.name;
                                productResultsDiv.innerHTML = '';
                            });
                            productResultsDiv.appendChild(productItem);
                        });
                    } else {
                        productResultsDiv.innerHTML = '<div class="alert alert-info">No products found.</div>';
                    }
                })
                .catch(error => {
                    productResultsDiv.innerHTML = '<div class="alert alert-danger">Error searching for products.</div>';
                    console.error('Error:', error);
                });
        }
        
        customerSearchInput.addEventListener('keyup', performCustomerSearch);
        productSearchInput.addEventListener('keyup', performProductSearch);
    });
    </script>
</body>
</html>