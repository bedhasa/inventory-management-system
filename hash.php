<?php
// Example: insert user "hamu" with password "0000" (hashed)

// connect to DB
$mysqli = new mysqli("localhost", "root", "", "wholesaler_ims");

// check connection
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$username = "hamu";
$password = "0000";

// hash the password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// insert into users table
$stmt = $mysqli->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
$stmt->bind_param("ss", $username, $hashed_password);

if ($stmt->execute()) {
    echo "User added successfully!";
} else {
    echo "Error: " . $stmt->error;
}

$stmt->close();
$mysqli->close();
?>
