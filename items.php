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
    <title>Item Management - Techtown</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        .list-group-item { display: flex; align-items: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-decoration:none; color: var(--text-color-light); background-color: var(--sidebar-bg); border: none; padding: 1rem 1.5rem; transition: all 0.3s ease; }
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

        .container {
            max-width: 1200px;
            /* margin: 0 auto; */
            padding: 20px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 20px;
            background-color: #fff;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            border-bottom: 1px solid var(--light-gray);
        }

        .header .logo {
            font-weight: 700;
            font-size: 24px;
            color: var(--primary-purple);
            display: flex;
            align-items: center;
        }
        
        .header .logo img {
            height: 30px;
            margin-right: 8px;
        }
        
        .header .nav-links a {
            text-decoration: none;
            color: var(--mid-gray);
            font-weight: 500;
            margin: 0 15px;
            padding-bottom: 5px;
            border-bottom: 2px solid transparent;
            transition: all 0.2s ease-in-out;
        }

        .header .nav-links a:hover,
        .header .nav-links a.active {
            color: var(--primary-purple);
            border-bottom: 2px solid var(--primary-purple);
        }

        .header .user-profile {
            display: flex;
            align-items: center;
            font-weight: 500;
        }
        
        .header .user-profile img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 10px;
            object-fit: cover;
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
        
        .search-bar,
        .filter-select {
            flex-grow: 1;
            margin-right: 15px;
            max-width: 300px;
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
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s, transform 0.2s;
        }

        .btn-add {
            background-color: var(--primary-purple);
            color: #fff;
        }

        .btn-add:hover {
            background-color: #6333e2;
            transform: translateY(-2px);
        }

        .item-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .item-card {
            background-color: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            cursor: pointer;
            transition: transform 0.2s ease-in-out, box-shadow 0.2s;
            display: flex;
            flex-direction: column;
        }

        .item-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
        }

        .card-top {
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }
        
        .card-image-half {
            width: 100%;
            height: 100px; /* Adjust height as needed */
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            border-radius: 0 0 12px 12px;
            overflow: hidden;
            position: relative;
        }

        .item-initial {
            width: 50px;
            height: 50px;
            background-color: var(--secondary-purple);
            color: #fff;
            border-radius: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .item-details {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .item-details h3 {
            margin: 0;
            font-size: 1.2em;
            font-weight: 600;
        }
        
        .item-details p {
            margin: 0;
            font-size: 0.9em;
            color: var(--mid-gray);
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 100;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            justify-content: center;
            align-items: center;
            padding: 20px;
            box-sizing: border-box;
        }

        .modal-content {
            background-color: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            width: 90%;
            max-width: 550px; /* Adjusted max-width for side-by-side inputs */
            position: relative;
        }
        
        .modal-body .input-row {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
            flex-wrap: wrap; /* Allows wrapping on smaller screens */
        }

        .modal-body .input-row .form-group {
            flex: 1; /* Distributes space evenly */
            min-width: 200px; /* Prevents shrinking too much */
            margin-bottom: 0; /* Handled by row gap */
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--light-gray);
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        
        .modal-header h2 {
            margin: 0;
            font-size: 1.5em;
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--mid-gray);
        }

        .modal-body .form-group {
            margin-bottom: 15px;
        }
        
        .modal-body label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--dark-gray);
        }
        
        .modal-body input,
        .modal-body select {
            width: 100%;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid var(--light-gray);
            box-sizing: border-box;
            font-size: 14px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }

        .btn-save {
            background-color: var(--primary-purple);
            color: #fff;
        }
        
        .btn-cancel {
            background-color: #ccc;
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
            <a href="index.php" class="list-group-item list-group-item-action"><i class="fas fa-tachometer-alt"></i><span> Dashboard</span></a>
            <a href="items.php" class="list-group-item list-group-item-action active"><i class="fas fa-boxes"></i><span> Items</span></a>
            <a href="payments.php" class="list-group-item list-group-item-action"><i class="fas fa-dollar-sign"></i><span> Payments & Purchases</span></a>
            <a href="invoices.php" class="list-group-item list-group-item-action"><i class="fas fa-file-invoice"></i><span> Invoices</span></a>
            <a href="customers.php" class="list-group-item list-group-item-action"><i class="fas fa-users"></i><span> Customers & Suppliers</span></a>
            <a href="customer_history.php" class="list-group-item list-group-item-action"><i class="fas fa-history"></i><span> Customer History</span></a>
            <a href="settings.php" class="list-group-item list-group-item-action"><i class="fas fa-cog"></i><span> Settings</span></a>
        </div>
    </div>

    <!-- Page content -->
    <div id="page-content-wrapper">
        <!-- Header / Navbar -->
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <span class="navbar-brand">IMS</span>
        </nav>

<div class="container">
    <div class="item-controls">
        <h1>Items</h1>
        <div class="action-buttons">
            <div class="search-bar">
                <input type="text" name="search_name" id="searchInput" placeholder="Search by name..." value="<?php echo htmlspecialchars($search_name); ?>">
            </div>
            <div class="filter-select">
                <select name="filter_category" id="categorySelect">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($cat == $filter_category) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" class="btn btn-add" id="addNewBtn"><i class="fas fa-plus"></i></button>
        </div>
    </div>

    <div class="item-list">
        <?php
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $item_image_style = !empty($row['image_url']) ? "background-image: url('" . htmlspecialchars($row['image_url']) . "');" : '';
        ?>
        <div class="item-card" 
             data-item-id="<?php echo htmlspecialchars($row['item_id']); ?>"
             data-name="<?php echo htmlspecialchars($row['name']); ?>"
             data-category="<?php echo htmlspecialchars($row['category']); ?>"
             data-price="<?php echo htmlspecialchars($row['price']); ?>"
             data-cost-price="<?php echo htmlspecialchars($row['cost_price']); ?>"
             data-stock-quantity="<?php echo htmlspecialchars($row['stock_quantity']); ?>"
             data-image-url="<?php echo htmlspecialchars($row['image_url']); ?>"
        >
            <div class="card-top">
                <div class="item-initial"><?php echo htmlspecialchars(strtoupper(substr($row['name'], 0, 1))); ?></div>
                <div class="item-details">
                    <h3><?php echo htmlspecialchars($row['name']); ?></h3>
                    <p>Category: <?php echo htmlspecialchars($row['category']); ?></p>
                    <p>Price: $<?php echo htmlspecialchars($row['price']); ?></p>
                    <p>In Stock: <?php echo htmlspecialchars($row['stock_quantity']); ?></p>
                </div>
            </div>
            <div class="card-image-half" style="<?php echo $item_image_style; ?>"></div>
        </div>
        <?php
            }
        } else {
            echo "<p style='grid-column: 1 / -1; text-align: center; color: var(--mid-gray);'>No items found.</p>";
        }
        ?>
    </div>
</div>

<!-- Add/Edit Item Modal -->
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
    // Get modal and buttons
   // Get modal and buttons
const itemModal = document.getElementById('itemModal');
const addNewBtn = document.getElementById('addNewBtn');
const closeBtns = document.querySelectorAll('.close-btn');
const itemCards = document.querySelectorAll('.item-card');
const modalTitle = document.getElementById('modalTitle');
const itemForm = document.getElementById('itemForm');
const itemIdInput = document.getElementById('itemId');
const itemNameInput = document.getElementById('itemName');
const itemCategoryInput = document.getElementById('itemCategory');
const itemPriceInput = document.getElementById('itemPrice');
const itemCostPriceInput = document.getElementById('itemCostPrice');
const itemStockInput = document.getElementById('itemStock');
const itemImageInput = document.getElementById('itemImage');
const currentImageUrlInput = document.getElementById('currentImageUrl');
const imagePreviewContainer = document.getElementById('imagePreviewContainer');
const deleteBtn = document.getElementById('deleteBtn');
const deleteForm = document.getElementById('deleteForm');
const deleteItemIdInput = document.getElementById('deleteItemId');

// Show the "Add New Item" modal
addNewBtn.onclick = function() {
    modalTitle.innerText = 'Add New Item';
    deleteBtn.style.display = 'none'; // hide delete button
    itemForm.reset();
    itemIdInput.value = '';
    currentImageUrlInput.value = '';
    imagePreviewContainer.style.backgroundImage = 'none';
    itemModal.style.display = 'flex';
};

// Show the "Edit Item" modal when a card is clicked
itemCards.forEach(card => {
    card.onclick = function() {
        modalTitle.innerText = 'Edit Item';
        deleteBtn.style.display = 'inline-block'; // show delete button

        // Populate fields
        itemIdInput.value = this.getAttribute('data-item-id');
        itemNameInput.value = this.getAttribute('data-name');
        itemCategoryInput.value = this.getAttribute('data-category');
        itemPriceInput.value = this.getAttribute('data-price');
        itemCostPriceInput.value = this.getAttribute('data-cost-price');
        itemStockInput.value = this.getAttribute('data-stock-quantity');
        currentImageUrlInput.value = this.getAttribute('data-image-url');

        if (currentImageUrlInput.value) {
            imagePreviewContainer.style.backgroundImage = `url('${currentImageUrlInput.value}')`;
        } else {
            imagePreviewContainer.style.backgroundImage = 'none';
        }

        itemModal.style.display = 'flex';
    };
});

// Delete button action
deleteBtn.onclick = function() {
    if (confirm("Are you sure you want to delete this item?")) {
        deleteItemIdInput.value = itemIdInput.value;
        deleteForm.submit();
    }
};

// Close modal on "X" or Cancel
closeBtns.forEach(btn => {
    btn.onclick = function() {
        itemModal.style.display = 'none';
    };
});

// Close modal on background click
window.onclick = function(event) {
    if (event.target === itemModal) {
        itemModal.style.display = 'none';
    }
};

// Image preview
itemImageInput.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(event) {
            imagePreviewContainer.style.backgroundImage = `url(${event.target.result})`;
        };
        reader.readAsDataURL(file);
    } else {
        imagePreviewContainer.style.backgroundImage = 'none';
    }
});



</script>

</body>
</html>
