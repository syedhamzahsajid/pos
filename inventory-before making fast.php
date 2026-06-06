<?php
session_start();
include 'db_connect.php'; // must set up $conn as mysqli connection

// --- Helper: redirect to avoid form resubmission ---
function redirect_with($qs = '') {
    $loc = 'inventory.php';
    if ($qs) $loc .= '?' . $qs;
    header("Location: $loc");
    exit();
}

// --- Fetch categories for selects ---
$sql_categories = "SELECT * FROM categories ORDER BY sort_order ASC, category_name ASC";
$result_categories = $conn->query($sql_categories);
$categories = [];
if ($result_categories && $result_categories->num_rows > 0) {
    while ($row = $result_categories->fetch_assoc()) {
        $categories[] = $row;
    }
}

// --- Handle POST requests ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add Product
    if (isset($_POST['action']) && $_POST['action'] === 'add_product') {
        $name = $conn->real_escape_string($_POST['name']);
        $name_urdu = $conn->real_escape_string($_POST['name_urdu']);
        $sku = $conn->real_escape_string($_POST['sku']);
        $retail_price = (float)$_POST['retail_price'];
        $wholesale_price = (float)$_POST['wholesale_price'];
        $list_price = (float)$_POST['list_price'];
        $purchase_price = (float)$_POST['purchase_price'];
        $stock = (int)$_POST['stock'];
        $reorder_level = (int)$_POST['reorder_level'];
        $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;

        $sql = "INSERT INTO products (name, name_urdu, sku, retail_price, wholesale_price, list_price, purchase_price, stock, reorder_level, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssddddiii", $name, $name_urdu, $sku, $retail_price, $wholesale_price, $list_price, $purchase_price, $stock, $reorder_level, $category_id);
        if ($stmt->execute()) {
            $stmt->close();
            redirect_with('success=add');
        } else {
            $add_error = "Error adding product: " . $stmt->error;
            $stmt->close();
        }
    }

    // Add Category
    if (isset($_POST['action']) && $_POST['action'] === 'add_category') {
        $category_name = $conn->real_escape_string($_POST['category_name']);
        $sql = "INSERT INTO categories (category_name) VALUES (?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $category_name);
        if ($stmt->execute()) {
            $stmt->close();
            redirect_with('success=category_added');
        } else {
            $category_error = "Error adding category: " . $stmt->error;
            $stmt->close();
        }
    }

    // Delete product (triggered by action=delete from the same row form)
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $product_id = (int)$_POST['product_id'];
        $sql = "DELETE FROM products WHERE product_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $product_id);
        if ($stmt->execute()) {
            $stmt->close();
            redirect_with('success=delete');
        } else {
            $delete_error = "Error deleting product: " . $stmt->error;
            $stmt->close();
        }
    }

    // Full-row Update (no AJAX) — one row form submits with action = update_product_full
    if (isset($_POST['action']) && $_POST['action'] === 'update_product_full') {
        $product_id = (int)$_POST['product_id'];
        $name = $conn->real_escape_string($_POST['name']);
        $name_urdu = $conn->real_escape_string($_POST['name_urdu']);
        $sku = $conn->real_escape_string($_POST['sku']);
        $retail_price = (float)$_POST['retail_price'];
        $wholesale_price = (float)$_POST['wholesale_price'];
        $list_price = (float)$_POST['list_price'];
        $purchase_price = (float)$_POST['purchase_price'];
        $stock = (int)$_POST['stock'];
        $reorder_level = (int)$_POST['reorder_level'];
        $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;

        $sql = "UPDATE products SET name=?, name_urdu=?, sku=?, retail_price=?, wholesale_price=?, list_price=?, purchase_price=?, stock=?, reorder_level=?, category_id=? WHERE product_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssddddiiii", $name, $name_urdu, $sku, $retail_price, $wholesale_price, $list_price, $purchase_price, $stock, $reorder_level, $category_id, $product_id);
        if ($stmt->execute()) {
            $stmt->close();
            redirect_with('success=updated');
        } else {
            $update_error = "Error updating product: " . $stmt->error;
            $stmt->close();
        }
    }
}

// --- Fetch all products for display ---
$sql_products = "SELECT p.*, c.category_name, c.sort_order 
FROM products p 
LEFT JOIN categories c ON p.category_id = c.category_id 
ORDER BY c.sort_order ASC, c.category_name ASC, p.name ASC";
$result_products = $conn->query($sql_products);

// --- Fetch items below reorder level (used for the list display and PDF) ---
$sql_reorder = "SELECT p.name, p.stock, p.reorder_level, c.category_name, c.sort_order
FROM products p
LEFT JOIN categories c ON p.category_id = c.category_id
WHERE p.stock <= p.reorder_level
ORDER BY c.sort_order ASC, c.category_name ASC, p.name ASC";
$result_reorder = $conn->query($sql_reorder);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Inventory Management</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<style>
.urdu-text { font-family: 'Noto Nastaliq Urdu', sans-serif; }
.cost-col { color: #DC3545; font-weight: bold; }
.list-price-col { color: #6C757D; font-style: italic; }
.table td input, .table td select {
    width: 100%;
    border: none;
    background: transparent;
    padding: 4px 6px;
}
.table td input:focus, .table td select:focus {
    outline: none;
    background: #fff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.12);
}
.small-input {
    padding: 4px 6px;
    height: calc(1.5em + .5rem + 2px);
}

.reorder-category h1 { font-size: 1.25rem; }
.table td[colspan="3"] input[name="name"] {
  min-width: 250px;
  width: 100%;
}

</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-5">
    <h1 class="mb-4">Inventory Management</h1>

    <div class="d-flex justify-content-between mb-4 gap-2 flex-wrap">
        <div class="btn-group">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                <i class="fas fa-plus"></i> Add New Category
            </button>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addProductModal">
                <i class="fas fa-plus"></i> Add New Product
            </button>
            <a class="btn btn-success" href="sort_order.php">Sort order</a>
        </div>

        <div class="d-flex gap-2">
            <button id="downloadPdfButton" class="btn btn-danger">
                <i class="fas fa-file-pdf"></i> Download Order PDF
            </button>
        </div>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
        <?php
            if ($_GET['success'] == 'add') echo "Product added successfully!";
            if ($_GET['success'] == 'delete') echo "Product deleted successfully!";
            if ($_GET['success'] == 'category_added') echo "New category added successfully!";
            if ($_GET['success'] == 'updated') echo "Product updated successfully!";
        ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($add_error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($add_error) ?></div>
    <?php endif; ?>
    <?php if (!empty($category_error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($category_error) ?></div>
    <?php endif; ?>
    <?php if (!empty($delete_error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($delete_error) ?></div>
    <?php endif; ?>
    <?php if (!empty($update_error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($update_error) ?></div>
    <?php endif; ?>

    <div class="mb-3">
      <input type="text" id="searchInput" class="form-control" placeholder="Search by product name...">
    </div>

    <div class="table-responsive mb-5">
        <table class="table table-striped table-bordered align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th colspan=3>Name</th>
                    <th>Urdu Name</th>
                    <th class="d-none">SKU</th>
                    <th>Retail Price</th>
                    <th>Wholesale Price</th>
                    <th class="list-price-col">List Price</th>
                    <th class="cost-col">Purchase Price</th>
                    <th>Stock</th>
                    <th>Reorder Level</th>
                    <th>Category</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="inventory-table-body">
                <?php if ($result_products && $result_products->num_rows > 0): ?>
                    <?php while ($row = $result_products->fetch_assoc()): ?>
                        <?php $pid = (int)$row['product_id']; ?>
                        <tr>
                            <!-- SINGLE form per row. Buttons inside set name="action" -->
                            <form action="inventory.php" method="POST">
                                <input type="hidden" name="product_id" value="<?php echo $pid; ?>">

                                <td><?php echo htmlspecialchars($pid); ?></td>

                                <td colspan=3>
                                    <input type="text" name="name" class="form-control form-control-sm small-input" value="<?php echo htmlspecialchars($row['name']); ?>" required>
                                </td>

                                <td>
                                    <input type="text" name="name_urdu" class="form-control form-control-sm urdu-text small-input" value="<?php echo htmlspecialchars($row['name_urdu']); ?>">
                                </td>

                                <td class="d-none">
                                    <input type="text" name="sku" class="form-control form-control-sm small-input" value="<?php echo htmlspecialchars($row['sku']); ?>">
                                </td>

                                <td>
                                    <input type="number" step="0.01" name="retail_price" class="form-control form-control-sm small-input" value="<?php echo number_format($row['retail_price'], 2, '.', ''); ?>">
                                </td>

                                <td>
                                    <input type="number" step="0.01" name="wholesale_price" class="form-control form-control-sm small-input" value="<?php echo number_format($row['wholesale_price'], 2, '.', ''); ?>">
                                </td>

                                <td>
                                    <input type="number" step="0.01" name="list_price" class="form-control form-control-sm small-input" value="<?php echo number_format($row['list_price'], 2, '.', ''); ?>">
                                </td>

                                <td>
                                    <input type="number" step="0.01" name="purchase_price" class="form-control form-control-sm small-input" value="<?php echo number_format($row['purchase_price'], 2, '.', ''); ?>">
                                </td>

                                <td>
                                    <input type="number" step="1" name="stock" class="form-control form-control-sm small-input" value="<?php echo (int)$row['stock']; ?>">
                                </td>

                                <td>
                                    <input type="number" step="1" name="reorder_level" class="form-control form-control-sm small-input" value="<?php echo (int)$row['reorder_level']; ?>">
                                </td>

                                <td>
                                    <select name="category_id" class="form-select form-select-sm small-input">
                                        <option value="">Uncategorized</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo $cat['category_id']; ?>" <?php if ($cat['category_id'] == $row['category_id']) echo 'selected'; ?>>
                                                <?php echo htmlspecialchars($cat['category_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>

                                <td class="d-flex gap-1">
                                    <!-- Update button -->
                                    <button type="submit" name="action" value="update_product_full" class="btn btn-sm btn-success update-btn">U</button>

                                    <!-- Delete button sets action=delete and uses same product_id hidden field -->
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this product?');">X</button>
                                </td>
                            </form>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="12" class="text-center">No products found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h2 class="mt-5">Items to Reorder</h2>
    <?php
    if ($result_reorder && $result_reorder->num_rows > 0) {
        $items = [];
        $itemCategories = [];

        // Build arrays grouped by category
        $result_reorder->data_seek(0);
        while ($row = $result_reorder->fetch_assoc()) {
            $cat = $row['category_name'] ?: 'Uncategorized';
            $items[$cat][] = $row;
            $itemCategories[$row['name']][] = $cat;
        }

        foreach ($items as $category => $catItems) {
            echo "<div class='reorder-category mb-4'>";
            echo "<h1>" . htmlspecialchars($category) . "</h1>";
            echo "<ol>";
            foreach ($catItems as $i => $item) {
                $otherCats = array_diff($itemCategories[$item['name']], [$category]);
                $note = !empty($otherCats) ? ' (also in ' . htmlspecialchars(implode(", ", $otherCats)) . ')' : '';
                echo "<li><label>";
                echo htmlspecialchars($item['name']) . " (Stock: " . htmlspecialchars($item['stock']) . ")";
                if ($note) {
                    echo " <small class='text-muted'>$note</small>";
                }
                echo "</label></li>";
            }
            echo "</ol>";
            echo "</div>";
        }
    } else {
        echo "<p>No items need reordering.</p>";
    }
    ?>

</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1" aria-labelledby="addProductModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form action="inventory.php" method="POST">
        <div class="modal-header">
          <h5 class="modal-title" id="addProductModalLabel">Add New Product</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="action" value="add_product">
            <div class="mb-3">
                <label for="name" class="form-label">Name</label>
                <input type="text" class="form-control" id="name" name="name" required>
            </div>
            <div class="mb-3">
                <label for="name_urdu" class="form-label">Name (Urdu)</label>
                <input type="text" class="form-control urdu-text" id="name_urdu" name="name_urdu">
            </div>
            <div class="mb-3">
                <label for="sku" class="form-label">SKU</label>
                <input type="text" class="form-control" id="sku" name="sku" required>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="retail_price" class="form-label">Retail Price</label>
                    <input type="number" step="0.01" class="form-control" id="retail_price" name="retail_price" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="wholesale_price" class="form-label">Wholesale Price</label>
                    <input type="number" step="0.01" class="form-control" id="wholesale_price" name="wholesale_price" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="list_price" class="form-label">List Price (MSRP)</label>
                    <input type="number" step="0.01" class="form-control" id="list_price" name="list_price" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="purchase_price" class="form-label">Purchase Price (Cost)</label>
                    <input type="number" step="0.01" class="form-control" id="purchase_price" name="purchase_price" required>
                </div>
            </div>

            <div class="mb-3">
                <label for="stock" class="form-label">Stock</label>
                <input type="number" class="form-control" id="stock" name="stock" required>
            </div>

            <div class="mb-3">
                <label for="reorder_level" class="form-label">Reorder Level</label>
                <input type="number" class="form-control" id="reorder_level" name="reorder_level" required>
            </div>

            <div class="mb-3">
                <label for="category_id_add" class="form-label">Category</label>
                <select class="form-select" id="category_id_add" name="category_id" required>
                    <option value="" selected disabled>Select Category</option>
                    <?php foreach($categories as $category): ?>
                        <option value="<?php echo $category['category_id']; ?>"><?php echo htmlspecialchars($category['category_name']); ?></option>
                    <?php endforeach; ?>
                </select>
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

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <form action="inventory.php" method="POST">
        <div class="modal-header">
          <h5 class="modal-title" id="addCategoryModalLabel">Add New Category</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="action" value="add_category">
            <div class="mb-3">
                <label for="category_name" class="form-label">Category Name</label>
                <input type="text" class="form-control" id="category_name" name="category_name" required>
            </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary">Save Category</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<script>
// Client-side search (no AJAX)
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('searchInput');
    const tableBody = document.getElementById('inventory-table-body');

    searchInput.addEventListener('input', function() {
        const filter = this.value.toLowerCase().trim();
        const rows = tableBody.querySelectorAll('tr');

        rows.forEach(row => {
            // find input with name="name" in this row
            const nameInput = row.querySelector('input[name="name"]');
            const itemName = nameInput ? nameInput.value.toLowerCase() : '';
            if (itemName.includes(filter)) {
                row.classList.remove('d-none');
            } else {
                row.classList.add('d-none');
            }
        });
    });

    // PDF generator for reorder list
    document.getElementById('downloadPdfButton').addEventListener('click', function () {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF("p", "mm", "a4");

        const currentDate = new Date();
        const day = String(currentDate.getDate()).padStart(2, '0');
        const month = String(currentDate.getMonth() + 1).padStart(2, '0');
        const year = String(currentDate.getFullYear()).slice(-2);
        const formattedDate = `${day}${month}${year}`;

        const categories = document.querySelectorAll('.reorder-category');
        const pageHeight = 297;
        const marginTop = 40;
        const lineHeight = 10;
        const bottomMargin = 20;

        categories.forEach((categoryElement, catIndex) => {
            const categoryTitleEl = categoryElement.querySelector('h1');
            if (!categoryTitleEl) return;
            const categoryTitle = categoryTitleEl.innerText;
            const listItems = Array.from(categoryElement.querySelectorAll('ol li'));

            if (catIndex !== 0) doc.addPage();

            doc.setFontSize(18);
            doc.text(categoryTitle, 10, 20);

            let y = marginTop;
            doc.setFontSize(12);

            listItems.forEach((li, index) => {
                const text = li.innerText.trim();
                // split long lines if needed (simple)
                const lines = doc.splitTextToSize(`${index + 1}. ${text}`, 180);
                lines.forEach(line => {
                    doc.text(line, 12, y);
                    y += lineHeight;
                    if (y > pageHeight - bottomMargin) {
                        doc.addPage();
                        y = marginTop;
                    }
                });
            });
        });

        doc.save(`Reorder_List_${formattedDate}.pdf`);
    });
});
</script>

</body>
</html>
