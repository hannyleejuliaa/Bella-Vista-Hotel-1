<?php

// Logs an admin out. Resume the session first.
session_start();

// Remember if this was the super admin (they get redirected elsewhere later)
$wasSuper = !empty($_SESSION['super_admin']);

// If an admin was actually signed in, record the logout
if (isset($_SESSION['admin_id'])) {
    require_once __DIR__ . "/database.php";
    require_once __DIR__ . "/admin_log.php";

    // Save "Logout" in the activity log
    admin_log($conn, (int) $_SESSION['admin_id'], (string) ($_SESSION['admin_name'] ?? 'Admin'), 'Logout', 'Signed out of the admin portal');
    // Mark the admin as offline
    admin_presence($conn, (int) $_SESSION['admin_id'], false);
}

// Remove all admin login data from the session
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['super_admin'], $_SESSION['csrf']);

// Super admin goes back to the super admin login page
if ($wasSuper) {
    require_once __DIR__ . "/admin_config.php";
    header("Location: " . SUPERADMIN_LOGIN_URL);
    exit;
}

// Regular admins go back to the normal admin login page
header("Location: admin_login.php");
exit;

?>