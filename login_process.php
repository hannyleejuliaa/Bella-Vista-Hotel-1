<?php

// Handles the customer login form. Start the session and connect to the database.
session_start();

include __DIR__ . "/database.php";

// Only accept form submissions (POST); otherwise go back to the login page
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.php");
    exit;
}

// Read the email and password typed by the user
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

// Look up the account by email (prepared statement protects against SQL injection)
// Customer accounts only. Admins sign in through their own page (admin_login.php).
$stmt = $conn->prepare(
    "SELECT * FROM users WHERE email = ?"
);

$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();

// Exactly one matching account found
if ($result->num_rows === 1) {

    $user = $result->fetch_assoc();

    // Check the typed password against the stored hashed password
    if (password_verify($password, $user['password'])) {

        // Create a fresh session ID (prevents session hijacking)
        session_regenerate_id(true);

        // Save who is logged in
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['fullname'] = $user['fullname'];
        $_SESSION['user_type'] = $user['user_type'];

        // Login successful: go to the user page
        header("Location: user_page.php");
        exit;
    }
}

// Wrong email or password: go back to login with an error flag
header("Location: login.php?error=1");
exit;

?>