<?php
session_start();
include 'db_connect.php'; // must set up $conn as mysqli connection

// --- Search Configuration ---
$search_query = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// --- Pagination Configuration ---
$limit = 30; 
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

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

    // Delete product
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

    // Full-row Update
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

// --- SQL WHERE Clause for Search ---
$where_clause = "";
if ($search_query != "") {
    $where_clause = " WHERE p.name LIKE '%$search_query%' OR p.name_urdu LIKE '%$search_query%' OR p.sku LIKE '%$search_query%' ";
}

// --- Get Total Count for Pagination (Adjusted for Search) ---
$total_sql = "SELECT COUNT(*) as total FROM products p" . $where_clause;
$total_res = $conn->query($total_sql);
$total_products = $total_res->fetch_assoc()['total'];
$total_pages = ceil($total_products / $limit);

// --- Fetch products with Search, LIMIT and OFFSET ---
$sql_products = "SELECT p.*, c.category_name, c.sort_order 
FROM products p 
LEFT JOIN categories c ON p.category_id = c.category_id 
$where_clause
ORDER BY c.sort_order ASC, c.category_name ASC, p.name ASC
LIMIT $limit OFFSET $offset";
$result_products = $conn->query($sql_products);

// --- Fetch items below reorder level ---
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

    <?php if (!empty($add_error)): ?> <div class="alert alert-danger"><?= htmlspecialchars($add_error) ?></div> <?php endif; ?>
    <?php if (!empty($category_error)): ?> <div class="alert alert-danger"><?= htmlspecialchars($category_error) ?></div> <?php endif; ?>
    <?php if (!empty($delete_error)): ?> <div class="alert alert-danger"><?= htmlspecialchars($delete_error) ?></div> <?php endif; ?>
    <?php if (!empty($update_error)): ?> <div class="alert alert-danger"><?= htmlspecialchars($update_error) ?></div> <?php endif; ?>

    <div class="mb-3">
      <form action="inventory.php" method="GET" class="input-group">
        <input type="text" name="search" id="searchInput" class="form-control" placeholder="Search by name, Urdu name, or SKU..." value="<?php echo htmlspecialchars($search_query); ?>">
        <button class="btn btn-outline-secondary" type="submit">Search Database</button>
        <?php if($search_query): ?>
            <a href="inventory.php" class="btn btn-outline-danger">Clear</a>
        <?php endif; ?>
      </form>
      <small class="text-muted">Type to filter current page, press Enter to search full database.</small>
    </div>

    <div class="table-responsive mb-3">
        <table class="table table-striped table-bordered align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th colspan=3>Name</th>
                    <th colspan=2>Urdu Name</th>
                    <th class="d-none">SKU</th>
                    <th>Retail</th>
                    <th>w Price</th>
                    <th class="list-price-col">List Price</th>
                    <th class="cost-col">P Price</th>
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
                            <form action="inventory.php" method="POST">
                                <input type="hidden" name="product_id" value="<?php echo $pid; ?>">
                                <td><?php echo htmlspecialchars($pid); ?></td>
                                <td colspan=3>
                                    <input type="text" name="name" class="form-control form-control-sm small-input" value="<?php echo htmlspecialchars($row['name']); ?>" required>
                                </td>
                                <td colspan=2>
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
                                    <button type="submit" name="action" value="update_product_full" class="btn btn-sm btn-success update-btn">U</button>
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this product?');">X</button>
                                </td>
                            </form>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="12" class="text-center">No products found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
    <nav aria-label="Page navigation">
      <ul class="pagination justify-content-center flex-wrap">
        <li class="page-item <?php if($page <= 1) echo 'disabled'; ?>">
          <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search_query); ?>">Previous</a>
        </li>
        <?php for($i = 1; $i <= $total_pages; $i++): ?>
          <li class="page-item <?php if($page == $i) echo 'active'; ?>">
            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search_query); ?>"><?php echo $i; ?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?php if($page >= $total_pages) echo 'disabled'; ?>">
          <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search_query); ?>">Next</a>
        </li>
      </ul>
    </nav>
    <?php endif; ?>

    <h2 class="mt-5">Items to Reorder</h2>
    <?php
    if ($result_reorder && $result_reorder->num_rows > 0) {
        $items = [];
        $itemCategories = [];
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
                echo "<li><label>" . htmlspecialchars($item['name']) . " (Stock: " . htmlspecialchars($item['stock']) . ")";
                if ($note) echo " <small class='text-muted'>$note</small>";
                echo "</label></li>";
            }
            echo "</ol></div>";
        }
    } else {
        echo "<p>No items need reordering.</p>";
    }
    ?>

</div>

<div class="modal fade" id="addProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form action="inventory.php" method="POST">
        <div class="modal-header">
          <h5 class="modal-title">Add New Product</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="action" value="add_product">
            <div class="mb-3"><label class="form-label">Name</label><input type="text" class="form-control" name="name" required></div>
            <div class="mb-3"><label class="form-label">Name (Urdu)</label><input type="text" class="form-control urdu-text" name="name_urdu"></div>
            <div class="mb-3"><label class="form-label">SKU</label><input type="text" class="form-control" name="sku" required></div>
            <div class="row">
                <div class="col-md-6 mb-3"><label class="form-label">Retail Price</label><input type="number" step="0.01" class="form-control" name="retail_price" required></div>
                <div class="col-md-6 mb-3"><label class="form-label">Wholesale Price</label><input type="number" step="0.01" class="form-control" name="wholesale_price" required></div>
                <div class="col-md-6 mb-3"><label class="form-label">List Price</label><input type="number" step="0.01" class="form-control" name="list_price" required></div>
                <div class="col-md-6 mb-3"><label class="form-label">Purchase Price</label><input type="number" step="0.01" class="form-control" name="purchase_price" required></div>
            </div>
            <div class="mb-3"><label class="form-label">Stock</label><input type="number" class="form-control" name="stock" required></div>
            <div class="mb-3"><label class="form-label">Reorder Level</label><input type="number" class="form-control" name="reorder_level" required></div>
            <div class="mb-3">
                <label class="form-label">Category</label>
                <select class="form-select" name="category_id" required>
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

<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <form action="inventory.php" method="POST">
        <div class="modal-header">
          <h5 class="modal-title">Add New Category</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="action" value="add_category">
            <div class="mb-3"><label class="form-label">Category Name</label><input type="text" class="form-control" name="category_name" required></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary">Save Category</button>
        </div>
      </form>
    </div>
  </div>
</div>
    <?php
// 1. Save the new translations to the dictionary
if (isset($_POST['translations'])) {
    $stmt = $conn->prepare("INSERT IGNORE INTO urdu_words_dictionary (english_word, urdu_word) VALUES (?, ?)");
    foreach ($_POST['translations'] as $eng => $urdu) {
        $urdu = trim($urdu);
        if (!empty($urdu)) {
            $stmt->bind_param("ss", $eng, $urdu);
            $stmt->execute();
        }
    }
    $stmt->close();
}

// 2. AUTO-UPDATE PRODUCTS: Fix all products missing Urdu names using the dictionary
// Get all dictionary words mapped out for memory-efficient replacing
$dictionary = [];
$res = $conn->query("SELECT english_word, urdu_word FROM urdu_words_dictionary");
while($row = $res->fetch_assoc()) {
    $dictionary[$row['english_word']] = $row['urdu_word'];
}

// Fetch products that need Urdu names
$prod_res = $conn->query("SELECT product_id, name FROM products WHERE name_urdu IS NULL OR name_urdu = '' OR name_urdu = name");
$update_stmt = $conn->prepare("UPDATE products SET name_urdu = ? WHERE product_id = ?");

while ($prod = $prod_res->fetch_assoc()) {
    $eng_name = $prod['name'];
    // Break the product name down into lowercase pieces
    $words = explode(' ', strtolower($eng_name));
    $urdu_pieces = [];

    foreach ($words as $word) {
        // Clean punctuation from word check
        $clean_word = preg_replace('/[^a-zA-Z]/', '', $word);
        
        // If the word exists in our dictionary, use the Urdu translation
        if (isset($dictionary[$clean_word])) {
            $urdu_pieces[] = $dictionary[$clean_word];
        } else {
            // If it's a model number like '70' or an untranslated brand, keep the English word
            $urdu_pieces[] = $word; 
        }
    }

    // Combine them back into a single sentence
    $compiled_urdu_name = implode(' ', $urdu_pieces);

    // Update the product record
    $update_stmt->bind_param("si", $compiled_urdu_name, $prod['product_id']);
    $update_stmt->execute();
}
$update_stmt->close();

header("Location: missing_translations.php?success=1");
exit;
?>
    <form action="save_dictionary.php" method="POST">
    <table border="1" cellpadding="10" style="border-collapse: collapse; width: 500px;">
        <thead>
            <tr style="background-color: #f2f2f2;">
                <th>English Word</th>
                <th>Urdu Translation</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $missing = getMissingDictionaryWords($conn);
            foreach ($missing as $word) { 
            ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($word); ?></strong></td>
                <td>
                    <input type="text" name="translations[<?php echo htmlspecialchars($word); ?>]" dir="rtl" style="font-size: 16px; width: 100%;">
                </td>
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <br>
    <button type="submit" style="padding: 10px 20px; background: green; color: white; border: none; cursor: pointer;">
        Save All & Auto-Update Products
    </button>
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('searchInput');
    const tableBody = document.getElementById('inventory-table-body');

    // Filter current view immediately
    searchInput.addEventListener('input', function() {
        const filter = this.value.toLowerCase().trim();
        const rows = tableBody.querySelectorAll('tr');
        rows.forEach(row => {
            const nameInput = row.querySelector('input[name="name"]');
            const urduInput = row.querySelector('input[name="name_urdu"]');
            const itemName = nameInput ? nameInput.value.toLowerCase() : '';
            const itemUrdu = urduInput ? urduInput.value.toLowerCase() : '';
            
            if (itemName.includes(filter) || itemUrdu.includes(filter)) {
                row.classList.remove('d-none');
            } else {
                row.classList.add('d-none');
            }
        });
    });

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