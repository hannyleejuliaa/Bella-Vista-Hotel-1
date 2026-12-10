<?php
// Admin login page (the form). Start the session and load the database + admin settings.
session_start();

include __DIR__ . "/database.php";
include __DIR__ . "/admin_config.php";

// Make sure the admins table (and default admin accounts) exist
setup_admins($conn);

// A logged-in customer is not allowed on the admin login page
// A logged-in guest/customer can not use the admin login page
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: Homepage.php");
    exit;
}

// Already logged in as admin: skip the form and go to the dashboard
// Already logged in as admin
if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Bella Vista</title>
    <!-- Main stylesheet -->
    <link rel="stylesheet" href="Design.css">
</head>
<body>

<!-- Login form section -->
<section class="form-section">

    <h1>Admin Login</h1>
    <p>Authorized staff only.</p>

    <!-- Show an error message depending on the URL (suspended / removed / wrong login) -->
    <?php if (($_GET['notice'] ?? '') === 'suspended' || ($_GET['error'] ?? '') === 'suspended'): ?>
        <p class="error">This admin account has been suspended. Please contact the super admin.</p>
    <?php elseif (($_GET['notice'] ?? '') === 'removed'): ?>
        <p class="error">This admin account no longer exists.</p>
    <?php elseif (isset($_GET['error'])): ?>
        <p class="error">Invalid admin email or password.</p>
    <?php endif; ?>

    <!-- Form sends the email and password to admin_login_process.php -->
    <form action="admin_login_process.php" method="POST">

        <label>Admin Email</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <button type="submit" class="btn">Login as Admin</button>

    </form>

</section>

<!-- Show/hide password eye button -->
<script src="password_toggle.js"></script>
</body>
</html>