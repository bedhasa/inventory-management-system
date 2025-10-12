<?php
// PHP Script for database connection and operations.
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}
// IMPORTANT: Replace these with your actual database credentials.
include 'database.php';


// Function to handle file uploads and return the new image URL
function handleFileUpload($file) {
    if ($file['error'] == UPLOAD_ERR_OK) {
        $target_dir = "uploads/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $target_file = $target_dir . basename($file["name"]);
        $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

        // Allow certain file formats
        $allowedTypes = array("jpg", "png", "jpeg", "gif");
        if (in_array($imageFileType, $allowedTypes) && move_uploaded_file($file["tmp_name"], $target_file)) {
            return $target_file;
        }
    }
    return null;
}
// Handle item deletion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_item'])) {
    $item_id = intval($_POST['item_id']);
    if ($item_id > 0) {
        $stmt = $conn->prepare("DELETE FROM items WHERE item_id = ?");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Handle form submission for adding or editing an item
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
    $name = $_POST['name'];
    $category = $_POST['category'];
    $price = $_POST['price'];
    $cost_price = $_POST['cost_price'];
    $stock_quantity = $_POST['stock_quantity'];

    // Handle image upload
    $image_url = null;
    if (isset($_FILES['item_image']) && $_FILES['item_image']['name']) {
        $image_url = handleFileUpload($_FILES['item_image']);
    } else if (isset($_POST['current_image_url'])) {
        // Keep the old image URL if a new one is not uploaded
        $image_url = $_POST['current_image_url'];
    }

    if ($item_id > 0) {
        // Update existing item
        if ($image_url) {
            $stmt = $conn->prepare("UPDATE items SET name=?, category=?, price=?, cost_price=?, stock_quantity=?, image_url=? WHERE item_id=?");
            $stmt->bind_param("ssddisi", $name, $category, $price, $cost_price, $stock_quantity, $image_url, $item_id);
        } else {
            $stmt = $conn->prepare("UPDATE items SET name=?, category=?, price=?, cost_price=?, stock_quantity=? WHERE item_id=?");
            $stmt->bind_param("ssddii", $name, $category, $price, $cost_price, $stock_quantity, $item_id);
        }
        $stmt->execute();
        $stmt->close();
    } else {
        // Add new item
        $stmt = $conn->prepare("INSERT INTO items (name, category, price, cost_price, stock_quantity, image_url) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssddis", $name, $category, $price, $cost_price, $stock_quantity, $image_url);
        $stmt->execute();
        $stmt->close();
    }

    // Redirect to prevent form resubmission on refresh
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Get search and filter parameters for initial page load
$search_name = isset($_GET['search_name']) ? $_GET['search_name'] : '';
$filter_category = isset($_GET['filter_category']) ? $_GET['filter_category'] : '';

// Build the SQL query
$sql = "SELECT * FROM items WHERE 1";
$params = [];
$types = '';

if (!empty($search_name)) {
    $sql .= " AND name LIKE ?";
    $params[] = '%' . $search_name . '%';
    $types .= 's';
}

if (!empty($filter_category)) {
    $sql .= " AND category = ?";
    $params[] = $filter_category;
    $types .= 's';
}

$sql .= " ORDER BY name";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$display_rows = [];
while ($row = $result->fetch_assoc()) {
    $display_rows[] = $row;
}
$result->free(); 

// Get unique categories for the filter dropdown
$category_sql = "SELECT DISTINCT category FROM items ORDER BY category";
$category_result = $conn->query($category_sql);
$categories = [];
while ($row = $category_result->fetch_assoc()) {
    $categories[] = $row['category'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Item Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js"></script>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

        :root {
            --primary-purple: #794dff;
            --secondary-purple: #c2aceb;
            --light-bg: #f5f5f5;
            --dark-gray: #333;
            --mid-gray: #555;
            --light-gray: #eee;
            --sidebar-bg: #2c3e50;
            --sidebar-item-bg: #34495e;
            --sidebar-item-active: #4a90e2;
            --text-color-light: #ecf0f1;
            --text-color-dark: #34495e;
            --header-bg: #ffffff;
            --box-shadow: rgba(0, 0, 0, 0.1);
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-bg);
            margin: 0;
            padding: 0;
            color: var(--dark-gray);
            /* Important: Ensures the body takes up the full viewport height */
            min-height: 100vh;
        }

        /* --- Global Layout (Fixed Sidebar & Content Area) --- */
        #wrapper { 
            display: flex; 
            height: 100vh; /* Make wrapper fill the viewport */
        }
        
        #sidebar-wrapper {
            background-color: var(--sidebar-bg);
            color: var(--text-color-light);
            transition: width 0.3s ease-in-out;
            width: 250px;
            z-index: 1001;
            position: relative;
            /* Re-added border-end style equivalent */
            border-right: 1px solid var(--sidebar-item-bg); 
        }

        /* This is the CSS equivalent for the Bootstrap toggle state */
        /* #wrapper.toggled #sidebar-wrapper { width: 80px; } */ 
        
        .sidebar-heading { 
            display: flex; 
            align-items: center; 
            height: 60px; 
            font-size: 1.5rem; 
            font-weight: 700; 
            color: white; 
            border-bottom: 1px solid var(--sidebar-item-bg); 
            padding: 0 1.5rem; 
            justify-content: space-between; 
        }
        
        .list-group-item { 
            display: flex; 
            align-items: center; 
            white-space: nowrap; 
            overflow: hidden; 
            text-overflow: ellipsis; 
            text-decoration:none; 
            color: var(--text-color-light); 
            background-color: var(--sidebar-bg); 
            border: none; 
            padding: 1rem 1.5rem; 
            transition: all 0.3s ease; 
        }
        .list-group-item:hover, .list-group-item.active { 
            color: white; 
            background-color: var(--sidebar-item-bg); 
        }
        .list-group-item.active { 
            border-left: 4px solid var(--sidebar-item-active); 
        }
        .list-group-item i { 
            width: 30px; 
            font-size: 1.25rem; 
            text-align: center; 
        }
        .list-group-item span { 
            margin-left: 1rem; 
            transition: opacity 0.3s ease; 
        }

        #page-content-wrapper { 
            flex-grow: 1; 
            display: flex; 
            flex-direction: column; 
            overflow-y: auto; 
            padding: 20px; 
            width: calc(100% - 250px); /* Ensures it fills the remaining space */
        }

        /* --- Header/Navbar Styles (Mimicking Bootstrap classes) --- */
        .navbar { 
            background-color: var(--header-bg); 
            border-radius: 12px; 
            margin-bottom: 20px; 
            box-shadow: 0 4px 6px -1px var(--box-shadow); 
            position: sticky; 
            top: 0; 
            z-index: 1000; 
            padding: 10px 20px;
            display: flex;
            align-items: center;
        }
        .navbar .navbar-brand {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-gray);
            text-decoration: none;
        }
        
        /* Utility styles previously handled by Bootstrap */
        .rounded-circle { border-radius: 50% !important; }
        .d-flex { display: flex !important; }
        .align-items-center { align-items: center !important; }
        .mt-3 { margin-top: 1rem !important; }
        .ms-3 { margin-left: 1rem !important; }


        .container {
            max-width: 1200px;
            padding: 20px;
        }

        .item-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .item-controls h1 {
            font-size: 2em;
            font-weight: 600;
            margin: 0;
        }

        .item-controls .action-buttons {
            display: flex;
            gap: 10px;
            flex-grow: 1;
            justify-content: flex-end;
            align-items: center;
        }
        
        .search-filter-group {
            display: flex;
            gap: 10px;
            flex-grow: 1;
            max-width: 500px; 
        }
        
        .search-bar,
        .filter-select {
            flex: 1;
        }

        .search-bar input,
        .filter-select select {
            width: 100%;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid var(--light-gray);
            font-size: 14px;
            box-sizing: border-box;
            background-color: #fff;
        }

        .btn {
            padding: 10px 15px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s, transform 0.2s;
        }
        
        .btn i {
            margin-right: 5px;
        }

        .btn-add { background-color: var(--primary-purple); color: #fff; }
        .btn-download-csv { background-color: #4CAF50; color: #fff; }
        .btn-download-pdf { background-color: #E91E63; color: #fff; }
        .btn-add:hover { background-color: #6333e2; transform: translateY(-2px); }
        .btn-download-csv:hover { background-color: #45a049; transform: translateY(-2px); }
        .btn-download-pdf:hover { background-color: #d81b60; transform: translateY(-2px); }

        /* --- Table Styles --- */
        .table-container {
            margin-top: 20px;
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            overflow-x: auto; 
        }

        .item-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        
        .item-table th, .item-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid var(--light-gray);
            font-size: 14px;
        }

        .item-table th {
            background-color: var(--light-bg);
            color: var(--dark-gray);
            font-weight: 600;
            text-transform: uppercase;
        }

        .item-table tr:hover {
            background-color: #f9f9f9;
        }

        .item-table .action-cell {
            white-space: nowrap; 
            width: 120px; 
        }
        
        .item-table .action-cell button {
            padding: 5px 8px;
            margin-right: 5px;
            border-radius: 6px;
            font-size: 12px;
        }

        .btn-edit { background-color: #ffc107; color: #333; }
        .btn-delete { background-color: #dc3545; color: #fff; }
        
        /* --- Modal Styles --- */
        .modal { 
            display: none; 
            position: fixed; 
            z-index: 2000; 
            left: 0; 
            top: 0; 
            width: 100%; 
            height: 100%; 
            background-color: rgba(0, 0, 0, 0.5); 
            justify-content: center; 
            align-items: center; 
            padding: 20px; 
            box-sizing: border-box; 
            overflow-y: auto; 
        }
        .modal-content { 
            background-color: #fff; 
            padding: 30px; 
            border-radius: 12px; 
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2); 
            width: 90%; 
            max-width: 550px; 
            position: relative; 
            margin: 50px auto;
        }
        .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--light-gray); padding-bottom: 15px; margin-bottom: 20px; }
        .modal-header h2 { margin: 0; font-size: 1.5em; font-weight: 600; }
        .close-btn { background: none; border: none; font-size: 24px; cursor: pointer; color: var(--mid-gray); }
        .modal-body .form-group { margin-bottom: 15px; }
        .modal-body label { display: block; margin-bottom: 5px; font-weight: 500; color: var(--dark-gray); }
        .modal-body input, .modal-body select { width: 100%; padding: 10px; border-radius: 8px; border: 1px solid var(--light-gray); box-sizing: border-box; font-size: 14px; }
        .modal-body .input-row { display: flex; gap: 15px; margin-bottom: 15px; flex-wrap: wrap; }
        .modal-body .input-row .form-group { flex: 1; min-width: 200px; margin-bottom: 0; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
        .btn-save { background-color: var(--primary-purple); color: #fff; }
        .btn-cancel { background-color: #ccc; }

    </style>
</head>
<body>
    <div class="d-flex" id="wrapper">
    <div id="sidebar-wrapper">
        <div class="sidebar-heading">
            <div class="d-flex align-items-center">
                <img src="https://placehold.co/40x40/7a63c9/FFFFFF?text=IMS" alt="Logo" class="rounded-circle">
                <span class="ms-3">IMS</span>
            </div>
            <button class="btn p-0" id="sidebarToggle"><i class="fas fa-angle-left"></i></button>
        </div>
        <div class="list-group list-group-flush mt-3">
            <a href="index.php" class="list-group-item"><i class="fas fa-tachometer-alt"></i><span> Dashboard</span></a>
            <a href="items.php" class="list-group-item active"><i class="fas fa-boxes"></i><span> Items</span></a>
            <a href="payments.php" class="list-group-item"><i class="fas fa-dollar-sign"></i><span> Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item"><i class="fas fa-file-invoice"></i><span> Invoices</span></a>
            <a href="customers.php" class="list-group-item"><i class="fas fa-users"></i><span> Customers & Suppliers</span></a>
            <a href="customer_history.php" class="list-group-item"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item"><i class="fas fa-cog"></i><span> Settings</span></a>
        </div>
    </div>

    <div id="page-content-wrapper">
        <nav class="navbar">
            <span class="navbar-brand">IMS</span>
        </nav>

<div class="container">
    <div class="item-controls">
        <h1>Items</h1>
        <div class="action-buttons">
            <form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="GET" style="display: flex; gap: 10px;">
                <div class="search-filter-group">
                    <div class="search-bar">
                        <input type="text" name="search_name" id="searchInput" placeholder="Search by name..." value="<?php echo htmlspecialchars($search_name); ?>">
                    </div>
                    <div class="filter-select">
                        <select name="filter_category" id="categorySelect" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($cat == $filter_category) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
            <button type="button" class="btn btn-download-pdf" id="downloadPdfBtn"><i class="fas fa-file-pdf"></i> PDF</button>
            <button type="button" class="btn btn-download-csv" id="downloadCsvBtn"><i class="fas fa-file-csv"></i> CSV</button>
            <button type="button" class="btn btn-add" id="addNewBtn"><i class="fas fa-plus"></i> Add</button>
        </div>
    </div>

    <div class="table-container">
        <table class="item-table" id="itemTable">
            <thead>
                <tr>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Quantity</th>
                    <th>Price</th>
                    <th class="action-cell">Action</th>
                </tr>
            </thead>
            <tbody id="itemTableBody">
                <?php
                if (!empty($display_rows)) {
                    foreach($display_rows as $row) {
                        $item_data = [
                            'item_id' => $row['item_id'],
                            'name' => $row['name'],
                            'category' => $row['category'],
                            'price' => $row['price'],
                            'cost_price' => $row['cost_price'],
                            'stock_quantity' => $row['stock_quantity'],
                            'image_url' => $row['image_url']
                        ];
                ?>
                <tr data-item='<?php echo json_encode($item_data); ?>'>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo htmlspecialchars($row['category']); ?></td>
                    <td><?php echo htmlspecialchars($row['stock_quantity']); ?></td>
                    <td>$<?php echo htmlspecialchars(number_format($row['price'], 2)); ?></td>
                    <td class="action-cell">
                        <button class="btn btn-edit" onclick="editItem(this)"><i class="fas fa-edit"></i> Edit</button>
                        <button class="btn btn-delete" onclick="confirmDelete(<?php echo htmlspecialchars($row['item_id']); ?>)"><i class="fas fa-trash-alt"></i> Delete</button>
                    </td>
                </tr>
                <?php
                    }
                } else {
                    echo '<tr><td colspan="5" style="text-align: center; color: var(--mid-gray);">No items found.</td></tr>';
                }
                ?>
            </tbody>
        </table>
    </div>

</div>

<div id="itemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Add New Item</h2>
            <button class="close-btn">&times;</button>
        </div>
        <form id="itemForm" action="<?php echo $_SERVER['PHP_SELF']; ?>" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="item_id" id="itemId">
            <input type="hidden" name="current_image_url" id="currentImageUrl">
            <div class="modal-body">
                <div class="input-row">
                    <div class="form-group">
                        <label for="itemName">Item Name</label>
                        <input type="text" id="itemName" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="itemCategory">Category</label>
                        <input type="text" id="itemCategory" name="category" required>
                    </div>
                </div>
                <div class="input-row">
                    <div class="form-group">
                        <label for="itemPrice">Price</label>
                        <input type="number" id="itemPrice" name="price" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="itemCostPrice">Cost Price</label>
                        <input type="number" id="itemCostPrice" name="cost_price" step="0.01" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="itemStock">Stock Quantity</label>
                    <input type="number" id="itemStock" name="stock_quantity" required>
                </div>
                <div class="form-group">
                    <label for="itemImage">Item Image</label>
                    <input type="file" id="itemImage" name="item_image" accept="image/*">
                </div>
                <div id="imagePreviewContainer" style="width: 100%; height: 100px; background-size: cover; background-position: center; border-radius: 8px; margin-top: 15px; border: 1px dashed #ccc;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-cancel close-btn">Cancel</button>
                <button type="submit" class="btn btn-save">Save Item</button>
                <button type="button" id="deleteBtn" class="btn btn-danger" style="display:none;">Delete</button>
            </div>
        </form>
        <form id="deleteForm" action="<?php echo $_SERVER['PHP_SELF']; ?>" method="POST" style="display:none;">
            <input type="hidden" name="delete_item" value="1">
            <input type="hidden" name="item_id" id="deleteItemId">
        </form>

    </div>
</div>

<script>
    // --- Global Elements ---
    const itemModal = document.getElementById('itemModal');
    const addNewBtn = document.getElementById('addNewBtn');
    const closeBtns = document.querySelectorAll('.close-btn');
    const itemTableBody = document.getElementById('itemTableBody');
    const itemForm = document.getElementById('itemForm');
    const downloadCsvBtn = document.getElementById('downloadCsvBtn');
    const downloadPdfBtn = document.getElementById('downloadPdfBtn');


    // --- CRUD Functions (Simplified) ---

    // Function to open modal for editing
    window.editItem = function(button) {
        const row = button.closest('tr');
        const itemData = JSON.parse(row.getAttribute('data-item'));
        
        document.getElementById('modalTitle').innerText = 'Edit Item';
        document.getElementById('deleteBtn').style.display = 'inline-block';

        // Populate fields
        document.getElementById('itemId').value = itemData.item_id;
        document.getElementById('itemName').value = itemData.name;
        document.getElementById('itemCategory').value = itemData.category;
        document.getElementById('itemPrice').value = itemData.price;
        document.getElementById('itemCostPrice').value = itemData.cost_price;
        document.getElementById('itemStock').value = itemData.stock_quantity;
        document.getElementById('currentImageUrl').value = itemData.image_url;

        const imagePreviewContainer = document.getElementById('imagePreviewContainer');
        if (itemData.image_url) {
            imagePreviewContainer.style.backgroundImage = `url('${itemData.image_url}')`;
        } else {
            imagePreviewContainer.style.backgroundImage = 'none';
        }

        itemModal.style.display = 'flex';
    };

    // Function to confirm and submit deletion
    window.confirmDelete = function(itemId) {
        if (confirm("Are you sure you want to delete this item?")) {
            document.getElementById('deleteItemId').value = itemId;
            document.getElementById('deleteForm').submit();
        }
    };

    // Show the "Add New Item" modal
    addNewBtn.onclick = function() {
        document.getElementById('modalTitle').innerText = 'Add New Item';
        document.getElementById('deleteBtn').style.display = 'none';
        itemForm.reset();
        document.getElementById('itemId').value = '';
        document.getElementById('currentImageUrl').value = '';
        document.getElementById('imagePreviewContainer').style.backgroundImage = 'none';
        itemModal.style.display = 'flex';
    };

    // Modal closing logic
    closeBtns.forEach(btn => {
        btn.onclick = () => { itemModal.style.display = 'none'; };
    });
    window.onclick = (event) => {
        if (event.target === itemModal) { itemModal.style.display = 'none'; }
    };
    
    // Image Preview logic
    document.getElementById('itemImage').addEventListener('change', function(e) {
        const file = e.target.files[0];
        const imagePreviewContainer = document.getElementById('imagePreviewContainer');
        if (file) {
            const reader = new FileReader();
            reader.onload = (event) => { imagePreviewContainer.style.backgroundImage = `url(${event.target.result})`; };
            reader.readAsDataURL(file);
        } else {
            imagePreviewContainer.style.backgroundImage = 'none';
        }
    });

    // --- Download CSV Function ---
    function downloadCSV() {
        const table = document.getElementById('itemTable');
        let csv = [];
        const rows = table.querySelectorAll('tr');

        // Get the Header (excluding the 'Action' column)
        const headerCells = rows[0].querySelectorAll('th');
        let header = [];
        for (let i = 0; i < headerCells.length - 1; i++) { 
            header.push(headerCells[i].innerText.trim());
        }
        csv.push(header.join(','));

        // Get the Row Data (excluding the last column)
        for (let i = 1; i < rows.length; i++) {
            const row = rows[i];
            
            const cols = row.querySelectorAll('td');
            let rowData = [];
            for (let j = 0; j < cols.length - 1; j++) { 
                let data = cols[j].innerText.trim().replace(/\$/g, ''); 
                data = data.replace(/"/g, '""'); 
                if (data.includes(',') || data.includes('\n')) {
                    data = `"${data}"`;
                }
                rowData.push(data);
            }
            csv.push(rowData.join(','));
        }

        // Create and trigger the download
        const csvFile = new Blob([csv.join('\n')], { type: 'text/csv' });
        const downloadLink = document.createElement('a');
        downloadLink.download = `inventory_export_<?php echo date('Ymd_His'); ?>.csv`;
        downloadLink.href = window.URL.createObjectURL(csvFile);
        downloadLink.style.display = 'none';
        document.body.appendChild(downloadLink);
        downloadLink.click();
        document.body.removeChild(downloadLink);
    }
    
    // --- Download PDF Function (Using jsPDF-AutoTable) ---
    function downloadPDF() {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF();
        
        const headers = ["Item Name", "Category", "Quantity", "Price"];
        const bodyData = [];
        
        // Get data from the visible table rows
        const tableRows = document.getElementById('itemTableBody').querySelectorAll('tr');
        
        tableRows.forEach(row => {
            const cells = row.querySelectorAll('td');
            if (cells.length >= 4) { 
                // Push the first four columns (Name, Category, Quantity, Price)
                bodyData.push([
                    cells[0].innerText.trim(),
                    cells[1].innerText.trim(),
                    cells[2].innerText.trim(),
                    cells[3].innerText.trim(),
                ]);
            }
        });
        
        // Add a title
        doc.text("Inventory Item List", 14, 15);

        // Generate the table using autoTable
        doc.autoTable({
            startY: 20, 
            head: [headers],
            body: bodyData,
            styles: { fontSize: 10, cellPadding: 3 },
            headStyles: { fillColor: [52, 73, 94], textColor: 255 }, 
            alternateRowStyles: { fillColor: [245, 245, 245] } 
        });

        // Save the PDF
        doc.save(`inventory_export_<?php echo date('Ymd_His'); ?>.pdf`);
    }


    // Attach the download functions to the buttons
    downloadCsvBtn.addEventListener('click', downloadCSV);
    downloadPdfBtn.addEventListener('click', downloadPDF);

</script>

</body>
</html>