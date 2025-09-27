<?php
// ====================================================================
// Configuration: Database Connection
// ====================================================================
// Note: This code includes the database connection directly for simplicity.
// If you have a separate 'database.php' file, you can replace this
// block with `require_once 'database.php';`
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

include 'database.php';

// ====================================================================
// Function to handle form submissions and update data
// ====================================================================
function handleFormSubmission($conn) {
    // Check if any form was submitted
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        $message = '';
        $alertType = '';

        // Handle a new customer payment
        if ($action === 'recordPayment') {
            $customerId = $_POST['customer_id'] ?? null;
            $amount = $_POST['amount'] ?? null;
            $method = $_POST['method'] ?? null;
            $remarks = $_POST['remarks'] ?? null;

            if ($customerId && $amount && $method) {
                $conn->begin_transaction();
                try {
                    // 1. Get the current credit due from the customers table
                    $stmt = $conn->prepare("SELECT current_credit_due FROM customers WHERE customer_id = ?");
                    $stmt->bind_param("i", $customerId);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $customer = $result->fetch_assoc();
                    $stmt->close();

                    if ($customer) {
                        $newCreditDue = $customer['current_credit_due'] - $amount;

                        // 2. Insert the payment record into the transactions table
                        $stmt = $conn->prepare("INSERT INTO transactions (type, customer_id, supplier_id, amount, payment_method, remarks, transaction_date) VALUES (?, ?, NULL, ?, ?, ?, NOW())");
                        $type = 'payment';
                        $stmt->bind_param("sidss", $type, $customerId, $amount, $method, $remarks);
                        $stmt->execute();
                        $stmt->close();

                        // 3. Update the customer's credit due
                        $stmt = $conn->prepare("UPDATE customers SET current_credit_due = ? WHERE customer_id = ?");
                        $stmt->bind_param("di", $newCreditDue, $customerId);
                        $stmt->execute();
                        $stmt->close();

                        $conn->commit();
                        $message = "Payment recorded successfully!";
                        $alertType = "success";
                    } else {
                        $message = "Customer not found.";
                        $alertType = "danger";
                    }
                } catch (mysqli_sql_exception $exception) {
                    $conn->rollback();
                    $message = "Transaction failed: " . $exception->getMessage();
                    $alertType = "danger";
                }
            } else {
                $message = "Invalid payment data.";
                $alertType = "danger";
            }
        }
        
        // Handle a new supplier purchase
        if ($action === 'recordPurchase') {
            $supplierId = $_POST['supplier_id'] ?? null;
            $amount = $_POST['amount'] ?? null;
            $method = $_POST['method'] ?? null;
            $remarks = $_POST['remarks'] ?? null;

            if ($supplierId && $amount && $method) {
                $conn->begin_transaction();
                try {
                    // Insert the purchase record into the transactions table
                    $stmt = $conn->prepare("INSERT INTO transactions (type, customer_id, supplier_id, amount, payment_method, remarks, transaction_date) VALUES (?, NULL, ?, ?, ?, ?, NOW())");
                    $type = 'purchase';
                    $stmt->bind_param("idss", $type, $supplierId, $amount, $method, $remarks);
                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();
                    $message = "Purchase recorded successfully!";
                    $alertType = "success";
                } catch (mysqli_sql_exception $exception) {
                    $conn->rollback();
                    $message = "Transaction failed: " . $exception->getMessage();
                    $alertType = "danger";
                }
            } else {
                $message = "Invalid purchase data.";
                $alertType = "danger";
            }
        }
        
        // Handle adding a new supplier
        if ($action === 'addSupplier') {
            $name = $_POST['name'] ?? null;
            $phone = $_POST['phone'] ?? null;
            $email = $_POST['email'] ?? null;
            $address = $_POST['address'] ?? null;
            
            if ($name) {
                $stmt = $conn->prepare("INSERT INTO suppliers (name, phone, email, address, date_created) VALUES (?, ?, ?, ?, NOW())");
                $stmt->bind_param("ssss", $name, $phone, $email, $address);
                if ($stmt->execute()) {
                    $message = "Supplier added successfully!";
                    $alertType = "success";
                } else {
                    $message = "Failed to add supplier: " . $conn->error;
                    $alertType = "danger";
                }
                $stmt->close();
            } else {
                $message = "Supplier name is required.";
                $alertType = "danger";
            }
        }
        
        // Redirect to the same page to prevent form resubmission on refresh
        $redirectUrl = "payments.php?message=" . urlencode($message) . "&type=" . urlencode($alertType);
        if ($action === 'recordPurchase' || $action === 'addSupplier') {
            $redirectUrl .= "&tab=purchases";
        }
        header("Location: " . $redirectUrl);
        exit();
    }
    
    return ['message' => $_GET['message'] ?? null, 'alertType' => $_GET['type'] ?? null];
}

$alert = handleFormSubmission($conn);

// Get the currently selected customer or supplier from the URL
$selectedCustomerId = $_GET['customer_id'] ?? null;
$selectedSupplierId = $_GET['supplier_id'] ?? null;

// ====================================================================
// Data Retrieval for displaying details
// ====================================================================
$selectedCustomer = null;
if ($selectedCustomerId) {
    $stmt = $conn->prepare("SELECT * FROM customers WHERE customer_id = ?");
    $stmt->bind_param("i", $selectedCustomerId);
    $stmt->execute();
    $result = $stmt->get_result();
    $selectedCustomer = $result->fetch_assoc();
    $stmt->close();
}

$selectedSupplier = null;
if ($selectedSupplierId) {
    $stmt = $conn->prepare("SELECT * FROM suppliers WHERE supplier_id = ?");
    $stmt->bind_param("i", $selectedSupplierId);
    $stmt->execute();
    $result = $stmt->get_result();
    $selectedSupplier = $result->fetch_assoc();
    $stmt->close();

    // Calculate total owed to the selected supplier
    $totalOwed = 0;
    $stmt = $conn->prepare("SELECT SUM(amount) AS total_owed FROM transactions WHERE type = 'purchase' AND supplier_id = ?");
    $stmt->bind_param("i", $selectedSupplierId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    if ($row && $row['total_owed']) {
        $totalOwed = $row['total_owed'];
    }
    $stmt->close();
    $selectedSupplier['total_owed'] = $totalOwed;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payments & Purchases | IMS</title>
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
        
        /* Custom styles from previous version, merged here */
        .card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        .nav-pills .nav-link {
            border-radius: 50px;
            padding: 10px 25px;
            transition: all 0.3s ease;
        }
        .nav-pills .nav-link.active,
        .nav-pills .nav-link:hover {
            background-color: #4a90e2 !important;
            color: white !important;
        }
        .form-control, .form-select {
            border-radius: 8px;
        }
        .btn-primary {
            background-color: #4a90e2;
            border-color: #4a90e2;
            transition: background-color 0.3s ease;
        }
        .btn-primary:hover {
            background-color: #3d70b8;
            border-color: #3d70b8;
        }
        .table th, .table td {
            vertical-align: middle;
        }
        .table-striped > tbody > tr:nth-child(odd) > td, 
        .table-striped > tbody > tr:nth-child(odd) > th {
           background-color: #f8f9fa;
        }
    </style>
</head>
<body>

<div class="d-flex" id="wrapper">
    <!-- Sidebar -->
    <div class="border-end" id="sidebar-wrapper">
        <div class="sidebar-heading">
            <div class="d-flex align-items-center">
                <img src="https://placehold.co/40x40/7a63c9/FFFFFF?text=IMS" alt="Logo" class="rounded-circle">
                <span class="ms-3">IMS</span>
            </div>
            <button class="btn p-0" id="sidebarToggle"><i class="fas fa-angle-left"></i></button>
        </div>
        <div class="list-group list-group-flush mt-3">
            <a href="index.php" class="list-group-item list-group-item-action"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action active"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
            <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <!-- Page Content Wrapper -->
    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>

        <div class="container-fluid py-4" id="main-content">
            <!-- Main Content Area from previous code -->
            <h1 class="mt-4 mb-4">Financial Transactions</h1>

            <?php if ($alert['message']): ?>
                <div class="alert alert-<?php echo $alert['alertType']; ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($alert['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- Tab Navigation for Payments, Purchases, and History -->
            <ul class="nav nav-pills mb-4" id="transactionTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="payments-tab" data-bs-toggle="pill" data-bs-target="#payments" type="button" role="tab">
                        <i class="fas fa-dollar-sign me-2"></i> Payments
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="purchases-tab" data-bs-toggle="pill" data-bs-target="#purchases" type="button" role="tab">
                        <i class="fas fa-shopping-cart me-2"></i> Purchases
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="history-tab" data-bs-toggle="pill" data-bs-target="#history" type="button" role="tab">
                        <i class="fas fa-history me-2"></i> History
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Payments Section -->
                <div class="tab-pane fade show active" id="payments" role="tabpanel">
                    <div class="row">
                        <!-- Left Column: Selection and Details -->
                        <div class="col-md-5">
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white fw-bold">Select Customer</div>
                                <div class="card-body">
                                    <form id="customerSelectionForm" method="GET" action="payments.php">
                                        <div class="input-group">
                                            <select class="form-select" id="customerSelect" name="customer_id" onchange="this.form.submit()">
                                                <option value="" selected>Select a customer...</option>
                                                <?php
                                                $result = $conn->query("SELECT customer_id, name FROM customers ORDER BY name ASC");
                                                if ($result->num_rows > 0) {
                                                    while($row = $result->fetch_assoc()) {
                                                        $selected = ($selectedCustomerId == $row['customer_id']) ? 'selected' : '';
                                                        echo "<option value='{$row['customer_id']}' {$selected}>{$row['name']}</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            
                            <?php if ($selectedCustomer): ?>
                                <div class="card shadow-sm">
                                    <div class="card-header bg-white fw-bold">Customer Details</div>
                                    <div class="card-body">
                                        <h5 class="card-title text-primary"><?= htmlspecialchars($selectedCustomer['name']) ?></h5>
                                        <p class="mb-1"><i class="fas fa-phone me-2 text-muted"></i> Phone: <?= htmlspecialchars($selectedCustomer['phone'] ?? 'N/A') ?></p>
                                        <p class="mb-1"><i class="fas fa-envelope me-2 text-muted"></i> Email: <?= htmlspecialchars($selectedCustomer['email'] ?? 'N/A') ?></p>
                                        <p class="mb-1"><i class="fas fa-map-marker-alt me-2 text-muted"></i> Address: <?= htmlspecialchars($selectedCustomer['address'] ?? 'N/A') ?></p>
                                        <hr>
                                        <h4 class="mt-2 mb-0"><i class="fas fa-credit-card me-2 text-muted"></i> Credit Limit: <span class="text-success fw-bold">$<?= number_format($selectedCustomer['credit_limit'], 2) ?></span></h4>
                                        <h4 class="mt-2 mb-0"><i class="fas fa-wallet me-2 text-muted"></i> Current Due: <span class="text-danger fw-bold">$<?= number_format($selectedCustomer['current_credit_due'], 2) ?></span></h4>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Right Column: Payment Form -->
                        <div class="col-md-7">
                            <div class="card shadow-sm">
                                <div class="card-header bg-white fw-bold">Record a Payment</div>
                                <div class="card-body">
                                    <form id="paymentForm" method="POST" action="payments.php">
                                        <input type="hidden" name="action" value="recordPayment">
                                        <input type="hidden" name="customer_id" value="<?= htmlspecialchars($selectedCustomerId) ?>">
                                        <div class="mb-3">
                                            <label for="paymentAmount" class="form-label">Amount Paid</label>
                                            <input type="number" class="form-control" id="paymentAmount" name="amount" step="0.01" required>
                                        </div>
                                        <div class="mb-3">
                                            <label for="paymentMethod" class="form-label">Payment Method</label>
                                            <select class="form-select" id="paymentMethod" name="method" required>
                                                <option selected disabled>Select method...</option>
                                                <option value="cash">Cash</option>
                                                <option value="bank_transfer">Bank Transfer</option>
                                                <option value="card">Card</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label for="paymentRemarks" class="form-label">Remarks</label>
                                            <textarea class="form-control" id="paymentRemarks" name="remarks" rows="2"></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100" <?= $selectedCustomerId ? '' : 'disabled' ?>>
                                            <i class="fas fa-check-circle me-2"></i> Record Payment
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Purchases Section (Supplier) -->
                <div class="tab-pane fade" id="purchases" role="tabpanel">
                    <div class="row">
                        <!-- Left Column: Selection and Details -->
                        <div class="col-md-5">
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                                    Select Supplier
                                    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                                        <i class="fas fa-plus me-1"></i> Add New
                                    </button>
                                </div>
                                <div class="card-body">
                                    <form id="supplierSelectionForm" method="GET" action="payments.php">
                                        <div class="input-group">
                                            <select class="form-select" id="supplierSelect" name="supplier_id" onchange="this.form.submit()">
                                                <option value="" selected>Select a supplier...</option>
                                                <?php
                                                $result = $conn->query("SELECT supplier_id, name FROM suppliers ORDER BY name ASC");
                                                if ($result->num_rows > 0) {
                                                    while($row = $result->fetch_assoc()) {
                                                        $selected = ($selectedSupplierId == $row['supplier_id']) ? 'selected' : '';
                                                        echo "<option value='{$row['supplier_id']}' {$selected}>{$row['name']}</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        <input type="hidden" name="tab" value="purchases">
                                    </form>
                                </div>
                            </div>

                            <?php if ($selectedSupplier): ?>
                                <div class="card shadow-sm">
                                    <div class="card-header bg-white fw-bold">Supplier Details</div>
                                    <div class="card-body">
                                        <h5 class="card-title text-primary"><?= htmlspecialchars($selectedSupplier['name']) ?></h5>
                                        <p class="mb-1"><i class="fas fa-phone me-2 text-muted"></i> Phone: <?= htmlspecialchars($selectedSupplier['phone'] ?? 'N/A') ?></p>
                                        <p class="mb-1"><i class="fas fa-envelope me-2 text-muted"></i> Email: <?= htmlspecialchars($selectedSupplier['email'] ?? 'N/A') ?></p>
                                        <p class="mb-1"><i class="fas fa-map-marker-alt me-2 text-muted"></i> Address: <?= htmlspecialchars($selectedSupplier['address'] ?? 'N/A') ?></p>
                                        <hr>
                                        <h4 class="mt-2 mb-0"><i class="fas fa-wallet me-2 text-muted"></i> Total Owed: <span class="text-danger fw-bold">$<?= number_format($selectedSupplier['total_owed'], 2) ?></span></h4>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Right Column: Purchase Form -->
                        <div class="col-md-7">
                            <div class="card shadow-sm">
                                <div class="card-header bg-white fw-bold">Record a Purchase</div>
                                <div class="card-body">
                                    <form id="purchaseForm" method="POST" action="payments.php">
                                        <input type="hidden" name="action" value="recordPurchase">
                                        <input type="hidden" name="supplier_id" value="<?= htmlspecialchars($selectedSupplierId) ?>">
                                        <div class="mb-3">
                                            <label for="purchaseAmount" class="form-label">Amount Spent</label>
                                            <input type="number" class="form-control" id="purchaseAmount" name="amount" step="0.01" required>
                                        </div>
                                        <div class="mb-3">
                                            <label for="purchaseMethod" class="form-label">Payment Method</label>
                                            <select class="form-select" id="purchaseMethod" name="method" required>
                                                <option selected disabled>Select method...</option>
                                                <option value="cash">Cash</option>
                                                <option value="bank_transfer">Bank Transfer</option>
                                                <option value="card">Card</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label for="purchaseRemarks" class="form-label">Remarks</label>
                                            <textarea class="form-control" id="purchaseRemarks" name="remarks" rows="2"></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100" <?= $selectedSupplierId ? '' : 'disabled' ?>>
                                            <i class="fas fa-shopping-bag me-2"></i> Record Purchase
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- History Section -->
                <div class="tab-pane fade" id="history" role="tabpanel">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Transaction History</div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover mb-0" id="historyTable">
                                    <thead>
                                        <tr>
                                            <th scope="col">Date</th>
                                            <th scope="col">Type</th>
                                            <th scope="col">Partner</th>
                                            <th scope="col">Amount</th>
                                            <th scope="col">Method</th>
                                            <th scope="col" class="d-none d-md-table-cell">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        // Fetch all transactions, joining with customer and supplier tables to get names
                                        $query = "SELECT 
                                                    t.transaction_id,
                                                    t.type,
                                                    t.amount,
                                                    t.payment_method,
                                                    t.remarks,
                                                    t.transaction_date,
                                                    COALESCE(c.name, s.name) AS partner_name
                                                  FROM transactions t
                                                  LEFT JOIN customers c ON t.customer_id = c.customer_id
                                                  LEFT JOIN suppliers s ON t.supplier_id = s.supplier_id
                                                  ORDER BY t.transaction_date DESC";
                                        $result = $conn->query($query);
                                        
                                        if ($result->num_rows > 0) {
                                            while($row = $result->fetch_assoc()) {
                                                $badgeClass = ($row['type'] === 'payment') ? 'bg-success' : 'bg-primary';
                                                $amountClass = ($row['type'] === 'payment') ? 'text-success' : 'text-danger';
                                                echo "<tr>";
                                                echo "<td>" . date('Y-m-d H:i', strtotime($row['transaction_date'])) . "</td>";
                                                echo "<td><span class='badge {$badgeClass}'>" . htmlspecialchars($row['type']) . "</span></td>";
                                                echo "<td>" . htmlspecialchars($row['partner_name'] ?? 'N/A') . "</td>";
                                                echo "<td class='{$amountClass}'>$" . number_format($row['amount'], 2) . "</td>";
                                                echo "<td>" . htmlspecialchars($row['payment_method']) . "</td>";
                                                echo "<td class='d-none d-md-table-cell'>" . htmlspecialchars($row['remarks'] ?? 'N/A') . "</td>";
                                                echo "</tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='6' class='text-center text-muted'>No transactions found.</td></tr>";
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal for adding new supplier -->
<div class="modal fade" id="addSupplierModal" tabindex="-1" aria-labelledby="addSupplierModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addSupplierModalLabel">Add New Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addSupplierForm" method="POST" action="payments.php">
                <input type="hidden" name="action" value="addSupplier">
                <input type="hidden" name="tab" value="purchases">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="newSupplierName" class="form-label">Name</label>
                        <input type="text" class="form-control" id="newSupplierName" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="newSupplierPhone" class="form-label">Phone</label>
                        <input type="tel" class="form-control" id="newSupplierPhone" name="phone">
                    </div>
                    <div class="mb-3">
                        <label for="newSupplierEmail" class="form-label">Email</label>
                        <input type="email" class="form-control" id="newSupplierEmail" name="email">
                    </div>
                    <div class="mb-3">
                        <label for="newSupplierAddress" class="form-label">Address</label>
                        <textarea class="form-control" id="newSupplierAddress" name="address" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap JS and dependencies -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const wrapper = document.getElementById('wrapper');
        const sidebarToggle = document.getElementById('sidebarToggle');
        
        // Sidebar toggle functionality
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function() {
                wrapper.classList.toggle('toggled');
            });
        }
        
        // Keep the current tab active on page load after form submission
        const urlParams = new URLSearchParams(window.location.search);
        const tab = urlParams.get('tab');
        if (tab) {
            const triggerEl = document.querySelector(`#${tab}-tab`);
            if (triggerEl) {
                const pills = document.querySelectorAll('#transactionTabs .nav-link');
                pills.forEach(p => p.classList.remove('active'));
                const pane = document.querySelectorAll('.tab-pane');
                pane.forEach(p => p.classList.remove('active', 'show'));
                
                triggerEl.classList.add('active');
                const targetPaneId = triggerEl.getAttribute('data-bs-target');
                document.querySelector(targetPaneId).classList.add('active', 'show');
            }
        }
    });
</script>
</body>
</html>
