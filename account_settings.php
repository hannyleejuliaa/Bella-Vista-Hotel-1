<?php

// "Change Information" page: lets a logged-in user change their name or password.
session_start();

// Only logged-in users may use this page
// Only logged-in users may use this page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Load the database and the shared password rules
include __DIR__ . "/database.php";
include __DIR__ . "/password_rules.php";

$userId = (int) $_SESSION['user_id'];

// Security token (CSRF) for the forms, and any success/error message saved from the last submit
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
$flash = $_SESSION['account_flash'] ?? null;
unset($_SESSION['account_flash']);

// A form was submitted: find out which one (name or password)
// ---- Change name / change password ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['account_action'])) {
    $action = $_POST['account_action'];
    $result = ['section' => $action, 'ok' => false, 'msg' => 'Something went wrong. Please try again.'];

    // Reject the request if the security token does not match
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $result['msg'] = 'Your session expired. Please try again.';
    // CHANGE NAME: clean up and validate first, middle and last name
    } elseif ($action === 'name') {
        $nameRe  = '/^\p{L}[\p{L} .\'\-]+$/u';
        $first   = trim(preg_replace('/\s+/', ' ', (string) ($_POST['first_name'] ?? '')));
        $middle  = trim(preg_replace('/\s+/', ' ', (string) ($_POST['middle_name'] ?? '')));
        $last    = trim(preg_replace('/\s+/', ' ', (string) ($_POST['surname'] ?? '')));
        $name    = trim(implode(' ', array_filter([$first, $middle, $last], 'strlen')));

        if ($first === '') {
            $result['msg'] = 'Please add your first name. Example: Juan';
        } elseif (!preg_match($nameRe, $first)) {
            $result['msg'] = 'Please enter a valid first name. Example: Juan';
        } elseif ($middle !== '' && !preg_match($nameRe, $middle)) {
            $result['msg'] = 'Please enter a valid middle name, or leave it blank. Example: Santos';
        } elseif ($last === '') {
            $result['msg'] = 'Please add your surname. Example: Dela Cruz';
        } elseif (!preg_match($nameRe, $last)) {
            $result['msg'] = 'Please enter a valid surname. Example: Dela Cruz';
        } elseif (mb_strlen($name) > 100) {
            $result['msg'] = 'Your full name is too long (100 characters at most).';
        } else {
            // All good: save the new name in the database and session
            $stmt = $conn->prepare("UPDATE users SET fullname = ? WHERE user_id = ?");
            $stmt->bind_param("si", $name, $userId);
            $stmt->execute();
            $_SESSION['fullname'] = $name;
            $result = ['section' => 'name', 'ok' => true, 'msg' => 'Your name has been updated.'];
        }
    // CHANGE PASSWORD: read the three password boxes
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        // Get the current stored (hashed) password
        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        // Check the current password, the new password rules, the confirmation and that it is really new
        if (!$row || !password_verify($current, $row['password'])) {
            $result['msg'] = 'Your current password is incorrect.';
        } elseif ($pwError = password_rule_error($new)) {
            $result['msg'] = 'New password: ' . $pwError;
        } elseif ($new !== $confirm) {
            $result['msg'] = 'The new passwords do not match.';
        } elseif ($new === $current) {
            $result['msg'] = 'The new password must be different from your current password.';
        } else {
            // All good: hash the new password and save it
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $stmt->bind_param("si", $hash, $userId);
            $stmt->execute();
            $result = ['section' => 'password', 'ok' => true, 'msg' => 'Your password has been changed.'];
        }
    }

    // Save the result message and reload the page (prevents re-submitting the form)
    $_SESSION['account_flash'] = $result;
    header("Location: account_settings.php");
    exit;
}

// Current details
// Get the user's current name and email
$stmt = $conn->prepare("SELECT fullname, email FROM users WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// If the account no longer exists, log the visitor out
if (!$user) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

// Split the saved full name so it can be shown in the three boxes:
// first word = first name, last word = surname, anything in between = middle name
$parts = preg_split('/\s+/', trim($user['fullname']));
$firstVal  = $parts[0] ?? '';
$lastVal   = count($parts) > 1 ? $parts[count($parts) - 1] : '';
$middleVal = count($parts) > 2 ? implode(' ', array_slice($parts, 1, -1)) : '';

// Pick which message belongs to which form
$nameMsg = ($flash && $flash['section'] === 'name') ? $flash : null;
$passMsg = ($flash && $flash['section'] === 'password') ? $flash : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Page layout -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Information | Bella Vista</title>
    <!-- Main stylesheet and music script -->
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
    <!-- Styles for this page -->
    <link rel="stylesheet" href="account_settings.css?v=<?php echo filemtime(__DIR__ . '/account_settings.css'); ?>">
</head>
<body>

<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Account settings section -->
<section class="account">

    <h1>Change Information</h1>
    <p class="acct-intro">Update your name or change your password.</p>

    <!-- Box 1: change name (three boxes: first, middle, surname) -->
    <div class="account-box acct-card">
        <h2>Change name</h2>
        <p class="acct-sub">This is the name shown on your reservations.</p>
        <?php if ($nameMsg): ?>
            <p class="acct-msg <?php echo $nameMsg['ok'] ? 'ok' : 'err'; ?>" role="alert"><?php echo htmlspecialchars($nameMsg['msg']); ?></p>
        <?php endif; ?>
        <form class="acct-form" method="post" action="account_settings.php">
            <input type="hidden" name="account_action" value="name">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
            <div class="acct-grid">
                <div class="acct-field">
                    <label for="acct_first">First Name</label>
                    <input type="text" id="acct_first" name="first_name" maxlength="60" required placeholder="Juan" autocomplete="given-name" value="<?php echo htmlspecialchars($firstVal); ?>">
                </div>
                <div class="acct-field">
                    <label for="acct_middle">Middle Name <span class="opt">(optional)</span></label>
                    <input type="text" id="acct_middle" name="middle_name" maxlength="60" placeholder="Santos" autocomplete="additional-name" value="<?php echo htmlspecialchars($middleVal); ?>">
                </div>
                <div class="acct-field">
                    <label for="acct_surname">Surname</label>
                    <input type="text" id="acct_surname" name="surname" maxlength="60" required placeholder="Dela Cruz" autocomplete="family-name" value="<?php echo htmlspecialchars($lastVal); ?>">
                </div>
            </div>
            <button type="submit" class="btn">Save name</button>
        </form>
    </div>

    <!-- Box 2: change password (current, new, confirm) -->
    <div class="account-box acct-card">
        <h2>Change password</h2>
        <p class="acct-sub">Enter your current password, then choose a new one.</p>
        <?php if ($passMsg): ?>
            <p class="acct-msg <?php echo $passMsg['ok'] ? 'ok' : 'err'; ?>" role="alert"><?php echo htmlspecialchars($passMsg['msg']); ?></p>
        <?php endif; ?>
        <form class="acct-form" method="post" action="account_settings.php">
            <input type="hidden" name="account_action" value="password">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
            <div class="acct-stack">
                <div class="acct-field">
                    <label for="acct_current">Current password</label>
                    <input type="password" id="acct_current" name="current_password" required>
                </div>
                <div class="acct-field">
                    <label for="acct_new">New password</label>
                    <input type="password" id="acct_new" name="new_password" minlength="9" pattern="<?php echo PASSWORD_PATTERN; ?>" title="<?php echo htmlspecialchars(PASSWORD_HINT); ?>" required>
                    <small class="field-hint"><?php echo htmlspecialchars(PASSWORD_HINT); ?></small>
                </div>
                <div class="acct-field">
                    <label for="acct_confirm">Confirm new password</label>
                    <input type="password" id="acct_confirm" name="confirm_password" required>
                </div>
            </div>
            <button type="submit" class="btn">Save password</button>
        </form>
    </div>

    <!-- Link back to the account page -->
    <p class="account-links">
        <a class="btn" href="user_page.php">Back to My Account</a>
    </p>

</section>

<!-- Show/hide password button and chat assistant -->
<script src="password_toggle.js"></script>
<script src="chatbot.js"></script>
</body>
</html>