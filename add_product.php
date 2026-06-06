<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Product</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>
<body>
    <div class="container mt-5">
        <div class="card p-4">
            <h1 class="mb-4">Add New Product</h1>
            
            <?php
            include 'db_connect.php';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $name = $conn->real_escape_string($_POST['name']);
                $sku = $conn->real_escape_string($_POST['sku']);
                $retail_price = $conn->real_escape_string($_POST['retail_price']);
                $wholesale_price = $conn->real_escape_string($_POST['wholesale_price']);
                $stock = $conn->real_escape_string($_POST['stock']);

                // Check if SKU already exists
                $check_sku = $conn->query("SELECT sku FROM products WHERE sku = '$sku'");
                if ($check_sku->num_rows > 0) {
                    echo "<div class='alert alert-danger'>Error: SKU already exists.</div>";
                } else {
                    $sql = "INSERT INTO products (name, sku, retail_price, wholesale_price, stock) VALUES ('$name', '$sku', '$retail_price', '$wholesale_price', '$stock')";

                    if ($conn->query($sql) === TRUE) {
                        echo "<div class='alert alert-success'>Product added successfully!</div>";
                    } else {
                        echo "<div class='alert alert-danger'>Error: " . $sql . "<br>" . $conn->error . "</div>";
                    }
                }
            }
            ?>

            <form action="add_product.php" method="POST">
                <div class="mb-3">
                    <label for="name" class="form-label">Product Name</label>
                    <input type="text" class="form-control" id="name" name="name" required>
                </div>
                <div class="mb-3">
                    <label for="sku" class="form-label">SKU</label>
                    <input type="text" class="form-control" id="sku" name="sku" required>
                </div>
                <div class="mb-3">
                    <label for="retail_price" class="form-label">Retail Price</label>
                    <input type="number" step="0.01" class="form-control" id="retail_price" name="retail_price" required>
                </div>
                <div class="mb-3">
                    <label for="wholesale_price" class="form-label">Wholesale Price</label>
                    <input type="number" step="0.01" class="form-control" id="wholesale_price" name="wholesale_price" required>
                </div>
                <div class="mb-3">
                    <label for="stock" class="form-label">Initial Stock</label>
                    <input type="number" class="form-control" id="stock" name="stock" required>
                </div>
                <button type="submit" class="btn btn-primary">Add Product</button>
                <a href="index.php" class="btn btn-secondary">Go Back to POS</a>
            </form>
        </div>
    </div>
</body>
</html>