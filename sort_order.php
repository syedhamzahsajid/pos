<?php
include 'db_connect.php';

// Fetch categories ordered by sort_order then name
$sql = "SELECT * FROM categories ORDER BY sort_order ASC, category_name ASC";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Sort Categories</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
  <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
  <style>
    body { padding: 20px; }
    #categoryList { list-style: none; padding: 0; }
    #categoryList li {
      padding: 12px;
      margin-bottom: 6px;
      background: #f8f9fa;
      border: 1px solid #ddd;
      cursor: grab;
      font-size: 18px;
    }
    #categoryList li:hover { background: #e9ecef; }
  </style>
</head>
<body>
<div class="container">
  <h2 class="mb-4">Reorder Categories</h2>

  <ul id="categoryList">
    <?php while ($row = $result->fetch_assoc()): ?>
      <li data-id="<?= $row['category_id'] ?>"><?= htmlspecialchars($row['category_name']) ?></li>
    <?php endwhile; ?>
  </ul>

  <button id="saveOrder" class="btn btn-primary mt-3">Save Order</button>
  <a href="inventory.php" class="btn btn-secondary mt-3">Back to Inventory</a>
</div>

<script>
$(function () {
  $("#categoryList").sortable();

  $("#saveOrder").click(function () {
    var order = [];
    $("#categoryList li").each(function () {
      order.push($(this).data("id"));
    });

    $.ajax({
      url: "sort_categories.php",
      method: "POST",
      data: { order: order },
      success: function (response) {
        alert(response);
        location.reload();
      },
      error: function () {
        alert("Error saving order.");
      }
    });
  });
});
</script>
</body>
</html>
