<?php
// Database connection parameters
$servername = "localhost";
$username = "root"; // Your XAMPP username
$password = "";     // Your XAMPP password
$dbname = "wholesaler_ims"; // The name of your database

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
