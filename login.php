<?php
session_start();

// Redirect to index.php if the user is already logged in
if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    header("Location: index.php");
    exit;
}

// --- CONFIGURATION AND DATABASE CONNECTION (using mysqli) ---
// IMPORTANT: Use the same credentials as your settings.php file.
$db_host = 'localhost';
$db_name = 'wholesaler_ims'; // Assuming this is your database name
$db_user = 'root'; // Assuming this is your database user
$db_pass = ''; // Assuming this is your database password

$mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name);

$error = "";

if ($mysqli->connect_errno) {
    die("Database connection failed: " . $mysqli->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST["username"]);
    $password = trim($_POST["password"]);

    // check user
    $stmt = $mysqli->prepare("SELECT id, username, password FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows == 1) {
        $stmt->bind_result($id, $db_username, $db_password);
        $stmt->fetch();

        // verify password
        if (password_verify($password, $db_password)) {
            $_SESSION["loggedin"] = true; // Set the session variable for other pages
            $_SESSION["id"] = $id;
            $_SESSION["username"] = $db_username;
            header("Location: index.php");
            exit;
        } else {
            $error = "Invalid password!";
        }
    } else {
        $error = "User not found!";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IMS Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            height: 100vh;
            background-color: #f8f9fa;
        }
        .login-container {
            display: flex;
            height: 100%;
        }
        .left-side {
            flex: 1;
            background-color: #0d6efd; /* bootstrap blue */
            display: flex;
            justify-content: center;
            align-items: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
        }
        .right-side {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .card {
            width: 80%;
            max-width: 400px;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .login-image {
            max-width: 80%;
            height: auto;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Side -->
        <div class="left-side">
            <div><img src="login1.png" alt="Login Image" class="login-image"></div>
        </div>

        <!-- Right Side -->
        <div class="right-side">
            <div class="card">
                <h3 class="text-center text-primary">Login</h3>
                <?php if (!empty($error)) { ?>
                    <div class="alert alert-danger text-center"><?php echo $error; ?></div>
                <?php } ?>
                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Login</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
