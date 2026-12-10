<?php
// Create Account page. Start the session.
session_start();
// Get error messages and previously typed values saved by register_process.php, then clear them
$errors = $_SESSION['register_errors'] ?? [];
$old    = $_SESSION['register_old'] ?? [];
unset($_SESSION['register_errors'], $_SESSION['register_old']);

// old(): previously typed value (safe to show); err(): error message for a field
function old($k) { global $old; return htmlspecialchars($old[$k] ?? '', ENT_QUOTES); }
function err($k)  { global $errors; return $errors[$k] ?? ''; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
   

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register | Bella Vista</title>

    <!-- Main stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <!-- Background music script -->
    <script src="music.js"></script>
</head>
<body>

<!-- Registration form section -->
<section class="form-section">

    <h1>Become a Member!</h1>

    <p>
        Register today and enjoy exclusive
        hotel promotions and discounts.
    </p>

    <!-- Registration form: sends data to register_process.php (browser checks are done by the script below) -->
    <form action="register_process.php" method="POST" id="registerForm" novalidate>

        <!-- General error message -->
        <?php if (err('general')): ?>
            <p class="error"><?php echo htmlspecialchars(err('general')); ?></p>
        <?php endif; ?>

        <!-- Name boxes: first, middle (optional) and last name -->
        <div class="name-row">
            <div>
                <label for="first_name">First Name</label>
                <input type="text" name="first_name" id="first_name" value="<?php echo old('first_name'); ?>" placeholder="Juan" autocomplete="given-name">
                <small class="field-err" id="first_nameErr" role="alert" <?php echo err('first_name') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('first_name')); ?></small>
            </div>
            <div>
                <label for="middle_name">Middle Name <span class="optional">(optional)</span></label>
                <input type="text" name="middle_name" id="middle_name" value="<?php echo old('middle_name'); ?>" placeholder="Santos" autocomplete="additional-name">
                <small class="field-err" id="middle_nameErr" role="alert" <?php echo err('middle_name') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('middle_name')); ?></small>
            </div>
            <div>
                <label for="last_name">Last Name</label>
                <input type="text" name="last_name" id="last_name" value="<?php echo old('last_name'); ?>" placeholder="Dela Cruz" autocomplete="family-name">
                <small class="field-err" id="last_nameErr" role="alert" <?php echo err('last_name') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('last_name')); ?></small>
            </div>
        </div>
        <small class="field-hint">Example: Juan (first name) Santos (middle name, optional) Dela Cruz (last name)</small>

        <!-- Email box -->
        <label for="email">Email Address</label>
        <input type="email" name="email" id="email" value="<?php echo old('email'); ?>" placeholder="juan@example.com" autocomplete="email">
        <small class="field-err" id="emailErr" role="alert" <?php echo err('email') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('email')); ?></small>

        <!-- Password box with the password rules -->
        <label for="password">Password</label>
        <input type="password" name="password" id="password" minlength="9" pattern="(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]{9,}" title="At least 9 characters with 1 capital letter and 1 number. Letters and numbers only, no spaces or special characters." required>
        <small class="field-hint">At least 9 characters, 1 capital letter and 1 number. Letters and numbers only (no spaces or special characters).</small>
        <small class="field-err" id="passwordErr" role="alert" <?php echo err('password') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('password')); ?></small>

        <!-- Confirm password box -->
        <label for="confirm_password">Confirm Password</label>
        <input type="password" name="confirm_password" id="confirm_password" required>
        <small class="field-err" id="confirm_passwordErr" role="alert" <?php echo err('confirm_password') ? '' : 'hidden'; ?>><?php echo htmlspecialchars(err('confirm_password')); ?></small>

        <!-- Create Account button -->
        <button type="submit" class="btn">
            Create Account
        </button>

    </form>

    <!-- Links to login and homepage -->
    <p>Already have an account?</p>

    <p><a href="login.php">Login Here</a></p>

    <p>
        <a href="Homepage.php">Back to Homepage</a>
    </p>

</section>


<!-- Live form validation (shows errors as the user types) -->
<script>
(function () {
    var form  = document.getElementById('registerForm');
    var first = document.getElementById('first_name');
    var mid   = document.getElementById('middle_name');
    var last  = document.getElementById('last_name');
    var email = document.getElementById('email');
    var pw    = document.getElementById('password');
    var cpw   = document.getElementById('confirm_password');

    // Allowed name format and email format
    var NAME_RE  = /^[\p{L}][\p{L} .'\-]*$/u;
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.com$/i;

    // Shows or hides the error message under a field; returns true if the field is valid
    function show(input, msg) {
        var err = document.getElementById(input.id + 'Err');
        err.textContent = msg;
        err.hidden = !msg;
        input.classList.toggle('is-invalid', !!msg);
        return !msg;
    }
    // Check functions, one per field
    function checkFirst() {
        var v = first.value.trim();
        if (v === '') return show(first, 'Please add your first name. Example: Juan');
        if (v.length < 2 || !NAME_RE.test(v)) return show(first, 'Please enter a valid first name. Example: Juan');
        return show(first, '');
    }
    function checkMid() {
        var v = mid.value.trim();
        if (v === '') return show(mid, '');
        if (v.length < 2 || !NAME_RE.test(v)) return show(mid, 'Please enter a valid middle name, or leave it blank. Example: Santos');
        return show(mid, '');
    }
    function checkLast() {
        var v = last.value.trim();
        if (v === '') return show(last, 'Please add your last name. Example: Dela Cruz');
        if (v.length < 2 || !NAME_RE.test(v)) return show(last, 'Please enter a valid last name. Example: Dela Cruz');
        return show(last, '');
    }
    function checkEmail() {
        if (!EMAIL_RE.test(email.value.trim())) {
            return show(email, 'Please enter a valid email address ending in .com. Example: juan@gmail.com');
        }
        return show(email, '');
    }
    // Password must follow the same rules as in password_rules.php
    function checkPw() {
        var v = pw.value;
        if (/\s/.test(v)) return show(pw, 'Password must not contain spaces.');
        if (/[^A-Za-z0-9]/.test(v)) return show(pw, 'Password can only use letters and numbers. No special characters.');
        if (v.length < 9) return show(pw, 'Password must be at least 9 characters.');
        if (!/[A-Z]/.test(v)) return show(pw, 'Password needs at least 1 capital letter.');
        if (!/[0-9]/.test(v)) return show(pw, 'Password needs at least 1 number.');
        return show(pw, '');
    }
    function checkCpw() {
        if (cpw.value !== pw.value || cpw.value === '') return show(cpw, 'Passwords do not match.');
        return show(cpw, '');
    }

    // Check each field when the user leaves it
    first.addEventListener('blur', checkFirst);
    mid.addEventListener('blur', checkMid);
    last.addEventListener('blur', checkLast);
    email.addEventListener('blur', checkEmail);
    pw.addEventListener('blur', checkPw);
    cpw.addEventListener('blur', checkCpw);

    // On submit: trim spaces, check every field, stop sending if something is wrong
    form.addEventListener('submit', function (e) {
        first.value = first.value.trim();
        mid.value   = mid.value.trim();
        last.value  = last.value.trim();
        email.value = email.value.trim();

        var fields = [first, mid, last, email, pw, cpw];
        var ok = [checkFirst(), checkMid(), checkLast(), checkEmail(), checkPw(), checkCpw()].every(Boolean);
        if (!ok) {
            e.preventDefault();
            fields.some(function (el) {
                if (el.classList.contains('is-invalid')) { el.focus(); return true; }
            });
        }
    });
})();
</script>
<!-- Show/hide password button and chat assistant -->
<script src="password_toggle.js"></script>
<script src="chatbot.js"></script>
</body>
</html>