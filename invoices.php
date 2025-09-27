<?php
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}
// Include the database connection file and other required files
include 'database.php';


// ====================================================================
// Handle AJAX requests
// ====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $response = ['success' => false, 'message' => ''];
    $action = $_POST['action'];

    try {
        switch ($action) {
            case 'createInvoice':
                // This is now handled on the client-side for immediate display.
                // It will be sent again to a separate 'saveInvoice' action.
                $response['success'] = true;
                $response['message'] = "Invoice generated successfully! Please save it.";
                break;

            case 'saveInvoice':
                $conn->begin_transaction();
                $customerId = $_POST['customer_id'] ?? null;
                $invoiceDate = $_POST['invoice_date'] ?? date('Y-m-d');
                $dueDate = $_POST['due_date'] ?? date('Y-m-d', strtotime('+30 days'));
                $amountPaid = $_POST['amount_paid'] ?? 0;
                $invoiceItemsJson = $_POST['invoice_items_data'] ?? '[]';
                $invoiceItems = json_decode($invoiceItemsJson, true);
                $totalAmount = 0;


                foreach ($invoiceItems as $item) {
                    $totalAmount += $item['total'];
                }

                if ($customerId && !empty($invoiceItems)) {
                    // 1. Generate a unique invoice number
                    $invoiceNumber = 'INV-' . time();
                    $status = ($totalAmount > $amountPaid) ? 'pending' : 'paid';

                    // 2. Insert the new invoice into the 'invoices' table
                    $stmt = $conn->prepare("INSERT INTO invoices (invoice_number, customer_id, invoice_date, due_date, total_amount, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sisdss", $invoiceNumber, $customerId, $invoiceDate, $dueDate, $totalAmount, $status);
                    $stmt->execute();
                    $invoiceId = $conn->insert_id;
                    $stmt->close();

                    // 3. Insert each item into the 'invoice_items' table
                    $stmt = $conn->prepare("INSERT INTO invoice_items (invoice_id, item_name, quantity, price_per_item, total) VALUES (?, ?, ?, ?, ?)");
                    foreach ($invoiceItems as $item) {
                        $stmt->bind_param("isidd", $invoiceId, $item['item_name'], $item['quantity'], $item['price_per_item'], $item['total']);
                        $stmt->execute();
                    }
                    $stmt->close();
                    
                    // --- START OF ITEM DEDUCTION LOGIC ---
                    // 4. Deduct the sold quantity from each item's stock
                    $stmt_deduct = $conn->prepare("UPDATE items SET stock_quantity = stock_quantity - ? WHERE name = ?");
                    foreach ($invoiceItems as $item) {
                        $quantityToDeduct = $item['quantity'];
                        $itemName = $item['item_name'];
                        
                        // Check if the item exists and has enough stock before deducting
                        $check_stmt = $conn->prepare("SELECT stock_quantity FROM items WHERE name = ?");
                        $check_stmt->bind_param("s", $itemName);
                        $check_stmt->execute();
                        $result = $check_stmt->get_result();
                        $itemData = $result->fetch_assoc();
                        $check_stmt->close();
                        
                        if ($itemData && $itemData['stock_quantity'] >= $quantityToDeduct) {
                            $stmt_deduct->bind_param("is", $quantityToDeduct, $itemName);
                            $stmt_deduct->execute();
                        } else {
                            // If stock is insufficient, throw an exception to trigger a rollback
                            throw new Exception("Insufficient stock for item: " . $itemName);
                        }
                    }
                    $stmt_deduct->close();
                    // --- END OF ITEM DEDUCTION LOGIC ---

                    // 5. Update the customer's credit due
                    $creditDueChange = $totalAmount - $amountPaid;
                    $stmt = $conn->prepare("UPDATE customers SET current_credit_due = current_credit_due + ? WHERE customer_id = ?");
                    $stmt->bind_param("di", $creditDueChange, $customerId);
                    $stmt->execute();
                    $stmt->close();

                    // 6. Record payment as a transaction
                    if ($amountPaid > 0) {
                        $stmt = $conn->prepare("INSERT INTO transactions (type, customer_id, amount, payment_method, remarks, transaction_date) VALUES (?, ?, ?, 'cash', 'Initial payment with invoice', NOW())");
                        $type = 'payment';
                        $stmt->bind_param("sid", $type, $customerId, $amountPaid);
                        $stmt->execute();
                        $stmt->close();
                    }

                    $conn->commit();
                    $response['success'] = true;
                    $response['message'] = "Invoice #{$invoiceNumber} created and saved successfully!";
                    $response['invoice_id'] = $invoiceId;
                    $response['invoice_number'] = $invoiceNumber;
                } else {
                    $response['message'] = "Customer and at least one item are required.";
                }
                break;
                
            case 'saveSettings':
                $companyName = $_POST['company_name'] ?? '';
                $companyAddress = $_POST['company_address'] ?? '';
                $logoUrl = $_POST['logo_url'] ?? '';
                $signatureText = $_POST['signature_text'] ?? '';
                
                $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM company_settings");
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stmt->close();

                if ($row['count'] > 0) {
                    $stmt = $conn->prepare("UPDATE company_settings SET company_name=?, company_address=?, logo_url=?, signature_text=? WHERE setting_id = 1");
                    $stmt->bind_param("ssss", $companyName, $companyAddress, $logoUrl, $signatureText);
                } else {
                    $stmt = $conn->prepare("INSERT INTO company_settings (company_name, company_address, logo_url, signature_text) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("ssss", $companyName, $companyAddress, $logoUrl, $signatureText);
                }
                $stmt->execute();
                $stmt->close();

                $response['success'] = true;
                $response['message'] = "Invoice settings saved successfully!";
                break;

            case 'getInvoiceDetails':
                $invoiceId = $_POST['invoice_id'] ?? null;
                if ($invoiceId) {
                    $stmt = $conn->prepare("SELECT i.*, c.name AS customer_name, c.address AS customer_address FROM invoices i JOIN customers c ON i.customer_id = c.customer_id WHERE i.invoice_id = ?");
                    $stmt->bind_param("i", $invoiceId);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $invoice = $result->fetch_assoc();
                    $stmt->close();

                    if ($invoice) {
                        $stmt = $conn->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
                        $stmt->bind_param("i", $invoiceId);
                        $stmt->execute();
                        $invoiceItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                        $stmt->close();
                        $invoice['items'] = $invoiceItems;

                        $stmt = $conn->prepare("SELECT SUM(amount) AS amount_paid FROM transactions WHERE customer_id = ? AND type = 'payment' AND transaction_date BETWEEN ? AND ?");
                        $stmt->bind_param("iss", $invoice['customer_id'], $invoice['invoice_date'], $invoice['due_date']);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();
                        $amountPaid = $row['amount_paid'] ?? 0;
                        $invoice['amount_paid'] = $amountPaid;
                        $stmt->close();
                        
                        $invoice['remaining_credit'] = $invoice['total_amount'] - $invoice['amount_paid'];

                        $response['success'] = true;
                        $response['invoice'] = $invoice;
                    } else {
                        $response['message'] = "Invoice not found.";
                    }
                } else {
                    $response['message'] = "Invalid invoice ID.";
                }
                break;
        }
    } catch (Exception $e) {
        if ($action === 'saveInvoice') {
            $conn->rollback();
        }
        $response['message'] = "Server-side error: " . $e->getMessage();
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}

// ====================================================================
// Data Retrieval for displaying the page (GET requests)
// ====================================================================
$alert = ['message' => $_GET['message'] ?? null, 'alertType' => $_GET['type'] ?? null];
$customers = $conn->query("SELECT customer_id, name, address, phone FROM customers ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$items = $conn->query("SELECT item_id, name, price, stock_quantity FROM items ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$invoices = $conn->query("SELECT i.invoice_id, i.invoice_number, i.invoice_date, i.total_amount, i.status, c.name AS customer_name FROM invoices i JOIN customers c ON i.customer_id = c.customer_id ORDER BY i.invoice_date DESC")->fetch_all(MYSQLI_ASSOC);
$companySettings = $conn->query("SELECT * FROM company_settings LIMIT 1")->fetch_assoc();
if (!$companySettings) {
    $companySettings = [
        'company_name' => 'Your Company Name',
        'company_address' => 'Your Company Address',
        'logo_url' => 'https://placehold.co/80x80/000000/FFFFFF?text=Logo',
        'signature_text' => 'Authorized Signature'
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoices | Wholesaler IMS</title>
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
        
        /* Custom styles for content cards */
        .card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        .btn-primary, .btn-success {
            background-color: #4a90e2;
            border-color: #4a90e2;
            transition: background-color 0.3s ease;
        }
        .btn-primary:hover, .btn-success:hover {
            background-color: #3d70b8;
            border-color: #3d70b8;
        }
        .table th, .table td {
            vertical-align: middle;
        }
        
        .invoice-card {
            max-width: 800px;
            margin: auto;
        }
        
        #item-list .form-select, #item-list .form-control {
            border-radius: 8px;
        }
        
        /* Searchable dropdown styling */
        .select-wrapper { position: relative; }
        .select-wrapper .form-control { border-radius: 8px; }
        .select-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background-color: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .select-results-item {
            padding: 10px;
            cursor: pointer;
        }
        .select-results-item:hover {
            background-color: #f8f9fa;
        }

        /* Styling for the generated invoice card */
        .generated-invoice {
            border: 1px solid #ddd;
            background-color: #fff;
            padding: 2.5rem;
            max-width: 800px;
            margin: 2rem auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        .generated-invoice .invoice-header {
            border-bottom: 2px solid #333;
            padding-bottom: 1rem;
            margin-bottom: 1rem;
        }
        .generated-invoice .invoice-header h2 {
            font-weight: 700;
            color: #333;
        }
        .generated-invoice .invoice-logo {
            max-width: 150px;
            height: auto;
        }
        .generated-invoice .invoice-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1.5rem;
        }
        .generated-invoice .invoice-details p {
            margin-bottom: 0.2rem;
            line-height: 1.2;
        }
        .generated-invoice .invoice-table th, .generated-invoice .invoice-table td {
            padding: 0.75rem;
        }
        .generated-invoice .invoice-table thead th {
            background-color: #000;
        }
        .generated-invoice .total-row {
            font-size: 1.2rem;
            font-weight: 700;
        }
        .generated-invoice .signature-block {
            margin-top: 3rem;
            text-align: right;
            border-top: 1px dashed #ccc;
            padding-top: 1rem;
        }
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
            <a href="index.php" class="list-group-item list-group-item-action"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action active"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
                        <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>
        
        <div class="container-fluid p-4">
            <h1 class="mt-4 mb-4">Invoice Management</h1>

            <div id="alert-container">
                <?php if ($alert['message']): ?>
                    <div class="alert alert-<?php echo $alert['alertType']; ?> alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($alert['message']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
            </div>

            <ul class="nav nav-pills mb-4" id="invoiceTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="sell-tab" data-bs-toggle="pill" data-bs-target="#sell" type="button" role="tab">
                        <i class="fas fa-file-invoice-dollar me-2"></i> Sell
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="settings-tab" data-bs-toggle="pill" data-bs-target="#invoice-settings" type="button" role="tab">
                        <i class="fas fa-cog me-2"></i> Invoice Settings
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="history-tab" data-bs-toggle="pill" data-bs-target="#invoice-history" type="button" role="tab">
                        <i class="fas fa-history me-2"></i> Invoice History
                    </button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="sell" role="tabpanel">
                    <div class="card shadow-sm mb-4" id="createInvoiceCard">
                        <div class="card-header bg-white fw-bold">Create New Invoice</div>
                        <div class="card-body">
                            <form id="mainInvoiceForm" action="invoices.php" method="POST">
                                <input type="hidden" name="action" value="createInvoice">
                                <input type="hidden" name="invoice_items_data" id="invoiceItemsData">
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label for="customerId" class="form-label">Customer</label>
                                        <select class="form-select" id="customerId" name="customer_id" required>
                                            <option value="" selected disabled>Select a customer...</option>
                                            <?php foreach ($customers as $customer): ?>
                                                <option 
                                                    value="<?= htmlspecialchars($customer['customer_id']) ?>" 
                                                    data-address="<?= htmlspecialchars($customer['address']) ?>"
                                                    data-phone="<?= htmlspecialchars($customer['phone']) ?>">
                                                    <?= htmlspecialchars($customer['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="invoiceDate" class="form-label">Invoice Date</label>
                                        <input type="date" class="form-control" id="invoiceDate" name="invoice_date" value="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="dueDate" class="form-label">Due Date (Optional)</label>
                                        <input type="date" class="form-control" id="dueDate" name="due_date">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="amountPaid" class="form-label">Amount Paid</label>
                                    <input type="number" class="form-control" id="amountPaid" name="amount_paid" step="0.01" value="0">
                                </div>

                                <h5 class="mb-3">Add Items</h5>
                                <div id="itemEntryForm" class="row g-3 align-items-end mb-3">
                                    <div class="col-md-5">
                                        <label for="itemName" class="form-label">Item Name</label>
                                        <div class="select-wrapper">
                                            <input type="text" class="form-control" id="itemName" placeholder="Search for an item..." autocomplete="off">
                                            <div id="item-results" class="select-results d-none"></div>
                                        </div>
                                        <input type="hidden" id="itemId">
                                    </div>
                                    <div class="col-md-2">
                                        <label for="quantity" class="form-label">Quantity</label>
                                        <input type="number" class="form-control" id="quantity" value="1" min="1" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="pricePerItem" class="form-label">Price per Item</label>
                                        <input type="number" class="form-control" id="pricePerItem" step="0.01">
                                    </div>
                                    <div class="col-md-2">
                                        <button type="button" class="btn btn-success w-100" id="addItemBtn">
                                            <i class="fas fa-plus me-1"></i> Add
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive mb-4">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Item Name</th>
                                                <th>Quantity</th>
                                                <th>Price per Item</th>
                                                <th>Total</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody id="invoiceItemsTableBody"></tbody>
                                        <tfoot>
                                            <tr>
                                                <td colspan="3" class="text-end fw-bold">Total:</td>
                                                <td class="fw-bold" id="invoiceItemsTotal">0.00</td>
                                                <td></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary" id="generateInvoiceBtn">
                                        <i class="fas fa-check-circle me-2"></i> Generate Invoice
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div id="invoiceOutput" class="d-none">
                        <div class="generated-invoice" id="invoiceCard">
                            <div class="invoice-header d-flex justify-content-between align-items-center mb-4">
                                <div class="company-info">
                                    <h2 class="fw-bold text-uppercase" id="invoiceCompanyName"></h2>
                                    <p class="mb-0 text-muted" id="invoiceCompanyAddress"></p>
                                </div>
                                <div class="company-logo">
                                    <img src="" alt="Company Logo" class="img-fluid invoice-logo" id="invoiceCompanyLogo">
                                </div>
                            </div>
                            
                            <div class="invoice-details">
                                <div class="bill-to-info">
                                    <h6 class="text-uppercase fw-bold mb-1">BILL TO:</h6>
                                    <p class="mb-0" id="invoiceCustomerName"></p>
                                    <p class="mb-0 text-muted" id="invoiceCustomerAddress"></p>
                                    <p class="mb-0 text-muted" id="invoiceCustomerPhone"></p>
                                </div>
                                <div class="invoice-meta text-end">
                                    <p class="mb-0"><strong>Invoice No:</strong> <span id="invoiceNumber"></span></p>
                                    <p class="mb-0"><strong>Date:</strong> <span id="invoiceCardDate"></span></p>
                                    <p class="mb-0"><strong>Due Date:</strong> <span id="invoiceDueDate"></span></p>
                                </div>
                            </div>

                            <div class="table-responsive mb-4">
                                <table class="table table-bordered table-striped mb-0 invoice-table">
                                    <thead>
                                        <tr class="table-dark">
                                            <th>Item-Name</th>
                                            <th class="text-end">Quantity</th>
                                            <th class="text-end">Unit Price ($)</th>
                                            <th class="text-end">Total Amount ($)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="invoiceGeneratedTableBody"></tbody>
                                </table>
                            </div>
                            
                            <div class="d-flex justify-content-end mb-4">
                                <div class="col-md-4">
                                    <div class="card p-3 bg-light">
                                        <div class="d-flex justify-content-between">
                                            <span>Subtotal:</span>
                                            <span id="invoiceTotalDue"></span>
                                        </div>
                                        <div class="d-flex justify-content-between mt-2">
                                            <span>Amount Paid:</span>
                                            <span class="text-success" id="invoiceAmountPaid">$0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between fw-bold fs-5 mt-2 pt-2 border-top">
                                            <span>Balance Due:</span>
                                            <span class="text-danger" id="invoiceBalanceDue"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="signature-block text-end">
                                <p class="mb-0 fst-italic text-muted" id="invoiceSignatureText"></p>
                                <p class="mb-0 fw-bold border-top border-dark d-inline-block mt-2 pt-2 px-4">Authorized Signature</p>
                            </div>
                        </div>

                        <div class="d-flex justify-content-center gap-2 mt-4">
                            <button class="btn btn-success" id="saveInvoiceBtn"><i class="fas fa-save me-2"></i> Save to Database</button>
                            <button class="btn btn-primary" id="downloadInvoiceBtn"><i class="fas fa-download me-2"></i> Download PDF</button>
                            <button class="btn btn-outline-secondary" id="printInvoiceBtn"><i class="fas fa-print me-2"></i> Print</button>
                            <button class="btn btn-info text-white" id="shareInvoiceBtn"><i class="fas fa-share-alt me-2"></i> Share</button>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="invoice-settings" role="tabpanel">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Invoice Settings</div>
                        <div class="card-body">
                            <form id="invoiceSettingsForm" action="invoices.php" method="POST">
                                <input type="hidden" name="action" value="saveSettings">
                                <div class="mb-3">
                                    <label for="companyName" class="form-label">Company Name</label>
                                    <input type="text" class="form-control" id="companyName" name="company_name" value="<?= htmlspecialchars($companySettings['company_name']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="companyAddress" class="form-label">Company Address</label>
                                    <input type="text" class="form-control" id="companyAddress" name="company_address" value="<?= htmlspecialchars($companySettings['company_address']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="companyLogo" class="form-label">Company Logo URL</label>
                                    <input type="text" class="form-control" id="companyLogo" name="logo_url" value="<?= htmlspecialchars($companySettings['logo_url']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="companySignature" class="form-label">Signature (text)</label>
                                    <input type="text" class="form-control" id="companySignature" name="signature_text" value="<?= htmlspecialchars($companySettings['signature_text']) ?>">
                                </div>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i> Save Settings</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="invoice-history" role="tabpanel">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Invoice History</div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Invoice #</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Total Amount</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($invoices)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center text-muted">No invoices found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($invoices as $invoice): ?>
                                                <tr data-invoice-id="<?= $invoice['invoice_id'] ?>">
                                                    <td><?= htmlspecialchars($invoice['invoice_number']) ?></td>
                                                    <td><?= htmlspecialchars($invoice['customer_name']) ?></td>
                                                    <td><?= htmlspecialchars($invoice['invoice_date']) ?></td>
                                                    <td>$<?= number_format($invoice['total_amount'], 2) ?></td>
                                                    <td>
                                                        <span class="badge bg-<?= $invoice['status'] == 'paid' ? 'success' : 'warning' ?>">
                                                            <?= ucfirst(htmlspecialchars($invoice['status'])) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <button type="button" class="btn btn-info btn-sm view-invoice-btn" data-invoice-id="<?= $invoice['invoice_id'] ?>">
                                                            <i class="fas fa-eye"></i> View
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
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

<div class="modal fade" id="invoiceViewModal" tabindex="-1" aria-labelledby="invoiceViewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="invoiceViewModalLabel">Invoice Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="generated-invoice" id="modalInvoiceCard">
                    <div class="invoice-header d-flex justify-content-between align-items-center mb-4">
                        <div class="company-info">
                            <h2 class="fw-bold text-uppercase" id="modalInvoiceCompanyName"></h2>
                            <p class="mb-0 text-muted" id="modalInvoiceCompanyAddress"></p>
                        </div>
                        <div class="company-logo">
                            <img src="" alt="Company Logo" class="img-fluid invoice-logo" id="modalInvoiceCompanyLogo">
                        </div>
                    </div>
                    
                    <div class="invoice-details">
                        <div class="bill-to-info">
                            <h6 class="text-uppercase fw-bold mb-1">BILL TO:</h6>
                            <p class="mb-0" id="modalInvoiceCustomerName"></p>
                            <p class="mb-0 text-muted" id="modalInvoiceCustomerAddress"></p>
                            <p class="mb-0 text-muted" id="modalInvoiceCustomerPhone"></p>
                        </div>
                        <div class="invoice-meta text-end">
                            <p class="mb-0"><strong>Invoice No:</strong> <span id="modalInvoiceNumber"></span></p>
                            <p class="mb-0"><strong>Date:</strong> <span id="modalInvoiceCardDate"></span></p>
                            <p class="mb-0"><strong>Due Date:</strong> <span id="modalInvoiceDueDate"></span></p>
                        </div>
                    </div>

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-striped mb-0 invoice-table">
                            <thead>
                                <tr class="table-dark">
                                    <th>Description</th>
                                    <th class="text-end">Quantity</th>
                                    <th class="text-end">Unit Price ($)</th>
                                    <th class="text-end">Total Amount ($)</th>
                                </tr>
                            </thead>
                            <tbody id="modalInvoiceGeneratedTableBody"></tbody>
                        </table>
                    </div>
                    
                    <div class="d-flex justify-content-end mb-4">
                        <div class="col-md-4">
                            <div class="card p-3 bg-light">
                                <div class="d-flex justify-content-between">
                                    <span>Subtotal:</span>
                                    <span id="modalInvoiceTotalDue"></span>
                                </div>
                                <div class="d-flex justify-content-between mt-2">
                                    <span>Amount Paid:</span>
                                    <span class="text-success" id="modalInvoiceAmountPaid">$0.00</span>
                                </div>
                                <div class="d-flex justify-content-between fw-bold fs-5 mt-2 pt-2 border-top">
                                    <span>Balance Due:</span>
                                    <span class="text-danger" id="modalInvoiceBalanceDue"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="signature-block text-end">
                        <p class="mb-0 fst-italic text-muted" id="modalInvoiceSignatureText"></p>
                        <p class="mb-0 fw-bold border-top border-dark d-inline-block mt-2 pt-2 px-4">Authorized Signature</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const sidebarToggle = document.getElementById('sidebarToggle');
        const wrapper = document.getElementById('wrapper');
        const mainInvoiceForm = document.getElementById('mainInvoiceForm');
        const addItemBtn = document.getElementById('addItemBtn');
        const invoiceItemsTableBody = document.getElementById('invoiceItemsTableBody');
        const invoiceItemsTotal = document.getElementById('invoiceItemsTotal');
        const invoiceOutput = document.getElementById('invoiceOutput');
        const invoiceFormCard = document.getElementById('createInvoiceCard');
        const saveInvoiceBtn = document.getElementById('saveInvoiceBtn');
        const historyTabs = document.getElementById('history-tab');
        const invoiceViewModal = new bootstrap.Modal(document.getElementById('invoiceViewModal'));

        let itemsData = [];
        const allItems = <?= json_encode($items) ?>;
        
        // Populate and filter item search results
        const itemNameInput = document.getElementById('itemName');
        const itemResultsDiv = document.getElementById('item-results');
        itemNameInput.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            itemResultsDiv.innerHTML = '';
            if (query.length > 0) {
                const filteredItems = allItems.filter(item => item.name.toLowerCase().includes(query));
                if (filteredItems.length > 0) {
                    filteredItems.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'select-results-item';
                        div.textContent = item.name;
                        div.dataset.itemId = item.item_id;
                        div.dataset.price = item.price;
                        div.addEventListener('click', function() {
                            document.getElementById('itemName').value = item.name;
                            document.getElementById('itemId').value = item.item_id;
                            document.getElementById('pricePerItem').value = item.price;
                            itemResultsDiv.classList.add('d-none');
                        });
                        itemResultsDiv.appendChild(div);
                    });
                    itemResultsDiv.classList.remove('d-none');
                } else {
                    itemResultsDiv.classList.add('d-none');
                }
            } else {
                itemResultsDiv.classList.add('d-none');
            }
        });

        // Close results if clicking outside
        document.addEventListener('click', function(e) {
            if (!itemNameInput.parentNode.contains(e.target)) {
                itemResultsDiv.classList.add('d-none');
            }
        });

        function formatCurrency(amount) {
            return '$' + parseFloat(amount).toFixed(2);
        }

        function calculateTotals() {
            let total = 0;
            itemsData.forEach(item => {
                total += item.total;
            });
            invoiceItemsTotal.textContent = formatCurrency(total);
        }

        function renderItemsTable() {
            invoiceItemsTableBody.innerHTML = '';
            itemsData.forEach((item, index) => {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${item.item_name}</td>
                    <td>${item.quantity}</td>
                    <td>${formatCurrency(item.price_per_item)}</td>
                    <td>${formatCurrency(item.total)}</td>
                    <td>
                        <button type="button" class="btn btn-danger btn-sm remove-item-btn" data-index="${index}">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                `;
                invoiceItemsTableBody.appendChild(row);
            });
            calculateTotals();
        }

        addItemBtn.addEventListener('click', function() {
            const itemName = document.getElementById('itemName').value.trim();
            const quantity = parseFloat(document.getElementById('quantity').value);
            const pricePerItem = parseFloat(document.getElementById('pricePerItem').value);

            if (itemName && !isNaN(quantity) && quantity > 0 && !isNaN(pricePerItem) && pricePerItem > 0) {
                const total = quantity * pricePerItem;
                itemsData.push({
                    item_name: itemName,
                    quantity: quantity,
                    price_per_item: pricePerItem,
                    total: total
                });

                renderItemsTable();
                
                // Clear the form
                document.getElementById('itemName').value = '';
                document.getElementById('quantity').value = '1';
                document.getElementById('pricePerItem').value = '';
                document.getElementById('itemId').value = '';
            } else {
                alert('Please fill out all item details correctly.');
            }
        });

        invoiceItemsTableBody.addEventListener('click', function(e) {
            if (e.target.closest('.remove-item-btn')) {
                const index = e.target.closest('.remove-item-btn').dataset.index;
                itemsData.splice(index, 1);
                renderItemsTable();
            }
        });

        mainInvoiceForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (itemsData.length === 0) {
                alert('Please add at least one item to the invoice.');
                return;
            }

            const customerId = document.getElementById('customerId').value;
            if (!customerId) {
                alert('Please select a customer.');
                return;
            }

            // Populate the invoice output card with the data
            const customerSelect = document.getElementById('customerId');
            const selectedCustomerOption = customerSelect.options[customerSelect.selectedIndex];

            const customerName = selectedCustomerOption.textContent.trim();
            const customerAddress = selectedCustomerOption.dataset.address;
            const customerPhone = selectedCustomerOption.dataset.phone;
            const invoiceDate = document.getElementById('invoiceDate').value;
            const dueDate = document.getElementById('dueDate').value;
            const amountPaid = parseFloat(document.getElementById('amountPaid').value) || 0;
            const totalAmount = itemsData.reduce((sum, item) => sum + item.total, 0);
            const balanceDue = totalAmount - amountPaid;

            // Generate a temporary invoice number
            const tempInvoiceNumber = 'TEMP-' + Date.now();
            
            document.getElementById('invoiceCompanyName').textContent = '<?= htmlspecialchars($companySettings['company_name']) ?>';
            document.getElementById('invoiceCompanyAddress').textContent = '<?= htmlspecialchars($companySettings['company_address']) ?>';
            document.getElementById('invoiceCompanyLogo').src = '<?= htmlspecialchars($companySettings['logo_url']) ?>';
            document.getElementById('invoiceCustomerName').textContent = customerName;
            document.getElementById('invoiceCustomerAddress').textContent = customerAddress;
            document.getElementById('invoiceCustomerPhone').textContent = customerPhone;
            document.getElementById('invoiceNumber').textContent = tempInvoiceNumber;
            document.getElementById('invoiceCardDate').textContent = invoiceDate;
            document.getElementById('invoiceDueDate').textContent = dueDate || 'N/A';
            document.getElementById('invoiceTotalDue').textContent = formatCurrency(totalAmount);
            document.getElementById('invoiceAmountPaid').textContent = formatCurrency(amountPaid);
            document.getElementById('invoiceBalanceDue').textContent = formatCurrency(balanceDue);
            document.getElementById('invoiceSignatureText').textContent = '<?= htmlspecialchars($companySettings['signature_text']) ?>';

            const invoiceGeneratedTableBody = document.getElementById('invoiceGeneratedTableBody');
            invoiceGeneratedTableBody.innerHTML = '';
            itemsData.forEach(item => {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${item.item_name}</td>
                    <td class="text-end">${item.quantity}</td>
                    <td class="text-end">${formatCurrency(item.price_per_item)}</td>
                    <td class="text-end">${formatCurrency(item.total)}</td>
                `;
                invoiceGeneratedTableBody.appendChild(row);
            });

            // Hide the form and show the generated invoice
            invoiceFormCard.classList.add('d-none');
            invoiceOutput.classList.remove('d-none');
        });

        // Handle the save button click
        saveInvoiceBtn.addEventListener('click', function() {
            // Re-use the existing form data
            const formData = new FormData(mainInvoiceForm);
            formData.set('action', 'saveInvoice'); // Change action to save
            formData.set('invoice_items_data', JSON.stringify(itemsData));

            fetch('invoices.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.href = `invoices.php?message=${encodeURIComponent(data.message)}&type=success&invoice_id=${data.invoice_id}`;
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An unexpected error occurred.');
            });
        });

        // Function to populate and show the modal
        function populateInvoiceModal(invoice) {
            document.getElementById('modalInvoiceCompanyName').textContent = '<?= htmlspecialchars($companySettings['company_name']) ?>';
            document.getElementById('modalInvoiceCompanyAddress').textContent = '<?= htmlspecialchars($companySettings['company_address']) ?>';
            document.getElementById('modalInvoiceCompanyLogo').src = '<?= htmlspecialchars($companySettings['logo_url']) ?>';
            document.getElementById('modalInvoiceCustomerName').textContent = invoice.customer_name;
            document.getElementById('modalInvoiceCustomerAddress').textContent = invoice.customer_address;
            document.getElementById('modalInvoiceCustomerPhone').textContent = invoice.phone_number || 'N/A'; // Assuming you added phone_number to the query
            document.getElementById('modalInvoiceNumber').textContent = invoice.invoice_number;
            document.getElementById('modalInvoiceCardDate').textContent = invoice.invoice_date;
            document.getElementById('modalInvoiceDueDate').textContent = invoice.due_date || 'N/A';
            document.getElementById('modalInvoiceTotalDue').textContent = formatCurrency(invoice.total_amount);
            document.getElementById('modalInvoiceAmountPaid').textContent = formatCurrency(invoice.amount_paid);
            document.getElementById('modalInvoiceBalanceDue').textContent = formatCurrency(invoice.remaining_credit);
            document.getElementById('modalInvoiceSignatureText').textContent = '<?= htmlspecialchars($companySettings['signature_text']) ?>';

            const modalTableBody = document.getElementById('modalInvoiceGeneratedTableBody');
            modalTableBody.innerHTML = '';
            invoice.items.forEach(item => {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${item.item_name}</td>
                    <td class="text-end">${item.quantity}</td>
                    <td class="text-end">${formatCurrency(item.price_per_item)}</td>
                    <td class="text-end">${formatCurrency(item.total)}</td>
                `;
                modalTableBody.appendChild(row);
            });

            invoiceViewModal.show();
        }

        // Add click event listener to all "View" buttons in the history table
        const viewButtons = document.querySelectorAll('.view-invoice-btn');
        viewButtons.forEach(button => {
            button.addEventListener('click', function() {
                const invoiceId = this.dataset.invoiceId;
                fetch('invoices.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=getInvoiceDetails&invoice_id=${invoiceId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        populateInvoiceModal(data.invoice);
                    } else {
                        alert('Error fetching invoice details: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An unexpected error occurred while fetching invoice details.');
                });
            });
        });

        // PDF Generation and Print
        window.jsPDF = window.jspdf.jsPDF;
        document.getElementById('downloadInvoiceBtn').addEventListener('click', function() {
            const invoiceCard = document.getElementById('invoiceCard');
            html2canvas(invoiceCard).then(canvas => {
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF('p', 'mm', 'a4');
                const imgProps = pdf.getImageProperties(imgData);
                const pdfWidth = pdf.internal.pageSize.getWidth();
                const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
                pdf.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
                pdf.save('invoice.pdf');
            });
        });

        document.getElementById('printInvoiceBtn').addEventListener('click', function() {
            const invoiceCard = document.getElementById('invoiceCard');
            const printContent = invoiceCard.innerHTML;
            const originalContent = document.body.innerHTML;
            document.body.innerHTML = printContent;
            window.print();
            document.body.innerHTML = originalContent;
            window.location.reload(); // Reload the page to restore functionality
        });

        // Sidebar toggle
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            wrapper.classList.toggle('toggled');
        });
    });
</script>
</body>
</html>