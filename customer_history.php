<?php
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

define('DB_HOST', 'localhost');
define('DB_NAME', 'wholesaler_ims');
define('DB_USER', 'root');
define('DB_PASS', '');

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_errno) {
    die("Database connection failed: " . $mysqli->connect_error);
}

// ==========================================================
// 1. AJAX HANDLER FOR FETCHING INVOICE DETAILS
// ==========================================================
if (isset($_GET['action']) && $_GET['action'] === 'fetch_invoice' && isset($_GET['invoice_id'])) {
    header('Content-Type: text/html; charset=utf-8');

    $invoice_id = intval($_GET['invoice_id']);

    // Fetch Invoice Details
    $stmt = $mysqli->prepare("SELECT i.*, c.name AS customer_name, c.address AS customer_address 
                             FROM invoices i 
                             JOIN customers c ON i.customer_id = c.customer_id 
                             WHERE i.invoice_id = ?");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $invoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$invoice) {
        echo "<p class='text-danger'>Invoice not found.</p>";
        exit;
    }

    // Fetch Company Settings
    $company_settings = $mysqli->query("SELECT company_name, company_address, logo_url FROM company_settings LIMIT 1")->fetch_assoc();
    $company_name = htmlspecialchars($company_settings ? $company_settings['company_name'] : 'YOUR COMPANY NAME');
    $company_address = nl2br(htmlspecialchars($company_settings ? $company_settings['company_address'] : 'Your Company Address'));
    $logo_url = htmlspecialchars($company_settings ? $company_settings['logo_url'] : '');

    // Fetch Invoice Items
    $stmt_items = $mysqli->prepare("SELECT item_name, quantity, price_per_item, total FROM invoice_items WHERE invoice_id = ?");
    $stmt_items->bind_param("i", $invoice_id);
    $stmt_items->execute();
    $invoice_items = $stmt_items->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_items->close();

    // Calculate Amount Paid (Simplified: Setting to 0.00 as we cannot accurately track payments per invoice without a linking table)
    // A true system would link transactions to invoices. We will follow the screenshot format.
    $amount_paid = 0.00;
    $total_amount = floatval($invoice['total_amount']);
    $balance_due = $total_amount - $amount_paid;

    // Output the HTML content for the modal body
    ?>
    <div class="invoice-box">
        <table cellpadding="0" cellspacing="0">
            <tr class="top">
                <td colspan="4">
                    <table>
                        <tr>
                            <td class="title">
                                <h2><?= $company_name ?></h2>
                                <p><?= $company_address ?></p>
                            </td>
                            <td style="text-align: right;">
                                <?php if (!empty($logo_url)): ?>
                                    <img src="<?= $logo_url ?>" style="width:100%; max-width:150px;">
                                <?php else: ?>
                                    <strong>Logo</strong>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr class="information">
                <td colspan="4">
                    <table>
                        <tr>
                            <td>
                                <strong>BILL TO:</strong><br>
                                <?= htmlspecialchars($invoice['customer_name']) ?><br>
                                <?= nl2br(htmlspecialchars($invoice['customer_address'])) ?>
                            </td>

                            <td style="text-align: right;">
                                <strong>Invoice No:</strong> <?= htmlspecialchars($invoice['invoice_number']) ?><br>
                                <strong>Date:</strong> <?= htmlspecialchars($invoice['invoice_date']) ?><br>
                                <strong>Due Date:</strong> <?= htmlspecialchars($invoice['due_date']) ?>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr class="heading">
                <td>Description</td>
                <td style="text-align: right;">Quantity</td>
                <td style="text-align: right;">Unit Price ($)</td>
                <td style="text-align: right;">Total Amount ($)</td>
            </tr>

            <?php foreach ($invoice_items as $item): ?>
            <tr class="item">
                <td><?= htmlspecialchars($item['item_name']) ?></td>
                <td style="text-align: right;"><?= htmlspecialchars($item['quantity']) ?></td>
                <td style="text-align: right;"><?= number_format($item['price_per_item'], 2) ?></td>
                <td style="text-align: right;"><?= number_format($item['total'], 2) ?></td>
            </tr>
            <?php endforeach; ?>

            <tr class="total">
                <td colspan="3"></td>
                <td style="text-align: right; padding-top: 20px;">
                    <strong>Subtotal:</strong> $<?= number_format($total_amount, 2) ?><br>
                    <strong>Amount Paid:</strong> <span style="color: green;">$<?= number_format($amount_paid, 2) ?></span><br>
                    <strong>Balance Due:</strong> <span style="color: red;">$<?= number_format($balance_due, 2) ?></span>
                </td>
            </tr>
        </table>
    </div>
    <?php
    exit; // Stop execution after sending the HTML content
}
// ==========================================================
// END AJAX HANDLER
// ==========================================================


// 2. Fetch data for the main page
$customers = $mysqli->query("SELECT customer_id, name FROM customers ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

$transactions = [];
$invoices = [];
$selectedCustomer = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'])) {
    $selectedCustomer = intval($_POST['customer_id']);

    // Transactions
    $stmt = $mysqli->prepare("SELECT * FROM transactions WHERE customer_id = ? AND type='payment' ORDER BY transaction_date DESC");
    $stmt->bind_param("i", $selectedCustomer);
    $stmt->execute();
    $transactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Invoices
    $stmt = $mysqli->prepare("SELECT * FROM invoices WHERE customer_id = ? ORDER BY invoice_date DESC");
    $stmt->bind_param("i", $selectedCustomer);
    $stmt->execute();
    $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer History</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        /* Existing Styles ... */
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
        body { font-family: 'Segoe UI', Roboto, sans-serif; background-color: var(--primary-bg); overflow: hidden; }
        #wrapper { display: flex; height: 100vh; }
        #sidebar-wrapper {
            background-color: var(--sidebar-bg);
            color: var(--text-color-light);
            transition: width 0.3s ease-in-out;
            width: 250px;
        }
        #wrapper.toggled #sidebar-wrapper { width: 80px; }
        .sidebar-heading { display:flex; align-items:center; height:60px; color:white; border-bottom:1px solid var(--sidebar-item-bg); padding:0 1.5rem; justify-content:space-between; }
        #sidebarToggle { background:none; border:none; color:white; font-size:1.25rem; transition:transform 0.3s ease; }
        #wrapper.toggled #sidebarToggle { transform:rotate(180deg); }
        .list-group-item { display:flex; align-items:center; color:var(--text-color-light); background-color:var(--sidebar-bg); border:none; padding:1rem 1.5rem; }
        .list-group-item:hover, .list-group-item.active { color:white; background-color:var(--sidebar-item-bg); }
        .list-group-item.active { border-left:4px solid var(--sidebar-item-active); }
        .list-group-item i { width:30px; text-align:center; }
        #page-content-wrapper { flex-grow:1; display:flex; flex-direction:column; overflow-y:auto; padding:20px; }
        .navbar { background-color:var(--header-bg); border-radius:12px; margin-bottom:20px; box-shadow:0 4px 6px -1px var(--box-shadow); }
        .card { border:none; border-radius:12px; box-shadow:0 2px 4px rgba(0,0,0,0.05); }
        .table thead th { background-color:#f8f9fa; }
        .table tbody tr:hover { background-color:#f0f2f5; }
        .modal-content { border-radius:12px; }

        /* Invoice Pop-up Styling (Moved to head for better performance) */
        .invoice-box {
            padding: 30px;
            border: 1px solid #eee;
            box-shadow: 0 0 10px rgba(0, 0, 0, .15);
            font-size: 16px;
            line-height: 24px;
            font-family: 'Helvetica Neue', 'Helvetica', Helvetica, Arial, sans-serif;
            color: #555;
            background: white;
        }
        .invoice-box table { width: 100%; line-height: inherit; text-align: left; }
        .invoice-box table td { padding: 5px; vertical-align: top; }
        .invoice-box table tr.top table td { padding-bottom: 20px; }
        .invoice-box table tr.information table td { padding-bottom: 40px; }
        .invoice-box table tr.heading td { background: #eee; border-bottom: 1px solid #ddd; font-weight: bold; }
        .invoice-box table tr.details td { padding-bottom: 20px; }
        .invoice-box table tr.item td { border-bottom: 1px solid #eee; }
        .invoice-box table tr.item.last td { border-bottom: none; }
        .invoice-box table tr.total td:nth-child(2) { border-top: 2px solid #eee; font-weight: bold; }
    </style>
</head>
<body>

<div class="d-flex" id="wrapper">
    <div class="border-end" id="sidebar-wrapper">
        <div class="sidebar-heading">
            <div class="d-flex align-items-center">
                <img src="https://placehold.co/40x40/7a63c9/FFFFFF?text=IMS" class="rounded-circle">
                <span class="ms-3">IMS</span>
            </div>
            <button class="btn p-0" id="sidebarToggle"><i class="fas fa-angle-left"></i></button>
        </div>
        <div class="list-group list-group-flush mt-3">
            <a href="index.php" class="list-group-item list-group-item-action"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
            <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i> <span>Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">Customer History</span>
        </nav>

        <form method="POST" class="row g-3 mb-4">
            <div class="col-md-6">
                <select name="customer_id" class="form-select" required>
                    <option value="">Select a Customer</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= $c['customer_id'] ?>" <?= $selectedCustomer == $c['customer_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Show</button>
            </div>
        </form>

        <?php if ($selectedCustomer): ?>
            <h4 class="mb-3">Transactions (Payments)</h4>
            <div class="table-responsive mb-5">
                <table class="table table-bordered">
                    <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Method</th><th>Remarks</th></tr></thead>
                    <tbody>
                        <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td><?= htmlspecialchars($t['transaction_date']) ?></td>
                                <td><?= htmlspecialchars($t['type']) ?></td>
                                <td>$<?= number_format($t['amount'], 2) ?></td>
                                <td><?= htmlspecialchars($t['payment_method']) ?></td>
                                <td><?= htmlspecialchars($t['remarks']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($transactions)): ?>
                            <tr><td colspan="5" class="text-center text-muted">No payment transactions found for this customer.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <h4 class="mb-3">Invoices</h4>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead><tr><th>Invoice No.</th><th>Date</th><th>Status</th><th>Total</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($invoices as $inv): ?>
                            <tr>
                                <td><?= htmlspecialchars($inv['invoice_number']) ?></td>
                                <td><?= htmlspecialchars($inv['invoice_date']) ?></td>
                                <td><?= htmlspecialchars($inv['status']) ?></td>
                                <td>$<?= number_format($inv['total_amount'], 2) ?></td>
                                <td>
                                    <button class="btn btn-sm btn-info view-invoice-btn" data-invoice-id="<?= $inv['invoice_id'] ?>"><i class="fas fa-eye"></i> View</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($invoices)): ?>
                            <tr><td colspan="5" class="text-center text-muted">No invoices found for this customer.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="invoiceModal" tabindex="-1" aria-labelledby="invoiceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="invoiceModalLabel">Invoice Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="invoice-details-content">
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p>Loading invoice details...</p>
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
<script>
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        document.getElementById('wrapper').classList.toggle('toggled');
    });

    // ==========================================================
    // JAVASCRIPT/AJAX TO POPULATE THE SINGLE MODAL
    // ==========================================================
    $(document).ready(function() {
        $('.view-invoice-btn').on('click', function() {
            var invoiceId = $(this).data('invoice-id');
            var modal = $('#invoiceModal');
            var contentArea = $('#invoice-details-content');
            
            // 1. Clear previous content and show loading spinner
            contentArea.html(`
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p>Loading invoice details...</p>
                </div>
            `);
            
            // 2. Show the modal
            var bootstrapModal = new bootstrap.Modal(modal[0]);
            bootstrapModal.show();

            // 3. Fetch data via AJAX
            $.ajax({
                url: 'customer_history.php', // Current file
                type: 'GET',
                data: {
                    action: 'fetch_invoice',
                    invoice_id: invoiceId
                },
                success: function(response) {
                    // Update modal title
                    $('#invoiceModalLabel').text('Invoice Details: #' + invoiceId);
                    
                    // Inject the received HTML content (the invoice layout)
                    contentArea.html(response);
                },
                error: function() {
                    contentArea.html('<p class="text-danger">Error fetching invoice details. Please try again.</p>');
                }
            });
        });
    });
</script>
</body>
</html>