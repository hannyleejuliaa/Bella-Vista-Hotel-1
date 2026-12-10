<?php
// Database connection settings (XAMPP defaults: local server, "root" user, no password)
$host     = "localhost";
$username = "root";
$password = "";
$database = "bella-vista-hotel";

// Connect to MySQL; $conn is shared by every page that includes this file
try {
    $conn = new mysqli($host, $username, $password, $database);
    $conn->set_charset("utf8mb4");
// If the connection fails, stop the page and show a generic message (hides technical details)
} catch (mysqli_sql_exception $e) {
    die("Database connection failed.");
}