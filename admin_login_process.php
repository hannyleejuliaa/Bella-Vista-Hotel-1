<?php

// Handles the admin login form. Start the session and load the database, settings and activity log.
session_start();

include __DIR__ . "/database.php";
include __DIR__ . "/admin_config.php";
require_once __DIR__ . "/admin_log.php";

// Make sure the admins table exists
setup_admins($conn);

// Only accept form submissions (POST)
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: admin_login.php");
    exit;
}

// A logged-in guest/customer can not log in as admin
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: Homepage.php");
    exit;
}

// Read the typed email and password
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

// Admins live in their own table, so a customer account can never be an admin
// Find the admin by email (prepared statement prevents SQL injection)
$stmt = $conn->prepare("SELECT admin_id, fullname, password, suspended FROM admins WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();

$admin = $stmt->get_result()->fetch_assoc();

// Account exists and password is correct
if ($admin && password_verify($password, $admin['password'])) {

    // Correct password, but the super admin has suspended this account
    if ((int) $admin['suspended'] === 1) {
        admin_log($conn, (int) $admin['admin_id'], $admin['fullname'], 'Failed login', 'Account is suspended');
        header("Location: admin_login.php?error=suspended");
        exit;
    }

    // Create a new session ID for safety
    session_regenerate_id(true);

    // Remember which admin is logged in
    $_SESSION['admin_id'] = $admin['admin_id'];
    $_SESSION['admin_name'] = $admin['fullname'];

    // Record the login so Activity Logs shows it
    admin_log($conn, (int) $admin['admin_id'], $admin['fullname'], 'Login', 'Signed in to the admin portal');
    // Mark the admin as online
    admin_presence($conn, (int) $admin['admin_id'], true);

    // Login successful: go to the dashboard
    header("Location: admin_dashboard.php");
    exit;
}

// Wrong password or unknown e-mail: keep a record of the attempt
// Login failed: record the failed attempt in the activity log
admin_log(
    $conn,
    $admin ? (int) $admin['admin_id'] : null,
    $admin ? $admin['fullname'] : ($email !== '' ? $email : '(blank)'),
    'Failed login',
    $admin ? 'Wrong password' : 'Unknown admin e-mail'
);

// Back to the login page with an error flag
header("Location: admin_login.php?error=1");
exit;

?>