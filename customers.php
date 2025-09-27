<?php
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}
// --- 1. CONFIGURATION AND DATABASE CONNECTION (using mysqli) ---
// IMPORTANT: Replace these with your actual database credentials.
define('DB_HOST', 'localhost');
define('DB_NAME', 'wholesaler_ims');
define('DB_USER', 'root');
define('DB_PASS', '');

// Create a new mysqli connection
$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check for connection errors
if ($mysqli->connect_errno) {
    die("Database connection failed: " . $mysqli->connect_error);
}

// --- 2. PHP FUNCTIONS FOR DATABASE INTERACTION ---

/**
 * Handles adding and updating a customer.
 */
function handleCustomerForm($mysqli, $postData) {
    if (isset($postData['customer_id']) && !empty($postData['customer_id'])) {
        // Update existing customer
        $stmt = $mysqli->prepare("UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, credit_limit = ? WHERE customer_id = ?");
        $stmt->bind_param("ssssdi",
            $postData['name'],
            $postData['phone'],
            $postData['email'],
            $postData['address'],
            $postData['credit_limit'],
            $postData['customer_id']
        );
        $stmt->execute();
        echo "<script>alert('Customer updated successfully!');</script>";
    } else {
        // Add new customer
        $stmt = $mysqli->prepare("INSERT INTO customers (name, phone, email, address, credit_limit) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssd",
            $postData['name'],
            $postData['phone'],
            $postData['email'],
            $postData['address'],
            $postData['credit_limit']
        );
        $stmt->execute();
        echo "<script>alert('New customer added successfully!');</script>";
    }
    $stmt->close();
}

/**
 * Handles adding and updating a supplier.
 */
function handleSupplierForm($mysqli, $postData) {
    if (isset($postData['supplier_id']) && !empty($postData['supplier_id'])) {
        // Update existing supplier
        $stmt = $mysqli->prepare("UPDATE suppliers SET name = ?, phone = ?, email = ?, address = ? WHERE supplier_id = ?");
        $stmt->bind_param("ssssi",
            $postData['name'],
            $postData['phone'],
            $postData['email'],
            $postData['address'],
            $postData['supplier_id']
        );
        $stmt->execute();
        echo "<script>alert('Supplier updated successfully!');</script>";
    } else {
        // Add new supplier
        $stmt = $mysqli->prepare("INSERT INTO suppliers (name, phone, email, address) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss",
            $postData['name'],
            $postData['phone'],
            $postData['email'],
            $postData['address']
        );
        $stmt->execute();
        echo "<script>alert('New supplier added successfully!');</script>";
    }
    $stmt->close();
}
// Handle delete requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_customer_id'])) {
    $deleteId = intval($_POST['delete_customer_id']);
    $stmt = $mysqli->prepare("DELETE FROM customers WHERE customer_id = ?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();
    $stmt->close();
    echo "<script>alert('Customer deleted successfully!'); window.location.href='customers.php';</script>";
    exit;
}
/**
 * Fetches all customers with their total credit due.
 */
function getCustomersWithDue($mysqli) {
    $result = $mysqli->query("SELECT customer_id, name, current_credit_due FROM customers WHERE current_credit_due > 0 ORDER BY name ASC");
    return $result->fetch_all(MYSQLI_ASSOC);
}
// Handle supplier delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_supplier_id'])) {
    $deleteId = intval($_POST['delete_supplier_id']);
    $stmt = $mysqli->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();
    $stmt->close();
    echo "<script>alert('Supplier deleted successfully!'); window.location.href='customers.php';</script>";
    exit;
}

/**
 * Fetches all suppliers with total amount you owe them.
 */
function getSuppliersWithOwedMoney($mysqli) {
    $query = "SELECT s.supplier_id, s.name, SUM(CASE WHEN t.type = 'purchase' THEN t.amount ELSE -t.amount END) as amount_owed
              FROM suppliers s
              JOIN transactions t ON s.supplier_id = t.supplier_id
              GROUP BY s.supplier_id
              HAVING amount_owed > 0
              ORDER BY s.name ASC";
    $result = $mysqli->query($query);
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Fetches the due date for the latest invoice for a customer to check for overdue status.
 */
function getCustomerOverdueStatus($mysqli, $customerId) {
    $stmt = $mysqli->prepare("SELECT due_date FROM invoices WHERE customer_id = ? AND status = 'Due' ORDER BY due_date DESC LIMIT 1");
    $stmt->bind_param("i", $customerId);
    $stmt->execute();
    $result = $stmt->get_result();
    $invoice = $result->fetch_assoc();
    $stmt->close();

    if ($invoice && strtotime($invoice['due_date']) < time()) {
        return 'overdue';
    }
    return 'not_overdue';
}

/**
 * Fetches the transaction date for the latest purchase for a supplier to check for overdue status.
 */
function getSupplierOverdueStatus($mysqli, $supplierId) {
    $stmt = $mysqli->prepare("SELECT transaction_date FROM transactions WHERE supplier_id = ? AND type = 'purchase' ORDER BY transaction_date DESC LIMIT 1");
    $stmt->bind_param("i", $supplierId);
    $stmt->execute();
    $result = $stmt->get_result();
    $transaction = $result->fetch_assoc();
    $stmt->close();

    // A simplified check: assumes an overdue transaction if more than 30 days old.
    if ($transaction && (strtotime($transaction['transaction_date']) < (time() - 30 * 24 * 60 * 60))) {
        return 'overdue';
    }
    return 'not_overdue';
}


// --- 3. EXECUTION FLOW ---
// Handle form submissions first
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['form_type'])) {
        if ($_POST['form_type'] === 'customer') {
            handleCustomerForm($mysqli, $_POST);
        } elseif ($_POST['form_type'] === 'supplier') {
            handleSupplierForm($mysqli, $_POST);
        }
    }
}

// Fetch data for the lists
$customers = $mysqli->query("SELECT * FROM customers ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$suppliers = $mysqli->query("SELECT * FROM suppliers ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$customersWithDue = getCustomersWithDue($mysqli);
$suppliersWithOwed = getSuppliersWithOwedMoney($mysqli);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers & Suppliers</title>
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- Bootstrap-like CSS for d-flex and responsiveness -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        /* Provided CSS */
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
        /* Custom Styles for the content */
        .content-section {
            display: none;
            padding: 20px;
            background-color: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px var(--box-shadow);
        }
        .content-section.active {
            display: block;
        }
        .tab-buttons .btn {
            background-color: #f0f2f5;
            color: var(--text-color-dark);
            border-radius: 20px;
            margin-right: 10px;
            font-weight: 500;
        }
        .tab-buttons .btn.active {
            background-color: #4a90e2;
            color: white;
        }
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .table thead th {
            background-color: #f8f9fa;
        }
        .table tbody tr:hover {
            background-color: #f0f2f5;
        }
        .table th, .table td {
            vertical-align: middle;
        }
        .overdue-tag {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .not-overdue-tag {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .modal-content {
            border-radius: 12px;
        }
    </style>
</head>
<body>

<!-- Provided Header and Sidebar HTML -->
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
            <a href="index.php" class="list-group-item list-group-item-action"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action active"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
                        <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>
        <!-- End of Provided Header and Sidebar HTML -->

        <!-- Main Content for Customers and Suppliers -->
        <div class="container-fluid">
            <h1 class="mt-4 mb-4 text-primary">Customers & Suppliers Management</h1>

            <div class="tab-buttons mb-4">
                <button class="btn btn-secondary active" onclick="showSection('customers-section')">
                    <i class="fas fa-users me-2"></i> Customers
                </button>
                <button class="btn btn-secondary" onclick="showSection('suppliers-section')">
                    <i class="fas fa-truck-field me-2"></i> Suppliers
                </button>
                <button class="btn btn-secondary" onclick="showSection('outstanding-section')">
                    <i class="fas fa-dollar-sign me-2"></i> Outstanding Balances
                </button>
            </div>

            <!-- Customers Section -->
            <div id="customers-section" class="content-section active">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="text-secondary">Customer List</h2>
                    <button class="btn btn-primary" onclick="openFormModal('customer')">
                        <i class="fas fa-plus me-2"></i> Add New Customer
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Credit Limit</th>
                                <th>Current Due</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($customers)): ?>
                                <?php foreach ($customers as $customer): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($customer['name']) ?></td>
                                        <td><?= htmlspecialchars($customer['phone'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($customer['email'] ?? 'N/A') ?></td>
                                        <td>$<?= number_format($customer['credit_limit'], 2) ?></td>
                                        <td>$<?= number_format($customer['current_credit_due'], 2) ?></td>
                                        <td class="text-center">
    <button onclick='openFormModal("customer", <?= htmlspecialchars(json_encode($customer), ENT_QUOTES, 'UTF-8') ?>)' 
            class="btn btn-sm btn-info me-2">
        <i class="fas fa-edit"></i> Edit
    </button>

    <form method="POST" action="" style="display:inline;" 
          onsubmit="return confirm('Are you sure you want to delete this customer?');">
        <input type="hidden" name="delete_customer_id" value="<?= $customer['customer_id'] ?>">
        <button type="submit" class="btn btn-sm btn-danger">
            <i class="fas fa-trash"></i> Delete
        </button>
    </form>
</td>

                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted">No customers found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Suppliers Section -->
            <div id="suppliers-section" class="content-section">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="text-secondary">Supplier List</h2>
                    <button class="btn btn-primary" onclick="openFormModal('supplier')">
                        <i class="fas fa-plus me-2"></i> Add New Supplier
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Address</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($suppliers)): ?>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($supplier['name']) ?></td>
                                        <td><?= htmlspecialchars($supplier['phone'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($supplier['email'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($supplier['address'] ?? 'N/A') ?></td>
                                        <td class="text-center">
    <button onclick='openFormModal("supplier", <?= htmlspecialchars(json_encode($supplier), ENT_QUOTES, 'UTF-8') ?>)' 
            class="btn btn-sm btn-info me-2">
        <i class="fas fa-edit"></i> Edit
    </button>

    <form method="POST" action="" style="display:inline;" 
          onsubmit="return confirm('Are you sure you want to delete this supplier?');">
        <input type="hidden" name="delete_supplier_id" value="<?= $supplier['supplier_id'] ?>">
        <button type="submit" class="btn btn-sm btn-danger">
            <i class="fas fa-trash"></i> Delete
        </button>
    </form>
</td>

                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">No suppliers found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Outstanding Balances Section -->
            <div id="outstanding-section" class="content-section">
                <h2 class="text-secondary mb-4">Outstanding Balances</h2>
                <div class="row">
                    <!-- Customers with Credit Due -->
                    <div class="col-md-6 mb-4">
                        <div class="card p-4">
                            <h5 class="card-title"><i class="fas fa-users me-2"></i>Customers with Due Credit</h5>
                            <div class="list-group list-group-flush">
                                <?php if (!empty($customersWithDue)): ?>
                                    <?php foreach ($customersWithDue as $customer):
                                        $overdueStatus = getCustomerOverdueStatus($mysqli, $customer['customer_id']);
                                        $tagClass = ($overdueStatus === 'overdue') ? 'overdue-tag' : 'not-overdue-tag';
                                    ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-1"><?= htmlspecialchars($customer['name']) ?></h6>
                                                <small class="text-muted">Due: $<?= number_format($customer['current_credit_due'], 2) ?></small>
                                            </div>
                                            <span class="badge rounded-pill <?= $tagClass ?>"><?= ucfirst(str_replace('_', ' ', $overdueStatus)) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center text-muted py-3">No customers with outstanding balances.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Suppliers with Money Owed -->
                    <div class="col-md-6 mb-4">
                        <div class="card p-4">
                            <h5 class="card-title"><i class="fas fa-truck me-2"></i>Money Owed to Suppliers</h5>
                            <div class="list-group list-group-flush">
                                <?php if (!empty($suppliersWithOwed)): ?>
                                    <?php foreach ($suppliersWithOwed as $supplier):
                                        $overdueStatus = getSupplierOverdueStatus($mysqli, $supplier['supplier_id']);
                                        $tagClass = ($overdueStatus === 'overdue') ? 'overdue-tag' : 'not-overdue-tag';
                                    ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-1"><?= htmlspecialchars($supplier['name']) ?></h6>
                                                <small class="text-muted">Owed: $<?= number_format($supplier['amount_owed'], 2) ?></small>
                                            </div>
                                            <span class="badge rounded-pill <?= $tagClass ?>"><?= ucfirst(str_replace('_', ' ', $overdueStatus)) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center text-muted py-3">No money owed to suppliers.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Modal for Add/Edit Forms -->
<div class="modal fade" id="formModal" tabindex="-1" aria-labelledby="formModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="modal-form" method="POST" action="">
                <div class="modal-header">
                    <h5 class="modal-title" id="formModalLabel"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="form-type-input" name="form_type">
                    <input type="hidden" id="entity-id-input" name="">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone">
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                    </div>
                    <div class="mb-3" id="credit-limit-field" style="display:none;">
                        <label for="credit-limit" class="form-label">Credit Limit</label>
                        <input type="number" class="form-control" id="credit-limit" name="credit_limit" step="0.01" value="0.00">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap JS Bundle for modal functionality -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // --- JavaScript for UI Functionality ---

    // Sidebar toggle
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        document.getElementById('wrapper').classList.toggle('toggled');
    });

    // Tab switching logic
    function showSection(sectionId) {
        document.querySelectorAll('.content-section').forEach(section => {
            section.classList.remove('active');
        });
        document.getElementById(sectionId).classList.add('active');

        document.querySelectorAll('.tab-buttons .btn').forEach(btn => {
            btn.classList.remove('active');
        });
        document.querySelector(`.tab-buttons .btn[onclick*="${sectionId}"]`).classList.add('active');
    }

    // Modal for Add/Edit forms
    const formModal = new bootstrap.Modal(document.getElementById('formModal'));
    const modalTitle = document.getElementById('formModalLabel');
    const form = document.getElementById('modal-form');
    const entityIdInput = document.getElementById('entity-id-input');
    const creditLimitField = document.getElementById('credit-limit-field');

    function openFormModal(type, data = null) {
        document.getElementById('form-type-input').value = type;

        if (type === 'customer') {
            modalTitle.textContent = data ? 'Edit Customer' : 'Add New Customer';
            entityIdInput.name = 'customer_id';
            creditLimitField.style.display = 'block';
        } else {
            modalTitle.textContent = data ? 'Edit Supplier' : 'Add New Supplier';
            entityIdInput.name = 'supplier_id';
            creditLimitField.style.display = 'none';
        }

        if (data) {
            // Populate form for editing
            entityIdInput.value = data.customer_id || data.supplier_id;
            document.getElementById('name').value = data.name;
            document.getElementById('phone').value = data.phone || '';
            document.getElementById('email').value = data.email || '';
            document.getElementById('address').value = data.address || '';
            if (type === 'customer') {
                document.getElementById('credit-limit').value = data.credit_limit;
            }
        } else {
            // Clear form for adding
            form.reset();
            entityIdInput.value = '';
        }

        formModal.show();
    }

    // Set initial active section
    document.addEventListener('DOMContentLoaded', () => {
        showSection('customers-section');
    });
</script>

</body>
</html>
