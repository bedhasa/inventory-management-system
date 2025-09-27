<?php
// Get the current page filename
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Usaman IMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --sidebar-bg: #2b3035;
            --sidebar-text: #adb5bd;
            --sidebar-active-bg: #e9ecef;
            --sidebar-active-text: #212529;
            --header-bg: #ffffff;
            --body-bg: #f8f9fa;
            --primary-purple: #5d48a7;
            --sidebar-width: 15rem;
            --header-height: 4rem;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--body-bg);
            min-height: 100vh;
            overflow-x: hidden;
        }

        #wrapper {
            display: flex;
        }

        #sidebar-wrapper {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-width);
            min-height: 100vh;
            z-index: 1030;
            transition: margin .25s ease-out;
            background-color: var(--sidebar-bg);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }

        #wrapper.toggled #sidebar-wrapper {
            margin-left: calc(-1 * var(--sidebar-width));
        }
        
        .sidebar-heading {
            padding: 1rem 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.5rem;
            font-weight: bold;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-heading img {
            max-height: 40px;
            margin-right: 0.5rem;
        }

        .list-group-item {
            border: none;
            border-left: 5px solid transparent;
            color: var(--sidebar-text);
            background-color: var(--sidebar-bg);
            padding: 1rem 1.5rem;
            transition: all 0.3s;
        }

        .list-group-item:hover {
            color: #fff;
            background-color: #343a40;
        }

        .list-group-item.active {
            color: #fff;
            background-color: #343a40;
            border-left: 5px solid var(--primary-purple);
        }
        
        #page-content-wrapper {
            /* Adds a space at the top for the fixed navbar */
            padding-top: var(--header-height);
            min-height: 100vh;
            width: 100%;
            background-color: var(--body-bg);
            /* Added padding-left to create space from the fixed sidebar */
            padding-left: var(--sidebar-width);
        }
        
        .navbar {
            position: fixed;
            top: 0;
            right: 0;
            width: calc(100% - var(--sidebar-width));
            z-index: 1020;
            background-color: var(--header-bg);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        @media (max-width: 767.98px) {
            #page-content-wrapper {
                padding-left: 0;
            }
            .navbar {
                width: 100%;
            }
        }
        
        @media (min-width: 768px) {
            #sidebar-wrapper {
                margin-left: 0;
            }
            #wrapper.toggled #sidebar-wrapper {
                margin-left: calc(-1 * var(--sidebar-width));
            }
            .navbar {
                width: calc(100% - var(--sidebar-width));
            }
            .navbar-toggler {
                display: none;
            }
        }
        
        .nav-link {
            color: #495057;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
        }
        
        .user-profile img {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            margin-right: 0.5rem;
        }

        .card-container {
            display: grid;
            gap: 1.5rem;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        }

        .item-card {
            background-color: #fff;
            border-radius: 0.75rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            position: relative;
            padding: 1.5rem;
            cursor: pointer;
        }

        .item-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }
        
        .btn-primary {
            background-color: var(--primary-purple);
            border-color: var(--primary-purple);
        }
        .btn-primary:hover {
            background-color: #7a63c9;
            border-color: #7a63c9;
        }
        
        .initials-circle {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            color: #fff;
            font-size: 1.5rem;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 1rem;
            object-fit: cover;
        }
        
        .initials-circle.bg-A { background-color: #1abc9c; }
        .initials-circle.bg-B { background-color: #2ecc71; }
        .initials-circle.bg-C { background-color: #3498db; }
        .initials-circle.bg-D { background-color: #9b59b6; }
        .initials-circle.bg-E { background-color: #34495e; }
        .initials-circle.bg-F { background-color: #f1c40f; }
        .initials-circle.bg-G { background-color: #e67e22; }
        .initials-circle.bg-H { background-color: #e74c3c; }
        .initials-circle.bg-I { background-color: #95a5a6; }
        .initials-circle.bg-J { background-color: #bdc3c7; }
        
        .status-pill {
            position: absolute;
            top: 1rem;
            right: 1rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            color: #fff;
            font-size: 0.75rem;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-active {
            background-color: #28a745;
        }

        .status-inactive {
            background-color: #dc3545;
        }
        
        .pagination .page-link {
            border-radius: 0.5rem;
            margin: 0 2px;
            border: 1px solid #dee2e6;
            color: #495057;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        .pagination .page-item.active .page-link {
            background-color: var(--primary-purple);
            border-color: var(--primary-purple);
            color: #fff;
        }
       
    </style>
</head>
<body>

    <div class="d-flex" id="wrapper">
        <div class="border-end" id="sidebar-wrapper">
            <div class="sidebar-heading">
                <img src="https://placehold.co/40x40/7a63c9/FFFFFF?text=Logo" alt="Logo">
                IMS
            </div>
            <div class="list-group list-group-flush">
                <a href="index.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'index.php') ? ' active' : ''; ?>">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </a>
                <a href="items.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'items.php') ? ' active' : ''; ?>">
                    <i class="fas fa-boxes me-2"></i> Items
                </a>
                <a href="payments.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'payments.php') ? ' active' : ''; ?>">
                    <i class="fas fa-dollar-sign me-2"></i> Payments & Purchases
                </a>
                <a href="invoices.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'invoices.php') ? ' active' : ''; ?>">
                    <i class="fas fa-file-invoice me-2"></i> Invoices
                </a>
                <a href="customers.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'customers.php') ? ' active' : ''; ?>">
                    <i class="fas fa-users me-2"></i> Customers
                </a>
                <a href="settings.php" class="list-group-item list-group-item-action p-4<?php echo ($current_page == 'settings.php') ? ' active' : ''; ?>">
                    <i class="fas fa-cog me-2"></i> Settings
                </a>
            </div>
        </div>

        <div id="page-content-wrapper">
            <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
                <div class="container-fluid">
                    <button class="btn btn-primary d-md-none" id="sidebarToggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <form class="d-flex ms-auto me-3 d-none d-lg-flex">
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Search..." aria-label="Search">
                            <button class="btn btn-outline-secondary" type="button"><i class="fas fa-search"></i></button>
                        </div>
                    </form>
                    <ul class="navbar-nav ms-auto mt-2 mt-lg-0">
                        <li class="nav-item">
                            <a class="nav-link" href="#"><i class="fas fa-bell"></i> </a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <img src="https://via.placeholder.com/35x35" alt="User" class="rounded-circle me-1"> Zoe Hills
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                <li><a class="dropdown-item" href="#">Profile</a></li>
                                <li><a class="dropdown-item" href="#">Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#">Log Out</a></li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </nav>