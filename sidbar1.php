<?php require_once 'database.php'; ?>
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
            <a href="index.php?page=dashboard" class="list-group-item list-group-item-action" id="dashboard-link"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-boxes"></i> <span>Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-dollar-sign"></i> <span>Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-file-invoice"></i> <span>Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-users"></i> <span>Customers & Suppliers</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action ajax-link"><i class="fas fa-cog"></i> <span>Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>

        <div class="container-fluid py-4" id="main-content">
            
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const wrapper = document.getElementById('wrapper');
    const dashboardLink = document.getElementById('dashboard-link');
    const ajaxLinks = document.querySelectorAll('.ajax-link');

    document.getElementById('sidebarToggle').addEventListener('click', function() {
        wrapper.classList.toggle('toggled');
    });

   
});
</script>
</body>
</html>
