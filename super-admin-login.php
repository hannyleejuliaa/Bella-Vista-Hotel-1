<?php
/* =========================================================
   SUPER ADMIN LOGIN  (hidden page - not linked anywhere)
   - Only reachable by typing this file's address.
   - Only accounts in SUPERADMIN_ACCOUNTS (admin_config.php) can sign in.
     Guests and regular admins can not use it.
   - After login the super admin uses the normal admin pages
     (dashboard, reservations, ...), because the session is the same.
   ========================================================= */
// Start the session and tell search engines not to index this hidden page
session_start();

header('X-Robots-Tag: noindex, nofollow');

// Load the database and admin settings, and create super admin tables if needed
include __DIR__ . "/database.php";
include __DIR__ . "/admin_config.php";
require_once __DIR__ . "/admin_log.php";

setup_super_admins($conn);

// Logged-in customers are not allowed here
// A logged-in guest/customer can not use this page
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: Homepage.php");
    exit;
}

// Already signed in: go to the dashboard
// Already signed in (super admin, or a regular admin who has no access here)
if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit;
}

// Brute-force protection: max wrong tries per IP address within the lock time
const SA_MAX_ATTEMPTS = 5;     // wrong tries allowed ...
const SA_LOCK_MINUTES = 15;    // ... per IP address in this many minutes

// Get this visitor's IP and count its recent failed attempts
$ip     = admin_ip();
$since  = date('Y-m-d H:i:s', time() - SA_LOCK_MINUTES * 60);
$error  = '';

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM super_admin_attempts WHERE ip_address = ? AND created_at >= ?");
$stmt->bind_param("ss", $ip, $since);
$stmt->execute();
$locked = (int) $stmt->get_result()->fetch_assoc()['c'] >= SA_MAX_ATTEMPTS;

// Form submitted
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Too many failed attempts: refuse to even check the password
    if ($locked) {
        $error = "Too many failed attempts. Please try again in " . SA_LOCK_MINUTES . " minutes.";

    } else {
        // Read the typed email and password
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        // Super admins live in their own table: guest and admin accounts can never match here
        // Look for a super admin with that email
        $stmt = $conn->prepare("SELECT super_admin_id, fullname, password FROM super_admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $sa = $stmt->get_result()->fetch_assoc();

        // Correct password: sign in
        if ($sa && password_verify($password, $sa['password'])) {

            session_regenerate_id(true);

            // Use the same session keys as normal admins so admin pages work for the super admin too
            // Same session keys as a normal admin, so every admin page works as-is.
            // The id is negative so it can never clash with a real admin's id.
            $_SESSION['admin_id']    = -((int) $sa['super_admin_id']);
            $_SESSION['admin_name']  = $sa['fullname'];
            $_SESSION['super_admin'] = true;

            // Clear this IP's failed attempts after a successful login
            $conn->query("DELETE FROM super_admin_attempts WHERE ip_address = '" . $conn->real_escape_string($ip) . "'");

            // Record the login and mark the super admin as online
            admin_log($conn, (int) $_SESSION['admin_id'], $sa['fullname'], 'Login', 'Signed in to the admin portal');
            admin_presence($conn, (int) $_SESSION['admin_id'], true);

            // Go to the dashboard
            header("Location: admin_dashboard.php");
            exit;
        }

        // Wrong login: save the failed attempt (used for the lockout)
        // Failed attempt: counted privately (not shown in the admins' Activity Logs)
        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO super_admin_attempts (ip_address, created_at) VALUES (?, ?)");
        $stmt->bind_param("ss", $ip, $now);
        $stmt->execute();

        $error = "Invalid email or password.";
    }
}
?>
<!-- Super admin login form (the page layout) -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Super Admin Login | Bella Vista</title>
    <link rel="stylesheet" href="Design.css">
</head>
<body>

<section class="form-section">

    <h1>Super Admin Login</h1>
    <p>Restricted access.</p>

    <!-- Show an error / lockout message if needed -->
    <?php if ($error !== ''): ?>
        <p class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php elseif ($locked): ?>
        <p class="error">Too many failed attempts. Please try again in <?php echo SA_LOCK_MINUTES; ?> minutes.</p>
    <?php endif; ?>

    <!-- Login form -->
    <form method="POST" autocomplete="off">

        <label>Email</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <button type="submit" class="btn">Login as Super Admin</button>

    </form>

</section>

<script src="password_toggle.js"></script>
</body>
</html>