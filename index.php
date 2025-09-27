<?php
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}
require_once 'database.php';



/* --- CARDS --- */
$total_items = (int)( $conn->query("SELECT COUNT(*) AS c FROM items")->fetch_assoc()['c'] ?? 0 );
$low_stock_items = (int)( $conn->query("SELECT COUNT(*) AS c FROM items WHERE stock_quantity < 20")->fetch_assoc()['c'] ?? 0 );
$total_customers = (int)( $conn->query("SELECT COUNT(*) AS c FROM customers")->fetch_assoc()['c'] ?? 0 );
$total_credit = (float)( $conn->query("SELECT SUM(current_credit_due) AS s FROM customers")->fetch_assoc()['s'] ?? 0.0 );

/* --- RECENT TRANSACTIONS (join customer/supplier for name) --- */
$sql_recent = "
    SELECT 
        t.type, t.amount, t.transaction_date,
        c.name AS customer_name,
        s.name AS supplier_name
    FROM transactions t
    LEFT JOIN customers c ON t.customer_id = c.customer_id
    LEFT JOIN suppliers s ON t.supplier_id = s.supplier_id
    ORDER BY t.transaction_date DESC
    LIMIT 8
";
$recent_txn = $conn->query($sql_recent);

/* --- BAR: MONTHLY SALES (from invoices) --- */
$sql_bar = "
    SELECT DATE_FORMAT(invoice_date, '%Y-%m') AS month, SUM(total_amount) AS total_sales
    FROM invoices
    GROUP BY month
    ORDER BY month ASC
";
$r_bar = $conn->query($sql_bar);
$bar_labels = []; $bar_values = [];
if ($r_bar && $r_bar->num_rows > 0) {
    while ($row = $r_bar->fetch_assoc()) {
        $bar_labels[] = $row['month'];
        $bar_values[] = (float)$row['total_sales'];
    }
}

/* --- PIE: ITEMS BY CATEGORY --- */
$sql_pie = "
    SELECT COALESCE(NULLIF(TRIM(category), ''), 'Uncategorized') AS category, COUNT(*) AS cnt
    FROM items
    GROUP BY category
";
$r_pie = $conn->query($sql_pie);
$pie_labels = []; $pie_values = [];
if ($r_pie && $r_pie->num_rows > 0) {
    while ($row = $r_pie->fetch_assoc()) {
        $pie_labels[] = $row['category'];
        $pie_values[] = (int)$row['cnt'];
    }
}

/* --- RIGHT TABLE: TOP 5 CUSTOMERS (by invoice total) --- */
$sql_top_customers = "
    SELECT c.name, SUM(i.total_amount) AS total_spent
    FROM invoices i
    INNER JOIN customers c ON c.customer_id = i.customer_id
    GROUP BY c.customer_id, c.name
    ORDER BY total_spent DESC
    LIMIT 5
";
$top_customers = $conn->query($sql_top_customers);

/* --- RIGHT TABLE: TOP 5 ITEMS SOLD (by quantity) --- */
$sql_top_items = "
    SELECT item_name, SUM(quantity) AS qty_sold, SUM(total) AS revenue
    FROM invoice_items
    GROUP BY item_name
    ORDER BY qty_sold DESC
    LIMIT 5
";
$top_items = $conn->query($sql_top_items);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>IMS Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --primary-bg: #f4f7f9;
            --sidebar-bg: #2c3e50;
            --sidebar-item-bg: #34495e;
            --sidebar-item-active: #4a90e2;
            --text-color-light: #ecf0f1;
            --text-color-dark: #34495e;
            --header-bg: #ffffff;
            --box-shadow: rgba(0, 0, 0, 0.1);
        }
        body {
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: var(--primary-bg);
            overflow: hidden;
        }
        #wrapper { display: flex; height: 100vh; }
        #sidebar-wrapper {
            background-color: var(--sidebar-bg);
            color: var(--text-color-light);
            transition: width 0.3s ease-in-out;
            width: 250px;
            z-index: 1001;
            position: relative;
        }
        #wrapper.toggled #sidebar-wrapper { width: 80px; }
        .sidebar-heading { display: flex; align-items: center; height: 60px; font-size: 1.5rem; font-weight: 700; color: white; border-bottom: 1px solid var(--sidebar-item-bg); padding: 0 1.5rem; justify-content: space-between; }
        #wrapper.toggled .sidebar-heading { justify-content: center; padding: 0; }
        #sidebarToggle { background: none; border: none; color: white; font-size: 1.25rem; transition: transform 0.3s ease; }
        #wrapper.toggled #sidebarToggle { transform: rotate(180deg); }
        .list-group-item { display: flex; align-items: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--text-color-light); background-color: var(--sidebar-bg); border: none; padding: 1rem 1.5rem; transition: all 0.3s ease; }
        .list-group-item:hover, .list-group-item.active { color: white; background-color: var(--sidebar-item-bg); }
        .list-group-item.active { border-left: 4px solid var(--sidebar-item-active); }
        .list-group-item i { width: 30px; font-size: 1.25rem; text-align: center; }
        .list-group-item span { margin-left: 1rem; transition: opacity 0.3s ease; }
        #wrapper.toggled .list-group-item span { opacity: 0; }
        #page-content-wrapper { flex-grow: 1; display: flex; flex-direction: column; overflow-y: auto; padding: 20px; }
        .navbar { background-color: var(--header-bg); border-radius: 12px; margin-bottom: 20px; box-shadow: 0 4px 6px -1px var(--box-shadow); position: sticky; top: 0; z-index: 1000; }
        .navbar .form-control { border-radius: 50px; border: 1px solid #e0e0e0; background-color: #f8f9fa; }
        .navbar .btn-outline-secondary { border-radius: 0 50px 50px 0; border: 1px solid #e0e0e0; color: var(--text-color-dark); background-color: #f8f9fa; }
        .rounded-circle { border: 2px solid var(--sidebar-item-active); }
    </style>
</head>
<body>

<div class="d-flex" id="wrapper">
    <div class="border-end" id="sidebar-wrapper">
        <div class="sidebar-heading">
            <div class="d-flex align-items-center">
                <img src="https://placehold.co/40x40/7a63c9/FFFFFF?text=IMS" alt="Logo" class="rounded-circle">
                <span class="ms-3">IMS</span>
            </div>
            <button class="btn p-0" id="sidebarToggle"><i class="fas fa-angle-left"></i></button>
        </div>
        <div class="list-group list-group-flush mt-3">
            <a href="index.php" class="list-group-item list-group-item-action" id="dashboard-link"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
                        <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i> <span>Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>

<div class="container-fluid py-4">
    <!-- Title -->
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h2 class="mb-0">Dashboard</h2>
    </div>

    <!-- Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6 col-sm-12">
            <a href="items.php?filter=low_stock" class="card card-link text-decoration-none shadow-sm">
                <div class="card-body p-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="text-muted text-uppercase fw-bold mb-2">Low Stock</h6>
                        <h3 class="fw-bold text-danger mb-0"><?= $low_stock_items; ?></h3>
                    </div>
                    <i class="fas fa-exclamation-triangle fa-2x text-danger"></i>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-md-6 col-sm-12">
            <a href="items.php" class="card card-link text-decoration-none shadow-sm">
                <div class="card-body p-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="text-muted text-uppercase fw-bold mb-2">Stock on Hand</h6>
                        <h3 class="fw-bold mb-0"><?= $total_items; ?></h3>
                    </div>
                    <i class="fas fa-boxes fa-2x text-primary"></i>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-md-6 col-sm-12">
            <a href="customers.php" class="card card-link text-decoration-none shadow-sm">
                <div class="card-body p-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="text-muted text-uppercase fw-bold mb-2">Customers</h6>
                        <h3 class="fw-bold mb-0"><?= $total_customers; ?></h3>
                    </div>
                    <i class="fas fa-users fa-2x text-success"></i>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-md-6 col-sm-12">
            <a href="customers.php" class="card card-link text-decoration-none shadow-sm">
                <div class="card-body p-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="text-muted text-uppercase fw-bold mb-2">Credit Due</h6>
                        <h3 class="fw-bold text-warning mb-0">$<?= number_format($total_credit, 2); ?></h3>
                    </div>
                    <i class="fas fa-credit-card fa-2x text-warning"></i>
                </div>
            </a>
        </div>
    </div>
    <!-- Line chart + summary -->
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">Sales vs Expenses vs Profit</div>
                <div class="card-body">
                    <canvas id="profitChart" height="110"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">Summary</div>
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="text-muted">Current Month Earnings</div>
                        <div id="currentEarnings" class="fw-bold">$0.00</div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="text-muted">Best Month</div>
                        <div id="bestMonth" class="fw-bold">N/A</div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="text-muted">Worst Month</div>
                        <div id="worstMonth" class="fw-bold">N/A</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bar + Pie side-by-side -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">Monthly Sales</div>
                <div class="card-body">
                    <canvas id="salesChart" height="120"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">Items by Category</div>
                <div class="card-body">
                    <canvas id="categoryChart" height="120"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Two tables side-by-side -->
    <div class="row g-4">
        <!-- Recent Transactions -->
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-bold">Recent Transactions</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th class="text-end">Amount</th>
                                    <th>Party</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($recent_txn && $recent_txn->num_rows > 0): ?>
                                <?php while ($r = $recent_txn->fetch_assoc()):
                                    $type = strtolower(trim($r['type']));
                                    $isIncome = in_array($type, ['sale','payment','income']);
                                    $amountClass = $isIncome ? 'text-success' : 'text-danger';
                                    $party = $r['customer_name'] ?: ($r['supplier_name'] ?: '-');
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($r['type']); ?></td>
                                        <td class="text-end fw-bold <?= $amountClass; ?>">$<?= number_format((float)$r['amount'], 2); ?></td>
                                        <td><?= htmlspecialchars($party); ?></td>
                                        <td><?= date('Y-m-d', strtotime($r['transaction_date'])); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="text-center text-muted">No recent transactions.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top 5 Customers + Top 5 Items (stacked) -->
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Top 5 Customers (by Sales)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Customer</th>
                                    <th class="text-end">Total Spent</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($top_customers && $top_customers->num_rows > 0): ?>
                                <?php while ($c = $top_customers->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($c['name']); ?></td>
                                        <td class="text-end fw-bold">$<?= number_format((float)$c['total_spent'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="2" class="text-center text-muted">No data.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">Top 5 Items Sold (by Quantity)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="text-end">Qty Sold</th>
                                    <th class="text-end">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($top_items && $top_items->num_rows > 0): ?>
                                <?php while ($it = $top_items->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($it['item_name']); ?></td>
                                        <td class="text-end"><?= (int)$it['qty_sold']; ?></td>
                                        <td class="text-end fw-bold">$<?= number_format((float)$it['revenue'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="3" class="text-center text-muted">No data.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>

</div><!-- /container -->

<div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>

        
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
 <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// ---- PROFIT LINE CHART + SUMMARY ----
async function loadProfitChart() {
    const res = await fetch('get_profit_data.php', { cache: 'no-cache' });
    const data = await res.json();

    const labels   = data.map(r => r.period);
    const sales    = data.map(r => +r.total_sales);
    const expenses = data.map(r => +r.total_expenses);
    const profit   = data.map(r => +r.profit);

    new Chart(document.getElementById('profitChart').getContext('2d'), {
        type: 'line',
        data: {
            labels,
            datasets: [
                { label: 'Sales',    data: sales,    borderColor: '#4CAF50', fill: false, tension: 0.35 },
                { label: 'Expenses', data: expenses, borderColor: '#F44336', fill: false, tension: 0.35 },
                { label: 'Profit',   data: profit,   borderColor: '#2196F3', fill: false, tension: 0.35 },
            ]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'top' },
                title:  { display: true, text: 'Monthly Sales, Expenses, and Profit' }
            },
            scales: { y: { beginAtZero: true } }
        }
    });

    if (data.length > 0) {
        const current = data[data.length - 1];
        document.getElementById('currentEarnings').textContent = `$${(+current.profit).toFixed(2)}`;

        const best  = data.reduce((a, b) => (+a.profit > +b.profit ? a : b));
        const worst = data.reduce((a, b) => (+a.profit < +b.profit ? a : b));
        document.getElementById('bestMonth').textContent  = `${best.period} ($${(+best.profit).toFixed(2)})`;
        document.getElementById('worstMonth').textContent = `${worst.period} ($${(+worst.profit).toFixed(2)})`;
    }
}
loadProfitChart();

// ---- BAR: MONTHLY SALES ----
new Chart(document.getElementById('salesChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($bar_labels); ?>,
        datasets: [{
            label: 'Monthly Sales',
            data: <?= json_encode($bar_values); ?>,
            backgroundColor: 'rgba(54, 162, 235, 0.5)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
        }]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true } } }
});

// ---- PIE: ITEMS BY CATEGORY ----
new Chart(document.getElementById('categoryChart').getContext('2d'), {
    type: 'pie',
    data: {
        labels: <?= json_encode($pie_labels); ?>,
        datasets: [{
            data: <?= json_encode($pie_values); ?>,
            backgroundColor: ['#007bff','#28a745','#ffc107','#dc3545','#6c757d','#17a2b8','#8e44ad','#e67e22']
        }]
    },
    options: { responsive: true, plugins: { legend: { position: 'top' } } }
});


    document.getElementById('sidebarToggle').addEventListener('click', function() {
        wrapper.classList.toggle('toggled');
    });
</script>
</body>
</html>
