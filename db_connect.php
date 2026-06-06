<?php
$servername = "localhost";
$username = "root";       // Change this to 'root' for XAMPP
$password = "";           // Leave this as an empty string for XAMPP
$dbname = "pos";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
