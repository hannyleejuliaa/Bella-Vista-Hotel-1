<?php
// Admin Accounts page (super admin only): create, suspend, reactivate and delete admin accounts.
require_once __DIR__ . "/admin_layout.php";
require_once __DIR__ . "/password_rules.php";
require_super_admin();   // only the super admin may manage admin accounts

// $error = message shown on the page; $form = values typed in the create form (kept if there is an error)
$error = '';
$form  = ['first_name' => '', 'middle_name' => '', 'surname' => '', 'email' => ''];

// A form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Reject the request if the security token (CSRF) does not match
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Please try again.';
    } else {
        // Which button was pressed, and who is doing it (for the activity log)
        $action = $_POST['action'] ?? '';
        $meId   = (int) $_SESSION['admin_id'];
        $meName = (string) $_SESSION['admin_name'];

        /* ---------- CREATE an admin account ---------- */
        if ($action === 'create') {
            // Clean each name part (trim and collapse repeated spaces)
            // Clean each name part (trim and collapse repeated spaces)
            $clean  = fn($v) => trim(preg_replace('/\s+/u', ' ', (string) $v));
            $first  = $clean($_POST['first_name'] ?? '');
            $middle = $clean($_POST['middle_name'] ?? '');
            $last   = $clean($_POST['surname'] ?? '');
            // Stored as one value in admins.fullname; middle name is skipped when blank
            // Stored as one value in admins.fullname; middle name is skipped when blank
            $name   = implode(' ', array_filter([$first, $middle, $last], 'strlen'));
            $email = strtolower(trim($_POST['email'] ?? ''));
            $pass  = $_POST['password'] ?? '';
            $pass2 = $_POST['password2'] ?? '';
            $form  = ['first_name' => $first, 'middle_name' => $middle, 'surname' => $last, 'email' => $email];
            // Allowed name characters: letters (including ñ), spaces, periods, apostrophes and hyphens
            // Letters (including ñ), spaces, periods, apostrophes and hyphens
            $namePattern = "/^\p{L}[\p{L}\p{M} .'-]*$/u";

            // Validate names, email, passwords (matching and following the shared password rules)
            if ($first === '' || $last === '') {
                $error = 'First name and surname are required.';
            } elseif (!preg_match($namePattern, $first) || !preg_match($namePattern, $last)
                      || ($middle !== '' && !preg_match($namePattern, $middle))) {
                $error = 'Names can only use letters, spaces, periods, apostrophes and hyphens.';
            } elseif (mb_strlen($name) > 100) {
                $error = 'The complete name must be 100 characters or less.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
                $error = 'Please enter a valid email address.';
            } elseif ($pass !== $pass2) {
                $error = 'The two passwords do not match.';
            } elseif (($ruleError = password_rule_error($pass)) !== null) {
                $error = $ruleError;
            } else {
                // The email must not belong to a super admin or to an existing admin
                $isSuperEmail = false;
                foreach (SUPERADMIN_ACCOUNTS as [, $superEmail]) {
                    if (strtolower($superEmail) === $email) $isSuperEmail = true;
                }

                $stmt = $conn->prepare("SELECT admin_id FROM admins WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $exists = $stmt->get_result()->fetch_assoc();

                if ($isSuperEmail || $exists) {
                    $error = 'That email address is already used by another admin account.';
                } else {
                    // All good: hash the password and add the new admin
                    $hash = password_hash($pass, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO admins (fullname, email, password, suspended) VALUES (?, ?, ?, 0)");
                    $stmt->bind_param("sss", $name, $email, $hash);

                    if ($stmt->execute()) {
                        // Record it in the activity log and show a message
                        admin_log($conn, $meId, $meName, 'Account', "Created admin account: $name ($email)");
                        $_SESSION['admin_flash'] = "Admin account for $name was created.";
                        header("Location: admin_accounts.php");
                        exit;
                    }
                    $error = 'The account could not be created (database error).';
                }
            }

        // SUSPEND / REACTIVATE / DELETE: find the admin first
        /* ---------- SUSPEND / REACTIVATE / DELETE ---------- */
        } elseif (in_array($action, ['suspend', 'unsuspend', 'delete'], true)) {
            $id = (int) ($_POST['admin_id'] ?? 0);

            $stmt = $conn->prepare("SELECT admin_id, fullname, email FROM admins WHERE admin_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $target = $stmt->get_result()->fetch_assoc();

            if (!$target) {
                $error = 'That admin account no longer exists.';
            // Suspend: the admin cannot log in and is shown as offline
            } elseif ($action === 'suspend') {
                $stmt = $conn->prepare("UPDATE admins SET suspended = 1 WHERE admin_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                admin_presence($conn, $id, false);
                admin_log($conn, $meId, $meName, 'Account', "Suspended admin account: {$target['fullname']} ({$target['email']})");
                $_SESSION['admin_flash'] = "{$target['fullname']} was suspended and can no longer log in.";
                header("Location: admin_accounts.php");
                exit;
            // Reactivate: the admin can log in again
            } elseif ($action === 'unsuspend') {
                $stmt = $conn->prepare("UPDATE admins SET suspended = 0 WHERE admin_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                admin_log($conn, $meId, $meName, 'Account', "Reactivated admin account: {$target['fullname']} ({$target['email']})");
                $_SESSION['admin_flash'] = "{$target['fullname']} was reactivated and can log in again.";
                header("Location: admin_accounts.php");
                exit;
            // Delete: remove the admin and their online status
            } else { // delete
                $stmt = $conn->prepare("DELETE FROM admins WHERE admin_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt = $conn->prepare("DELETE FROM admin_presence WHERE admin_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                admin_log($conn, $meId, $meName, 'Account', "Deleted admin account: {$target['fullname']} ({$target['email']})");
                $_SESSION['admin_flash'] = "{$target['fullname']}'s admin account was deleted.";
                header("Location: admin_accounts.php");
                exit;
            }
        }
    }
}

// Message saved by the last action (shown once)
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// Get all admin accounts for the table
$admins = $conn->query("SELECT admin_id, fullname, email, suspended FROM admins ORDER BY admin_id");

// Draw the admin header
admin_header('admins', 'Admin Accounts');
?>
<!-- Styles for this page -->
<style>
.acc-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; align-items: end; }
.acc-form label { display: block; margin-bottom: 6px; font-size: .85rem; font-weight: 700; color: var(--forest); }
.acc-form input { width: 100%; box-sizing: border-box; padding: 10px 16px; font: inherit; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; outline: none; }
.acc-form input:focus { border-color: var(--sage); box-shadow: 0 0 0 3px rgba(135,155,116,.25); }
.acc-form button { padding: 11px 26px; font: inherit; font-weight: 700; color: var(--paper); background: var(--forest); border: 0; border-radius: 999px; cursor: pointer; }
.acc-form button:hover { background: #2b4033; }
.acc-hint { margin: 12px 0 0; font-size: .82rem; color: var(--muted); }
.acc-error { margin-bottom: 18px; padding: 12px 18px; color: #8a2d2d; background: #fdf3f3; border: 1px solid #e3b5b5; border-left: 5px solid #b43c3c; border-radius: 14px; font-weight: 600; }
.acc-row-suspended td { opacity: .72; }
.acc-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.acc-modal { position: fixed; inset: 0; margin: auto; height: fit-content; width: min(400px, calc(100% - 32px)); padding: 28px; text-align: center; color: var(--forest); background: var(--paper); border: 1px solid var(--line); border-radius: 22px; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.acc-modal::backdrop { background: rgba(25,38,30,.55); }
.acc-modal h3 { margin: 0 0 10px; font-size: 1.3rem; overflow-wrap: anywhere; }
.acc-modal p { margin: 0 0 22px; line-height: 1.5; color: var(--muted); }
.acc-modal-buttons { display: flex; justify-content: center; gap: 10px; }
.acc-modal button { padding: 10px 24px; font: inherit; font-weight: 700; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; cursor: pointer; }
.acc-modal .acc-yes { color: var(--paper); background: var(--forest); border-color: var(--forest); }
.acc-modal.is-delete .acc-yes { color: #fff; background: #8a2d2d; border-color: #8a2d2d; }
.admin-flash.acc-toast { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 1000; width: max-content; max-width: calc(100% - 32px); margin: 0; box-shadow: 0 10px 30px rgba(0,0,0,.18); }
.acc-pass { position: relative; }
.acc-pass .acc-hint { display: none; position: absolute; top: calc(100% + 8px); left: 0; right: 0; z-index: 20; margin: 0; padding: 10px 14px; line-height: 1.45; background: #fff; border: 1.5px solid var(--line); border-radius: 14px; box-shadow: 0 10px 24px rgba(0,0,0,.14); }
.acc-pass:focus-within .acc-hint { display: block; }
</style>

<!-- Success message (toast) and error message -->
<?php if ($flash): ?>
    <div class="admin-flash acc-toast" role="status"><?php echo h($flash); ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="acc-error"><?php echo h($error); ?></div>
<?php endif; ?>

<!-- Box with the "Create admin account" form -->
<div class="account-box">
    <h2>Create admin account</h2>
    <form method="POST" class="acc-form" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
        <input type="hidden" name="action" value="create">
        <div>
            <label for="accFirst">First name</label>
            <input type="text" id="accFirst" name="first_name" value="<?php echo h($form['first_name']); ?>" maxlength="50" required>
        </div>
        <div>
            <label for="accMiddle">Middle name (optional)</label>
            <input type="text" id="accMiddle" name="middle_name" value="<?php echo h($form['middle_name']); ?>" maxlength="50">
        </div>
        <div>
            <label for="accLast">Surname</label>
            <input type="text" id="accLast" name="surname" value="<?php echo h($form['surname']); ?>" maxlength="50" required>
        </div>
        <div>
            <label for="accEmail">Email</label>
            <input type="email" id="accEmail" name="email" value="<?php echo h($form['email']); ?>" maxlength="100" required>
        </div>
        <div class="acc-pass">
            <label for="accPass">Password</label>
            <input type="password" id="accPass" name="password" pattern="<?php echo h(PASSWORD_PATTERN); ?>" aria-describedby="accPassHint" required>
            <p class="acc-hint" id="accPassHint"><?php echo h(PASSWORD_HINT); ?></p>
        </div>
        <div>
            <label for="accPass2">Confirm password</label>
            <input type="password" id="accPass2" name="password2" required>
        </div>
        <div>
            <button type="submit">Create admin</button>
        </div>
    </form>
</div>

<!-- Box with the table of all admin accounts and their action buttons -->
<div class="account-box" style="margin-top: 26px;">
    <h2>Admin Accounts <small class="count-note"><?php echo $admins->num_rows; ?> found</small></h2>
    <div class="table-wrap">
    <table class="booking-table">
        <tr><th>ID</th><th>Name</th><th>Email</th><th>Status</th><th>Actions</th></tr>
        <?php while ($a = $admins->fetch_assoc()): ?>
        <?php $isSuspended = (int) $a['suspended'] === 1; ?>
        <tr class="<?php echo $isSuspended ? 'acc-row-suspended' : ''; ?>">
            <td><?php echo (int) $a['admin_id']; ?></td>
            <td><?php echo h($a['fullname']); ?></td>
            <td><?php echo h($a['email']); ?></td>
            <td>
                <!-- Status badge: Suspended or Active -->
                <?php if ($isSuspended): ?>
                    <span class="badge badge-Cancelled">Suspended</span>
                <?php else: ?>
                    <span class="badge badge-Confirmed">Active</span>
                <?php endif; ?>
            </td>
            <td>
                <!-- Suspend / Reactivate and Delete buttons -->
                <div class="acc-actions">
                    <form method="POST" class="act-form">
                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                        <input type="hidden" name="admin_id" value="<?php echo (int) $a['admin_id']; ?>">
                        <?php if ($isSuspended): ?>
                            <input type="hidden" name="action" value="unsuspend">
                            <button type="submit" class="act-btn act-accept">Reactivate</button>
                        <?php else: ?>
                            <input type="hidden" name="action" value="suspend">
                            <button type="submit" class="act-btn act-complete"
                                data-confirm="Suspend <?php echo h($a['fullname']); ?>?">Suspend</button>
                        <?php endif; ?>
                    </form>
                    <form method="POST" class="act-form">
                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                        <input type="hidden" name="admin_id" value="<?php echo (int) $a['admin_id']; ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="act-btn act-delete"
                            data-confirm="Delete <?php echo h($a['fullname']); ?>?">Delete</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
    </div>
    <p><small>Only the super admin can create, suspend or delete admin accounts. A suspended admin is signed out immediately and cannot log in until reactivated. Activity for deleted admins stays in the Activity Logs.</small></p>
</div>

<!-- Popup that asks "are you sure?" before suspending or deleting -->
<dialog class="acc-modal" id="accModal" aria-labelledby="accModalTitle" aria-describedby="accModalText">
    <h3 id="accModalTitle"></h3>
    <p id="accModalText"></p>
    <div class="acc-modal-buttons">
        <button type="button" id="accModalNo">Cancel</button>
        <button type="button" id="accModalYes" class="acc-yes"></button>
    </div>
</dialog>

<!-- Script for the popup -->
<script>
// Styled popup that replaces the browser's confirm box
// Styled popup that replaces the browser's "localhost says" box
(function () {
    var modal = document.getElementById('accModal');
    var yes = document.getElementById('accModalYes');
    var pendingForm = null;

    // Clicking Suspend or Delete opens the popup instead of sending the form straight away
    document.querySelectorAll('[data-confirm]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var isDelete = btn.classList.contains('act-delete');
            pendingForm = btn.form;
            modal.classList.toggle('is-delete', isDelete);
            document.getElementById('accModalTitle').textContent = btn.dataset.confirm;
            document.getElementById('accModalText').textContent = isDelete
                ? 'This permanently removes the account and cannot be undone.'
                : 'They will be signed out and cannot log in until reactivated.';
            yes.textContent = isDelete ? 'Yes, delete' : 'Yes, suspend';
            yes.disabled = false;
            modal.showModal();
        });
    });

    // "Yes" sends the form
    yes.addEventListener('click', function () {
        yes.disabled = true;
        pendingForm.submit();
    });
    // "Cancel" closes the popup
    document.getElementById('accModalNo').addEventListener('click', function () {
        modal.close();
    });
    // Clicking the dark background also cancels
    modal.addEventListener('click', function (e) {
        var r = modal.getBoundingClientRect();
        if (e.target === modal && (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)) {
            modal.close();
        }
    });
})();
</script>

<!-- Script that keeps the scroll position after an action -->
<script>
// Stay at the same scroll position after suspend, reactivate or delete
// Stay at the same scroll position after suspend, reactivate or delete
(function () {
    var KEY = 'accScrollY';
    function remember() { sessionStorage.setItem(KEY, window.scrollY); }

    // Reactivate submits normally
    document.querySelectorAll('.act-form').forEach(function (form) {
        form.addEventListener('submit', remember);
    });
    // Suspend and delete submit from the popup
    document.getElementById('accModalYes').addEventListener('click', remember);

    var saved = sessionStorage.getItem(KEY);
    if (saved !== null) {
        sessionStorage.removeItem(KEY);
        window.addEventListener('load', function () {
            window.scrollTo({ top: Number(saved), behavior: 'instant' });
        });
    }

    // Hide the success message after 4 seconds
    var toast = document.querySelector('.acc-toast');
    if (toast) setTimeout(function () { toast.remove(); }, 4000);
})();
</script>

<!-- Page footer -->
<?php admin_footer(); ?>