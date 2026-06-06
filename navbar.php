<?php
if (isset($conn)) {
    // --- 1. Increment the Hit Counter ---
    $conn->query("UPDATE site_stats SET total_hits = total_hits + 1 WHERE id = 1");

    // --- 2. Fetch the updated counts ---
    // Total Site Hits (Page Loads)
    $stats_res = $conn->query("SELECT total_hits FROM site_stats WHERE id = 1");
    $total_hits = ($stats_res) ? $stats_res->fetch_assoc()['total_hits'] : 0;

    // Total Customers
    $cust_res = $conn->query("SELECT COUNT(*) as total FROM customers");
    $total_cust = ($cust_res) ? $cust_res->fetch_assoc()['total'] : 0;
} else {
    $total_hits = 0;
    $total_cust = 0;
}
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
   <div class="container-fluid">
      <a class="navbar-brand fw-bold text-info" href="index.php">
          <i class="fas fa-motorcycle me-2"></i>Zahid Autos
      </a>
      
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
         <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="navbarNav">
         <ul class="navbar-nav me-auto">
            
            <li class="nav-item"><a class="nav-link" href="customer_history.php">History</a></li>
            <li class="nav-item"><a class="nav-link" href="inventory.php">Inventory</a></li>
            <li class="nav-item"><a class="nav-link" href="add_customer.php">Add Customer</a></li>
            <li class="nav-item"><a class="nav-link" href="invoices.php">Invoices</a></li>
             <li class="nav-item"><a class="nav-link" href="merge_process.php">Merge Invoices</a></li>
            <li class="nav-item"><a  class="nav-link" href="backup.php">Backup</a></li>
             <li class="nav-item"><a  class="nav-link" href="dictionary.php">Dictionary</a></li>
         </ul>

          
          
          
          
          
          <div class="navbar" style="background: #333; color: #fff; padding: 15px; display: flex; justify-content: space-between;">
    <div>
        <a href="#" style="color: white; margin-right: 15px; text-decoration: none;">Dashboard</a>
        <a href="#" style="color: white; text-decoration: none;">Settings</a>
    </div>
    

</div>

          
          
          
          
          
          
          
          
         <div class="d-flex gap-2 align-items-center">
            <span class="badge bg-danger rounded-pill px-3 py-2" title="Daily Page Hits Counter">
                <i class="fas fa-chart-line me-1"></i> Site Hits: <?php echo number_format($total_hits); ?>
            </span>

            <span class="badge bg-primary rounded-pill px-3 py-2">
                <i class="fas fa-users me-1"></i> Customers: <?php echo $total_cust; ?>
            </span>
            
            
         </div>
      </div>
   </div>
</nav>

<script src="/js/app_offline.js"></script>