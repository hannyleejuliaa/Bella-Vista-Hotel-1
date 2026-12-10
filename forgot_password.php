<?php
/* =========================================================
   forgot_password.php
   Reset a forgotten password with a PIN code sent by email.

   Step 1  the guest types the email address     -> a 6-digit PIN is emailed
   Step 2  the guest types the PIN               -> checked
   Step 3  the guest types a new password        -> saved, back to login

   Safety rules:
   - the PIN is stored hashed, never as plain text
   - the PIN works for 10 minutes and only 5 wrong tries
   - a new PIN can be requested only once every 60 seconds
   - the page never says whether an email is registered or not
   Uses the SMTP settings in booking_config.php (through mailer.php).
   ========================================================= */

// Start the session and load the database, the email sender and the shared password rules
session_start();

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/password_rules.php';

// Settings: PIN length, how long it works, wrong tries allowed, wait before a new PIN, and time to type the new password
const PIN_LENGTH         = 6;
const PIN_MINUTES        = 10;   // how long a PIN works
const PIN_MAX_TRIES      = 5;    // wrong PIN tries before it is locked
const PIN_RESEND_SECONDS = 60;   // wait time before asking for a new PIN
const VERIFIED_MINUTES   = 15;   // time allowed to type the new password after the PIN is accepted

// Table that remembers the (hashed) PIN of each email
/* ---------- table that remembers the PIN of each email ---------- */
$conn->query(
    "CREATE TABLE IF NOT EXISTS password_resets (
        email VARCHAR(100) NOT NULL PRIMARY KEY,
        pin_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        attempts TINYINT NOT NULL DEFAULT 0,
        last_sent_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

/* ---------- small helpers ---------- */
// Short helper: safely show text in HTML
function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

// Clears the reset progress from the session
function fp_reset_session(): void
{
    unset($_SESSION['fp_email'], $_SESSION['fp_step'], $_SESSION['fp_verified_at']);
}

// Seconds the guest still has to wait before a new PIN can be sent (0 = can send now)
// seconds the guest still has to wait before a new PIN can be sent (0 = can send now)
function resend_wait(mysqli $conn, string $email): int
{
    $stmt = $conn->prepare("SELECT TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS since FROM password_resets WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) return 0;
    return max(0, PIN_RESEND_SECONDS - (int) $row['since']);
}

// Builds the PIN email (subject, HTML and plain text)
function pin_email_parts(string $name, string $pin): array
{
    $n    = h($name);
    $mins = PIN_MINUTES;

    $html = '<div style="background:#f2ebd8;padding:20px 10px;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222">'
          . '<div style="max-width:480px;margin:0 auto;background:#fff;padding:26px;border-radius:10px;text-align:center">'
          . '<h2 style="margin:0 0 6px;color:#395442">Reset your password</h2>'
          . '<p style="margin:0 0 18px;color:#555">Hi ' . $n . ', use this PIN code to reset your Bella Vista Hotel password.</p>'
          . '<div style="display:inline-block;background:#e5e9cf;color:#395442;font-size:34px;font-weight:bold;letter-spacing:10px;padding:14px 22px 14px 32px;border-radius:10px">' . h($pin) . '</div>'
          . '<p style="margin:18px 0 4px;color:#555">This PIN works for <strong>' . $mins . ' minutes</strong>.</p>'
          . '<p style="margin:0;color:#777;font-size:13px">If you did not ask to reset your password, you can ignore this email. Your password will not change.</p>'
          . '<p style="margin:18px 0 0;color:#777;font-size:12px">Bella Vista Hotel &middot; Nasugbu, Batangas</p>'
          . '</div></div>';

    $text = "Bella Vista Hotel - Reset your password\n\n"
          . "Hi $name,\n\nYour PIN code is: $pin\n\n"
          . "It works for $mins minutes.\n"
          . "If you did not ask to reset your password, ignore this email. Your password will not change.\n";

    return ['Your Bella Vista Hotel password reset PIN: ' . $pin, $html, $text];
}

// Creates a PIN for the email and sends it
/* Creates a PIN for the email and sends it.
   Returns [bool ok, string error]. Unknown emails return ok = true (nothing is sent)
   so the page never reveals which emails have an account. */
function send_reset_pin(mysqli $conn, string $email): array
{
    $stmt = $conn->prepare("SELECT fullname, email FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    // Unknown emails look the same as known ones, so nobody can learn which emails have an account
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user) return [true, ''];

    // too soon after the last PIN: do not send another one (stops inbox spamming)
    if (resend_wait($conn, (string) $user['email']) > 0) return [true, ''];

    // Make a random PIN and store only its hash
    $pin     = str_pad((string) random_int(0, 10 ** PIN_LENGTH - 1), PIN_LENGTH, '0', STR_PAD_LEFT);
    $hash    = password_hash($pin, PASSWORD_DEFAULT);
    $account = (string) $user['email'];
    $mins    = PIN_MINUTES;

    $stmt = $conn->prepare(
        "REPLACE INTO password_resets (email, pin_hash, expires_at, attempts, last_sent_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL $mins MINUTE), 0, NOW())"
    );
    $stmt->bind_param("ss", $account, $hash);
    $stmt->execute();

    // Send the email; if it cannot be delivered, delete the PIN again
    [$subject, $html, $text] = pin_email_parts((string) $user['fullname'], $pin);
    [$ok, $err] = smtp_send($account, (string) $user['fullname'], $subject, $html, $text);

    if (!$ok) {
        // the PIN could not be delivered, so it is useless: remove it
        $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $stmt->bind_param("s", $account);
        $stmt->execute();
        return [false, $err];
    }
    return [true, ''];
}

// Page state: security token, messages and the typed email
/* ---------- page state ---------- */
if (empty($_SESSION['fp_csrf'])) $_SESSION['fp_csrf'] = bin2hex(random_bytes(16));

$error   = '';
$notice  = '';
$oldMail = '';

// A form was submitted: find out which button was pressed
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = (string) ($_POST['fp_action'] ?? '');

    // Check the security token
    if (!hash_equals($_SESSION['fp_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
        fp_reset_session();

    } elseif ($action === 'restart') {
        fp_reset_session();

    // ----- Step 1: send the PIN -----
    // Step 1: validate the email and send the PIN
    } elseif ($action === 'send') {
        $email   = trim((string) ($_POST['email'] ?? ''));
        $oldMail = $email;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address. Example: juan@gmail.com';
        } else {
            [$ok, $err] = send_reset_pin($conn, $email);
            if ($ok) {
                $_SESSION['fp_email'] = $email;
                $_SESSION['fp_step']  = 'pin';
                unset($_SESSION['fp_verified_at']);
            } else {
                $error = 'We could not send the email right now. Please try again in a moment.'
                       . (MAIL_SHOW_ERRORS ? ' (' . $err . ')' : '');
            }
        }

    // ----- send a new PIN -----
    // "Send a new PIN" (only allowed after the wait time)
    } elseif ($action === 'resend' && ($_SESSION['fp_step'] ?? '') === 'pin') {
        $email = (string) $_SESSION['fp_email'];
        $wait  = resend_wait($conn, $email);
        if ($wait > 0) {
            $error = "Please wait $wait second" . ($wait === 1 ? '' : 's') . ' before asking for a new PIN.';
        } else {
            [$ok, $err] = send_reset_pin($conn, $email);
            if ($ok) $notice = 'A new PIN was sent. The old PIN no longer works.';
            else     $error  = 'We could not send the email right now. Please try again in a moment.'
                             . (MAIL_SHOW_ERRORS ? ' (' . $err . ')' : '');
        }

    // ----- Step 2: check the PIN -----
    // Step 2: check the PIN (expired, too many tries, correct or wrong)
    } elseif ($action === 'verify' && ($_SESSION['fp_step'] ?? '') === 'pin') {
        $email = (string) $_SESSION['fp_email'];
        $pin   = preg_replace('/\D/', '', (string) ($_POST['pin'] ?? ''));

        if (strlen($pin) !== PIN_LENGTH) {
            $error = 'Please enter the ' . PIN_LENGTH . '-digit PIN from your email.';
        } else {
            $stmt = $conn->prepare("SELECT pin_hash, attempts, (expires_at < NOW()) AS expired FROM password_resets WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if (!$row || $row['expired']) {
                $error = 'This PIN is wrong or has expired. Please request a new one.';
            } elseif ((int) $row['attempts'] >= PIN_MAX_TRIES) {
                $error = 'Too many wrong tries. Please request a new PIN.';
            // Correct PIN: it works only once, go on to step 3
            } elseif (password_verify($pin, $row['pin_hash'])) {
                $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");   // the PIN works only once
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $_SESSION['fp_step']        = 'reset';
                $_SESSION['fp_verified_at'] = time();
            } else {
                // Wrong PIN: count the try and show how many are left
                $stmt = $conn->prepare("UPDATE password_resets SET attempts = attempts + 1 WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $left  = PIN_MAX_TRIES - ((int) $row['attempts'] + 1);
                $error = $left > 0
                    ? "That PIN is not correct. You have $left more " . ($left === 1 ? 'try' : 'tries') . '.'
                    : 'Too many wrong tries. Please request a new PIN.';
            }
        }

    // ----- Step 3: save the new password -----
    // Step 3: save the new password (checks time limit, password rules and confirmation)
    } elseif ($action === 'reset' && ($_SESSION['fp_step'] ?? '') === 'reset') {
        $email    = (string) $_SESSION['fp_email'];
        $new      = (string) ($_POST['new_password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');
        $verified = (int) ($_SESSION['fp_verified_at'] ?? 0);

        if (time() - $verified > VERIFIED_MINUTES * 60) {
            fp_reset_session();
            $error = 'Your time to set a new password ran out. Please start again.';
        } elseif ($pwError = password_rule_error($new)) {
            $error = $pwError;
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            // All good: hash and save the new password, then go to the login page
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hash, $email);
            $stmt->execute();

            fp_reset_session();
            $_SESSION['fp_csrf'] = bin2hex(random_bytes(16));
            header("Location: login.php?reset=success");
            exit;
        }
    }
}

/* ---------- what to show ---------- */
// What to show: which step the guest is on
$step      = $_SESSION['fp_step'] ?? 'email';
$mailShown = (string) ($_SESSION['fp_email'] ?? '');
$waitLeft  = ($step === 'pin' && $mailShown !== '') ? resend_wait($conn, $mailShown) : 0;
$csrf      = $_SESSION['fp_csrf'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | Bella Vista</title>
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
    <!-- Styles for this page -->
    <style>
        .form-section .pin-input { text-align: center; font-size: 1.8rem; font-weight: 700; letter-spacing: .5em; padding-left: calc(18px + .5em); }
        .fp-small   { margin: 24px 0 10px; font-size: .9rem; color: var(--muted); text-align: center; }
        .fp-inline  { margin: 0; }
        .fp-inline + .fp-inline { margin-top: 6px; }
        .fp-outline {
            display: block; width: 100%; padding: 12px 18px; font: inherit; font-weight: 700;
            color: var(--forest); background: transparent; border: 1.5px solid var(--forest);
            border-radius: 999px; cursor: pointer; transition: background .2s, color .2s;
        }
        .fp-outline:hover:not(:disabled) { background: var(--forest); color: var(--paper); }
        .fp-outline:disabled { color: var(--muted); border-color: var(--line); cursor: not-allowed; }
        .link-btn {
            display: block; margin: 8px auto 0; padding: 6px 10px; font: inherit; font-weight: 700;
            color: var(--forest); background: none; border: 0; text-decoration: underline; cursor: pointer;
        }
        .link-btn:hover { color: #2c4235; }
    </style>
</head>
<body>

<!-- Reset form section (the content changes with the step) -->
<section class="form-section">

<!-- Step 1: ask for the email address -->
<?php if ($step === 'email'): ?>

    <h1>Forgot Password?</h1>
    <p>Enter your email address and we will send you a PIN code to reset your password.</p>

    <?php if ($error): ?><p class="error" role="alert"><?php echo h($error); ?></p><?php endif; ?>

    <form method="POST" action="forgot_password.php">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="fp_action" value="send">

        <label for="email">Email Address</label>
        <input type="email" name="email" id="email" value="<?php echo h($oldMail); ?>" placeholder="juan@example.com" autocomplete="email" required autofocus>

        <button type="submit" class="btn">Send PIN Code</button>
    </form>

<!-- Step 2: type the PIN, request a new one or use a different email -->
<?php elseif ($step === 'pin'): ?>

    <h1>Enter Your PIN</h1>
    <p>We sent a <?php echo PIN_LENGTH; ?>-digit PIN to <strong><?php echo h($mailShown); ?></strong>. It works for <?php echo PIN_MINUTES; ?> minutes.</p>

    <?php if ($error): ?><p class="error" role="alert"><?php echo h($error); ?></p><?php endif; ?>
    <?php if ($notice): ?><p class="success" role="status"><?php echo h($notice); ?></p><?php endif; ?>

    <form method="POST" action="forgot_password.php">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="fp_action" value="verify">

        <label for="pin">PIN Code</label>
        <input type="text" name="pin" id="pin" class="pin-input" inputmode="numeric" pattern="[0-9]*"
               maxlength="<?php echo PIN_LENGTH; ?>" placeholder="------" autocomplete="one-time-code" required autofocus>

        <button type="submit" class="btn">Verify PIN</button>
    </form>

    <p class="fp-small">Did not get the email? Check your spam folder.</p>

    <form method="POST" action="forgot_password.php" class="fp-inline">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="fp_action" value="resend">
        <button type="submit" class="fp-outline" id="resendBtn" <?php echo $waitLeft > 0 ? 'disabled' : ''; ?>>
            Send a new PIN<span id="resendTimer"><?php echo $waitLeft > 0 ? " ($waitLeft)" : ''; ?></span>
        </button>
    </form>

    <form method="POST" action="forgot_password.php" class="fp-inline">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="fp_action" value="restart">
        <button type="submit" class="link-btn">Use a different email</button>
    </form>

<!-- Step 3: choose the new password -->
<?php else: /* reset */ ?>

    <h1>New Password</h1>
    <p>PIN accepted. Now choose a new password for your account.</p>

    <?php if ($error): ?><p class="error" role="alert"><?php echo h($error); ?></p><?php endif; ?>

    <form method="POST" action="forgot_password.php" id="resetForm">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="fp_action" value="reset">

        <label for="new_password">New Password</label>
        <input type="password" name="new_password" id="new_password" minlength="9" pattern="<?php echo PASSWORD_PATTERN; ?>" title="<?php echo h(PASSWORD_HINT); ?>" autocomplete="new-password" required autofocus>
        <small class="field-hint"><?php echo h(PASSWORD_HINT); ?></small>

        <label for="confirm_password">Confirm New Password</label>
        <input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password" required>
        <small class="field-err" id="matchErr" role="alert" hidden>Passwords do not match.</small>

        <button type="submit" class="btn">Save New Password</button>
    </form>

<?php endif; ?>

    <p><a href="login.php">Back to Login</a></p>

</section>

<!-- Page scripts -->
<script>
(function () {
    // PIN box: keep digits only
    // PIN box: keep digits only
    var pin = document.getElementById('pin');
    if (pin) pin.addEventListener('input', function () { pin.value = pin.value.replace(/\D/g, ''); });

    // Countdown on the "Send a new PIN" button
    // countdown on the "Send a new PIN" button
    var btn = document.getElementById('resendBtn'), tm = document.getElementById('resendTimer');
    if (btn && btn.disabled) {
        var left = <?php echo (int) $waitLeft; ?>;
        var t = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(t); btn.disabled = false; tm.textContent = ''; }
            else tm.textContent = ' (' + left + ')';
        }, 1000);
    }

    // New password: check that both boxes match before sending
    // new password: check that both boxes match before sending
    var form = document.getElementById('resetForm');
    if (form) form.addEventListener('submit', function (e) {
        var a = document.getElementById('new_password'), b = document.getElementById('confirm_password');
        var bad = a.value !== b.value;
        document.getElementById('matchErr').hidden = !bad;
        b.classList.toggle('is-invalid', bad);
        if (bad) { e.preventDefault(); b.focus(); }
    });
})();
</script>
<!-- Show/hide password button and chat assistant -->
<script src="password_toggle.js"></script>
<script src="chatbot.js"></script>
</body>
</html>