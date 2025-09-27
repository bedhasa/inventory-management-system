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

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($mysqli->connect_errno) {
    die("Database connection failed: " . $mysqli->connect_error);
}

// --- 2. PHP LOGIC FOR SETTINGS ---
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Logout
    if (isset($_POST['logout'])) {
        $_SESSION = array();
        session_destroy();
        header("Location: login.php");
        exit;
    }

    // Handle Password Change
    if (isset($_POST['change_password'])) {
        $old_password = $_POST['old_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // First, verify the old password
        $stmt_check = $mysqli->prepare("SELECT password FROM users WHERE username = ?");
        $stmt_check->bind_param("s", $_SESSION['username']);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        $user = $result->fetch_assoc();
        $stmt_check->close();

        if ($user && password_verify($old_password, $user['password'])) {
            // Old password is correct, now validate new passwords
            if ($new_password !== $confirm_password) {
                $message = "New passwords do not match.";
                $message_type = "danger";
            } elseif (strlen($new_password) < 8) {
                 $message = "New password must be at least 8 characters long.";
                 $message_type = "danger";
            } else {
                // All checks passed, update the password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt_update = $mysqli->prepare("UPDATE users SET password = ? WHERE username = ?");
                $stmt_update->bind_param("ss", $hashed_password, $_SESSION['username']);
                if ($stmt_update->execute()) {
                    $message = "Password changed successfully!";
                    $message_type = "success";
                } else {
                    $message = "Failed to change password. Please try again.";
                    $message_type = "danger";
                }
                $stmt_update->close();
            }
        } else {
            $message = "Incorrect old password.";
            $message_type = "danger";
        }
    }
    // Handle Delete All Data
if (isset($_POST['delete_all'])) {
    $admin_password = $_POST['admin_password'];
    $confirmation = $_POST['confirmation'];

    // Verify password
    $stmt_check = $mysqli->prepare("SELECT password FROM users WHERE username = ?");
    $stmt_check->bind_param("s", $_SESSION['username']);
    $stmt_check->execute();
    $result = $stmt_check->get_result();
    $user = $result->fetch_assoc();
    $stmt_check->close();

    if (!$user || !password_verify($admin_password, $user['password'])) {
        $message = "Incorrect password. Data not deleted.";
        $message_type = "danger";
    } elseif (strtoupper($confirmation) !== "DELETE") {
        $message = "You must type DELETE to confirm.";
        $message_type = "danger";
    } else {
        // Disable foreign key checks to truncate safely
        $mysqli->query("SET FOREIGN_KEY_CHECKS=0");

        $tables = ['invoice_items','invoices','transactions','customers','suppliers','items','company_settings'];

        foreach ($tables as $table) {
            $mysqli->query("TRUNCATE TABLE $table");
        }

        $mysqli->query("SET FOREIGN_KEY_CHECKS=1");

        $message = "All data has been deleted successfully!";
        $message_type = "success";
    }
}


    // Handle Username Change
    if (isset($_POST['change_username'])) {
        $new_username = $_POST['new_username'];

        if (empty($new_username)) {
            $message = "Username cannot be empty.";
            $message_type = "danger";
        } else {
            $stmt = $mysqli->prepare("UPDATE users SET username = ? WHERE username = ?");
            $stmt->bind_param("ss", $new_username, $_SESSION['username']);
            if ($stmt->execute()) {
                $_SESSION['username'] = $new_username; // Update session variable
                $message = "Username changed successfully!";
                $message_type = "success";
            } else {
                if ($mysqli->errno === 1062) { // 1062 is for duplicate entry
                    $message = "Username is already taken. Please choose another one.";
                } else {
                    $message = "Failed to change username. Please try again.";
                }
                $message_type = "danger";
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings</title>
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
            padding: 20px;
            background-color: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px var(--box-shadow);
        }
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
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
            <a href="customers.php" class="list-group-item list-group-item-action"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
            <a href="customer_history.php" class="list-group-item list-group-item-action active"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action active"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>
        <!-- End of Provided Header and Sidebar HTML -->

        <!-- Main Content for Settings -->
        <div class="container-fluid">
            <h1 class="mt-4 mb-4 text-primary">Settings</h1>
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?>" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card p-4">
                        <h5 class="card-title"><i class="fas fa-user-circle me-2"></i>Change Username</h5>
                        <form action="settings.php" method="post">
                            <input type="hidden" name="change_username" value="1">
                            <div class="mb-3">
                                <label for="current-username" class="form-label">Current Username</label>
                                <input type="text" class="form-control" id="current-username" value="<?= htmlspecialchars($_SESSION['username']) ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label for="new-username" class="form-label">New Username</label>
                                <input type="text" class="form-control" id="new-username" name="new_username" required>
                            </div>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Username</button>
                        </form>
                    </div>
                </div>

                <div class="col-md-6 mb-4">
                    <div class="card p-4">
                        <h5 class="card-title"><i class="fas fa-lock me-2"></i>Change Password</h5>
                        <form action="settings.php" method="post">
                            <input type="hidden" name="change_password" value="1">
                            <div class="mb-3">
                                <label for="old-password" class="form-label">Old Password</label>
                                <input type="password" class="form-control" id="old-password" name="old_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="new-password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new-password" name="new_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="confirm-password" class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" id="confirm-password" name="confirm_password" required>
                            </div>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-key me-2"></i>Update Password</button>
                        </form>
                    </div>
                </div>

                <div class="col-md-12 mb-4">
                    <div class="card p-4">
                        <h5 class="card-title"><i class="fas fa-sign-out-alt me-2"></i>Log Out</h5>
                        <p>Click the button below to securely log out of your account.</p>
                        
                        <form action="settings.php" method="post">
                            <input type="hidden" name="logout" value="1">
                            <button type="submit" class="btn btn-danger"><i class="fas fa-sign-out-alt me-2"></i>Log Out</button>
                        </form>
                        <div class="col-md-12 mb-4">
    <div class="card p-4">
        <h5 class="card-title text-danger"><i class="fas fa-trash-alt me-2"></i>Delete All Data</h5>
        <p><strong>Warning:</strong> This will permanently delete <u>all data</u> (items, customers, suppliers, invoices, transactions, etc.) but will keep your admin account. This action cannot be undone.</p>
        <form action="settings.php" method="post">
            <input type="hidden" name="delete_all" value="1">
            <div class="mb-3">
                <label for="admin-password" class="form-label">Confirm Password</label>
                <input type="password" class="form-control" id="admin-password" name="admin_password" required>
            </div>
            <div class="mb-3">
                <label for="confirmation" class="form-label">Type DELETE to confirm</label>
                <input type="text" class="form-control" id="confirmation" name="confirmation" placeholder="Type DELETE" required>
            </div>
            <button type="submit" class="btn btn-danger"><i class="fas fa-trash-alt me-2"></i>Delete All Data</button>
        </form>
    </div>
</div>
                    </div>
                </div>
            </div>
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
</script>

</body>
</html>
