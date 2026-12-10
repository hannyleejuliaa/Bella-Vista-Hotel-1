<?php
// Reservations page: list, search and manage every reservation. Load the admin layout, booking helpers and the email sender.
require_once __DIR__ . "/admin_layout.php";
require_once __DIR__ . "/booking_lib.php";
require_once __DIR__ . "/mailer.php";          // emails the invoice to the guest
// Make sure the deposit columns exist
ensure_deposit_columns($conn);
// Make sure the table of guest proofs of payment exists
ensure_proof_table($conn);

/* ---------- Accept / Cancel / Complete ---------- */
// Allowed moves: what status can an admin change a reservation TO, from each current status
// Each action name with the new status and the statuses it may start from
const STATUS_ACTIONS = [
    'accept'   => ['Confirmed', ['Pending']],
    'cancel'   => ['Cancelled', ['Pending', 'Confirmed']],
    'complete' => ['Completed', ['Confirmed']],
];

// A button was pressed (POST): work out which reservation and action
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id     = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    // Remember the current filters so the admin returns to the same list
    // Go back to the same filtered list afterwards
    $back = "admin_reservations.php";
    $qs = [];
    foreach (['status', 'q', 'month', 'date', 'from', 'to'] as $k) {
        if (!empty($_POST['f_' . $k])) $qs[$k] = $_POST['f_' . $k];
    }
    if ($qs) $back .= '?' . http_build_query($qs);

    // DELETE: permanently removes the reservation and its related rows
    // Delete: permanently removes the reservation (and its payment / invoice rows) from the database
    if (
        hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '') &&
        $id && $action === 'delete'
    ) {
        // Remember the reservation's details for the activity log
        $stmt = $conn->prepare("SELECT fullname, COALESCE(status, 'Pending') AS s, total_amount FROM reservations WHERE reservation_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $old = $stmt->get_result()->fetch_assoc();

        if (!$old) {
            $_SESSION['admin_flash'] = "Reservation #$id no longer exists.";
        } else {
            try {
                // Use a transaction so everything is deleted together or not at all
                $conn->begin_transaction();

                // child tables first (their foreign keys point at the reservation)
                foreach (['payments', 'invoices', 'payment_proofs', 'invoice_codes'] as $child) {
                    $exists = $conn->query("SHOW TABLES LIKE '$child'");
                    if ($exists && $exists->num_rows > 0) {
                        $d = $conn->prepare("DELETE FROM $child WHERE reservation_id = ?");
                        $d->bind_param("i", $id);
                        $d->execute();
                    }
                }

                // Delete the reservation itself
                $d = $conn->prepare("DELETE FROM reservations WHERE reservation_id = ?");
                $d->bind_param("i", $id);
                $d->execute();
                $gone = $d->affected_rows > 0;

                $conn->commit();

                if ($gone) {
                    $_SESSION['admin_flash'] = "Reservation #$id ({$old['fullname']}) was deleted from the database.";
                    admin_log($conn, (int) $_SESSION['admin_id'], $_SESSION['admin_name'], 'Reservation',
                        "Deleted reservation #$id of {$old['fullname']} (status was {$old['s']}, total PHP " . number_format((float) $old['total_amount'], 2) . ")");
                } else {
                    $_SESSION['admin_flash'] = "Reservation #$id could not be deleted.";
                }
            } catch (Throwable $e) {
                try { $conn->rollback(); } catch (Throwable $e2) {}
                $_SESSION['admin_flash'] = "Reservation #$id could not be deleted (database error).";
            }
        }

        header("Location: " . $back);
        exit;
    }

    // SECURITY DEPOSIT: after check-out the admin either refunds it (no damages) or withholds it (damages)
    // Security deposit: after check-out the admin either refunds it (no damages) or withholds it (damages)
    if (
        hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '') &&
        $id && in_array($action, ['refund', 'withhold'], true)
    ) {
        $newDep = $action === 'refund' ? 'Refunded' : 'Withheld';
        $stmt = $conn->prepare(
            "UPDATE reservations SET deposit_status = ?
             WHERE reservation_id = ? AND status = 'Completed'
               AND deposit_status = 'Held' AND security_deposit > 0"
        );
        $stmt->bind_param("si", $newDep, $id);
        $stmt->execute();
        $_SESSION['admin_flash'] = $stmt->affected_rows > 0
            ? "Security deposit of reservation #$id marked as $newDep."
            : "Security deposit of reservation #$id could not be changed.";
        if ($stmt->affected_rows > 0) {
            admin_log($conn, (int) $_SESSION['admin_id'], $_SESSION['admin_name'], 'Reservation', "Security deposit of reservation #$id marked as $newDep");
        }

        header("Location: " . $back);
        exit;
    }

    // ACCEPT / CANCEL / COMPLETE: change the reservation status (only allowed moves)
    if (
        hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '') &&
        $id && isset(STATUS_ACTIONS[$action])
    ) {
        [$newStatus, $fromStatuses] = STATUS_ACTIONS[$action];

        // Get the current status
        $stmt = $conn->prepare("SELECT COALESCE(status, 'Pending') AS s FROM reservations WHERE reservation_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        // Allowed: update the status
        if ($row && in_array($row['s'], $fromStatuses, true)) {
            $stmt = $conn->prepare("UPDATE reservations SET status = ? WHERE reservation_id = ?");
            $stmt->bind_param("si", $newStatus, $id);
            $stmt->execute();
            $_SESSION['admin_flash'] = "Reservation #$id is now $newStatus.";

            // Accepted: the guest automatically gets the Confirmed invoice by email
            // Accepted -> the guest automatically gets the Confirmed invoice by email
            if ($newStatus === 'Confirmed') {
                [$mailOk, $mailMsg] = send_confirmation_email($conn, $id);
                if ($mailOk)       $_SESSION['admin_flash'] .= ' The invoice was emailed to the guest.';
                elseif ($mailMsg)  $_SESSION['admin_flash'] .= ' (Email not sent: ' . $mailMsg . ')';
            }
            // Record the change in the activity log
            admin_log($conn, (int) $_SESSION['admin_id'], $_SESSION['admin_name'], 'Reservation', "Changed reservation #$id from {$row['s']} to $newStatus");
        } else {
            $_SESSION['admin_flash'] = "Reservation #$id could not be changed (its status is already " . ($row['s'] ?? 'unknown') . ").";
        }
    }

    // Reload the page (same filters) so the form is not sent twice
    header("Location: " . $back);
    exit;
}

// Message from the last action (shown once)
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// Counts for the stat cards (total, pending, confirmed, completed, cancelled)
/* ---------- Counts for the stat cards ---------- */
$c = $conn->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(COALESCE(status,'Pending') = 'Pending'), 0)   AS pending,
            COALESCE(SUM(status = 'Confirmed'), 0) AS confirmed,
            COALESCE(SUM(status = 'Completed'), 0) AS completed,
            COALESCE(SUM(status = 'Cancelled'), 0) AS cancelled
     FROM reservations"
)->fetch_assoc();

// FILTERS: read and validate what the admin typed or chose (status, search text, month, date, from, to)
/* ---------- Filters ---------- */
$allowedStatus = ['Pending', 'Confirmed', 'Completed', 'Cancelled'];
$fStatus = in_array($_GET['status'] ?? '', $allowedStatus, true) ? $_GET['status'] : '';
$fQ      = trim($_GET['q'] ?? '');
$fMonth  = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['month'] ?? '') ? $_GET['month'] : '';
$fDate   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : '';
$fFrom   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$fTo     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';

// Build the WHERE part of the query step by step
$where = [];
$types = '';
$params = [];

if ($fStatus !== '') {
    $where[] = "COALESCE(r.status, 'Pending') = ?";
    $types .= 's'; $params[] = $fStatus;
}
if ($fQ !== '') {
    $where[] = "(r.fullname LIKE ? OR r.email LIKE ? OR r.contact LIKE ? OR rm.room_name LIKE ? OR r.reservation_id = ?)";
    $like = '%' . $fQ . '%';
    $types .= 'ssssi';
    array_push($params, $like, $like, $like, $like, (int) $fQ);
}
// One exact check-in date (wins over the month)
if ($fDate !== '') {
    // One exact check-in date (wins over the month)
    $where[] = "r.check_in = ?";
    $types .= 's'; $params[] = $fDate;
} elseif ($fMonth !== '') {
    // One month: from the 1st to the last day, matched on the check-in date
    $monthFirst = $fMonth . '-01';
    $monthLast  = date('Y-m-t', strtotime($monthFirst));
    $where[] = "r.check_in >= ? AND r.check_in <= ?";
    $types .= 'ss'; $params[] = $monthFirst; $params[] = $monthLast;
}
// Optional from / to dates on the check-in date
if ($fFrom !== '') {
    $where[] = "r.check_in >= ?";
    $types .= 's'; $params[] = $fFrom;
}
if ($fTo !== '') {
    $where[] = "r.check_in <= ?";
    $types .= 's'; $params[] = $fTo;
}

// Final query: pending reservations first, then newest first
$sql = "SELECT r.*, rm.room_name
        FROM reservations r
        JOIN rooms rm ON rm.room_id = r.room_id"
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY (COALESCE(r.status,'Pending') = 'Pending') DESC, r.reservation_id DESC";

// Run the query with the filter values attached
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$reservations = $stmt->get_result();

// Proofs of payment sent by the guests (latest first), grouped by reservation number,
// so the table below can show them next to each reservation
$proofs = [];
$pr = $conn->query("SELECT * FROM payment_proofs ORDER BY proof_id DESC");
if ($pr) {
    while ($row = $pr->fetch_assoc()) {
        $proofs[(int) $row['reservation_id']][] = $row;
    }
}

// Draw the admin header
admin_header('reservations', 'Reservations');
?>

<!-- Result message -->
<?php if ($flash): ?>
    <div class="admin-flash"><?php echo h($flash); ?></div>
<?php endif; ?>

<!-- Status cards (click one to filter by that status) -->
<div class="admin-stats">
    <a class="admin-stat stat-link <?php echo $fStatus === '' ? 'on' : ''; ?>" href="admin_reservations.php">
        <strong><?php echo (int) $c['total']; ?></strong><span>All reservations</span></a>
    <a class="admin-stat stat-link <?php echo $fStatus === 'Pending' ? 'on' : ''; ?>" href="?status=Pending">
        <strong><?php echo (int) $c['pending']; ?></strong><span>Pending (needs action)</span></a>
    <a class="admin-stat stat-link <?php echo $fStatus === 'Confirmed' ? 'on' : ''; ?>" href="?status=Confirmed">
        <strong><?php echo (int) $c['confirmed']; ?></strong><span>Confirmed</span></a>
    <a class="admin-stat stat-link <?php echo $fStatus === 'Completed' ? 'on' : ''; ?>" href="?status=Completed">
        <strong><?php echo (int) $c['completed']; ?></strong><span>Completed</span></a>
    <a class="admin-stat stat-link <?php echo $fStatus === 'Cancelled' ? 'on' : ''; ?>" href="?status=Cancelled">
        <strong><?php echo (int) $c['cancelled']; ?></strong><span>Cancelled</span></a>
</div>

<!-- Search and filter form (search text, status, month or date, Clear and Download PDF buttons) -->
<form class="admin-filter filter-2row" method="GET" action="admin_reservations.php">

    <div class="filter-row">
        <input type="text" name="q" value="<?php echo h($fQ); ?>" placeholder="Search guest, email, room, no.&hellip;">
        <select name="status">
            <option value="">All Status</option>
            <?php foreach ($allowedStatus as $s): ?>
                <option <?php echo $s === $fStatus ? 'selected' : ''; ?>><?php echo $s; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Search</button>
    </div>

    <div class="filter-row filter-row-dates">
        <span class="filter-group-label">Check-in</span>
        <label>Month <input type="month" name="month" value="<?php echo h($fMonth); ?>" onchange="this.form.date.value=''"></label>
        <span class="filter-or">or</span>
        <label>Date <input type="date" name="date" value="<?php echo h($fDate); ?>" onchange="this.form.month.value=''"></label>

        <span class="filter-spacer"></span>

        <?php if ($fStatus !== '' || $fQ !== '' || $fMonth !== '' || $fDate !== '' || $fFrom !== '' || $fTo !== ''): ?>
            <a class="filter-clear btn-clear" href="admin_reservations.php">Clear</a>
        <?php endif; ?>
        <button type="submit" class="btn-pdf" formaction="admin_report_pdf.php"
            onclick="var f=this.form, m=f.month; if(!m.value && !f.date.value){ m.setCustomValidity('Choose a month or a date first'); m.reportValidity(); m.oninput=function(){ m.setCustomValidity(''); }; return false; }">&#11015; Download PDF</button>
    </div>

    <p class="report-note">Download PDF saves the results you are looking at (same month or date, status and search) as a printable report.</p>
</form>
<!-- Styles for the filter form -->
<style>
.admin-filter.filter-2row { flex-direction: column; align-items: stretch; gap: 14px; }
.admin-filter .filter-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.admin-filter .filter-row-dates { padding-top: 14px; border-top: 1px solid var(--line); }
.admin-filter .filter-group-label { font-size: .85rem; font-weight: 700; color: var(--forest, #395442); text-transform: uppercase; letter-spacing: .04em; margin-right: 4px; }
.admin-filter .filter-or { font-size: .85rem; color: var(--muted, #52675A); }
.admin-filter .filter-spacer { flex: 1 1 0; }
.admin-filter .btn-pdf { background: transparent; color: var(--forest, #395442); border: 1.5px solid var(--forest, #395442); }
.admin-filter .btn-pdf:hover { background: var(--forest, #395442); color: var(--paper, #fff); }
.admin-filter .btn-clear { padding: 10px 22px; background: #fff; border: 1.5px solid var(--line); border-radius: 999px; }
.admin-filter .report-note { margin: 0; font-size: .82rem; color: var(--muted, #52675A); }
</style>

<!-- Reservations table -->
<div class="account-box">
    <h2>All Reservations <small class="count-note"><?php echo $reservations->num_rows; ?> found<?php echo $fDate !== '' ? ' &middot; ' . h(date('F j, Y', strtotime($fDate))) : ($fMonth !== '' ? ' &middot; ' . h(date('F Y', strtotime($fMonth . '-01'))) : ''); ?></small></h2>

    <?php if ($reservations->num_rows === 0): ?>
        <p>No reservations found.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="booking-table res-table">
        <tr>
            <th>No.</th>
            <th>Guest</th>
            <th>Room</th>
            <th>Stay</th>
            <th>Guests</th>
            <th>Total</th>
            <th>Downpayment</th>
            <th>Security deposit</th>
            <th>Proof of payment</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
        <!-- One row per reservation -->
        <?php while ($r = $reservations->fetch_assoc()):
            $current = $r['status'] ?? 'Pending'; ?>
        <tr>
            <td><?php echo (int) $r['reservation_id']; ?></td>
            <td><?php echo h($r['fullname']); ?><br>
                <small><?php echo h($r['email']); ?> &middot; <?php echo h($r['contact']); ?></small></td>
            <td><?php echo h($r['room_name']); ?></td>
            <td class="stay"><small>In</small> <?php echo h($r['check_in']); ?><br><small>Out</small> <?php echo h($r['check_out']); ?></td>
            <td><?php echo (int) $r['guests']; ?></td>
            <td class="num"><?php echo peso_html($r['total_amount']); ?></td>
            <td class="num"><?php echo peso_html($r['downpayment']); ?></td>
            <!-- Security deposit and its status (Held / Refunded / Withheld) -->
            <td>
                <?php $dep = (float) ($r['security_deposit'] ?? 0); $depSt = $r['deposit_status'] ?? 'Held'; ?>
                <?php if ($dep <= 0): ?>
                    &mdash;
                <?php else: ?>
                    <?php echo peso_html($dep); ?>
                    <?php if ($current === 'Cancelled'): ?>
                        <small class="dep-note">Returned with cancellation refund</small>
                    <?php else: ?>
                        <small class="dep-note dep-<?php echo h($depSt); ?>"><?php echo h($depSt); ?></small>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
            <!-- Proof of payment: e-bank, transaction ID and a link to the screenshot -->
            <td class="proof-cell">
                <?php $rp = $proofs[(int) $r['reservation_id']] ?? []; ?>
                <?php if (!$rp): ?>
                    <small>No proof yet</small>
                <?php else: foreach ($rp as $p): ?>
                    <div style="margin-bottom:6px">
                        <b><?php echo h(PAYMENT_METHODS[$p['method']]['name'] ?? $p['method']); ?></b><br>
                        <small>Txn ID: <code><?php echo h($p['transaction_id']); ?></code></small><br>
                        <button type="button" class="shot-link js-shot" data-src="<?php echo h($p['screenshot']); ?>" data-title="<?php echo h((PAYMENT_METHODS[$p['method']]['name'] ?? $p['method']) . ' - Txn ID ' . $p['transaction_id']); ?>">View screenshot</button><br>
                        <small><?php echo h($p['submitted_at']); ?></small>
                    </div>
                <?php endforeach; endif; ?>
            </td>
            <td><span class="badge badge-<?php echo h($current); ?>"><?php echo h($current); ?></span></td>
            <!-- Action buttons: only the actions allowed for the current status are shown -->
            <td>
                <div class="act-group">
                <?php foreach (STATUS_ACTIONS as $act => [$to, $from]):
                    if (!in_array($current, $from, true)) continue;
                    $label = ['accept' => 'Accept', 'cancel' => 'Cancel', 'complete' => 'Complete'][$act];
                    $rid = (int) $r['reservation_id'];
                    $confirm = [
                        'accept'   => "Accept reservation #$rid? The guest's invoice will show it as Confirmed.",
                        'cancel'   => "Cancel reservation #$rid for " . $r['fullname'] . "? This cannot be undone.",
                        'complete' => "Mark reservation #$rid as Completed?",
                    ][$act];
                ?>
                    <form method="POST" class="act-form" data-confirm="<?php echo h($confirm); ?>">
                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                        <input type="hidden" name="reservation_id" value="<?php echo (int) $r['reservation_id']; ?>">
                        <input type="hidden" name="action" value="<?php echo $act; ?>">
                        <input type="hidden" name="f_status" value="<?php echo h($fStatus); ?>">
                        <input type="hidden" name="f_q" value="<?php echo h($fQ); ?>">
                        <input type="hidden" name="f_month" value="<?php echo h($fMonth); ?>">
                        <input type="hidden" name="f_date" value="<?php echo h($fDate); ?>">
                        <input type="hidden" name="f_from" value="<?php echo h($fFrom); ?>">
                        <input type="hidden" name="f_to" value="<?php echo h($fTo); ?>">
                        <button type="submit" class="act-btn act-<?php echo $act; ?>"><?php echo $label; ?></button>
                    </form>
                <?php endforeach; ?>
                <!-- Deposit buttons: shown for Completed reservations whose deposit is still held -->
                <?php
                $canDeposit = $current === 'Completed' && $dep > 0 && $depSt === 'Held';
                if ($canDeposit):
                    $rid = (int) $r['reservation_id'];
                    foreach (['refund' => 'Refund deposit', 'withhold' => 'Withhold (damages)'] as $act => $label):
                        $confirm = $act === 'refund'
                            ? "Refund the security deposit of reservation #$rid? Use this when there are no damages."
                            : "Withhold the security deposit of reservation #$rid because of damages?";
                ?>
                    <form method="POST" class="act-form" data-confirm="<?php echo h($confirm); ?>">
                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                        <input type="hidden" name="reservation_id" value="<?php echo $rid; ?>">
                        <input type="hidden" name="action" value="<?php echo $act; ?>">
                        <input type="hidden" name="f_status" value="<?php echo h($fStatus); ?>">
                        <input type="hidden" name="f_q" value="<?php echo h($fQ); ?>">
                        <input type="hidden" name="f_month" value="<?php echo h($fMonth); ?>">
                        <input type="hidden" name="f_date" value="<?php echo h($fDate); ?>">
                        <input type="hidden" name="f_from" value="<?php echo h($fFrom); ?>">
                        <input type="hidden" name="f_to" value="<?php echo h($fTo); ?>">
                        <button type="submit" class="act-btn act-<?php echo $act; ?>"><?php echo $label; ?></button>
                    </form>
                <?php endforeach; endif; ?>
                </div>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Styles for the screenshot popup -->
<style>
/* "View screenshot" opens on this page instead of a new tab */
.shot-link { padding: 0; font: inherit; font-size: .95rem; color: var(--forest, #395442); background: none; border: 0; text-decoration: underline; cursor: pointer; }
.shot-link:hover { color: #2c4235; }
.shot-dialog { width: min(760px, calc(100% - 32px)); max-height: calc(100vh - 40px); padding: 22px 24px 24px; border: 0; border-radius: 22px; background: #fcfaf2; color: #395442; box-shadow: 0 24px 60px rgba(0,0,0,.35); overflow: hidden; }
.shot-dialog[open] { display: flex; flex-direction: column; }
.shot-dialog::backdrop { background: rgba(31, 46, 36, .65); }
.shot-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.shot-title { margin: 0; font-size: 1.05rem; font-weight: 700; overflow-wrap: anywhere; }
.shot-x { flex: none; width: 38px; height: 38px; font-size: 1.6rem; line-height: 1; color: #395442; background: #e4eacb; border: 0; border-radius: 50%; cursor: pointer; }
.shot-x:hover { background: #c9d8a5; }
.shot-body { flex: 1 1 auto; min-height: 0; overflow: auto; text-align: center; background: #fff; border: 1px solid #ddd6bf; border-radius: 14px; padding: 8px; }
.shot-body img { display: block; max-width: 100%; max-height: calc(100vh - 190px); margin: 0 auto; object-fit: contain; }
.shot-fail { margin: 30px 10px; color: #8a2d2d; }
</style>
<!-- Screenshot popup (shows the guest's proof of payment) -->
<dialog class="shot-dialog" id="shotDialog" aria-labelledby="shotTitle">
    <div class="shot-head">
        <p class="shot-title" id="shotTitle">Proof of payment</p>
        <button type="button" class="shot-x" id="shotX" aria-label="Close">&times;</button>
    </div>
    <div class="shot-body" id="shotBody"></div>
</dialog>
<!-- Script that opens the screenshot popup -->
<script>
(function () {
    var dlg   = document.getElementById('shotDialog');
    var body  = document.getElementById('shotBody');
    var title = document.getElementById('shotTitle');

    // Closes the popup and clears the picture
    function closeShot() { dlg.close(); body.innerHTML = ''; }

    // Clicking "View screenshot" loads the picture into the popup
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.js-shot');
        if (!b) return;
        e.preventDefault();
        title.textContent = b.getAttribute('data-title') || 'Proof of payment';
        body.innerHTML = '';
        var img = document.createElement('img');
        img.alt = 'Proof of payment screenshot';
        img.onerror = function () {
            body.innerHTML = '<p class="shot-fail">The screenshot could not be loaded.</p>';
        };
        img.src = b.getAttribute('data-src');
        body.appendChild(img);
        dlg.showModal();
    });

    document.getElementById('shotX').addEventListener('click', closeShot);
    dlg.addEventListener('click', function (e) { if (e.target === dlg) closeShot(); });   // click on the dark area closes it
    dlg.addEventListener('cancel', function () { body.innerHTML = ''; });                   // Esc key
})();
</script>

<!-- Script for the confirmation question shown inside the row -->
<script>
/* Confirmation shown right in the row (no browser pop-up):
   Accept / Cancel / Complete swap to "Are you sure? [Yes] [Back]" beside the status. */
(function () {
    // Texts for the Yes and Back buttons of each action
    var YES  = { accept: 'Yes, accept', cancel: 'Yes, cancel', complete: 'Yes, complete', refund: 'Yes, refund', withhold: 'Yes, withhold', 'delete': 'Yes, delete' };
    var BACK = { accept: 'Back',        cancel: 'Keep it',    complete: 'Back', refund: 'Back', withhold: 'Keep refundable', 'delete': 'Keep it' };

    // Removes the confirmation box from a row
    function close(group) {
        var box = group.querySelector('.act-confirm');
        if (box) box.remove();
        group.classList.remove('is-confirming');
    }

    // When an action form is submitted, show "Are you sure?" instead of sending it right away
    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var group = f.closest('.act-group');
            if (!group || group.querySelector('.act-confirm')) return;

            // Only one row asks at a time
            // only one row asks at a time
            document.querySelectorAll('.act-group.is-confirming').forEach(close);

            var act = f.querySelector('input[name="action"]').value;
            var box = document.createElement('div');
            box.className = 'act-confirm act-confirm-' + act;
            box.setAttribute('role', 'alertdialog');

            var msg = document.createElement('span');
            msg.className = 'act-confirm-msg';
            msg.textContent = f.getAttribute('data-confirm');

            var btns = document.createElement('div');
            btns.className = 'act-confirm-btns';

            var yes = document.createElement('button');
            yes.type = 'button';
            yes.className = 'act-btn act-' + act;
            yes.textContent = YES[act] || 'Yes';
            // "Yes" sends the form
            yes.addEventListener('click', function () {
                yes.disabled = true;
                f.submit();            // submit() skips the submit event, so no loop
            });

            var back = document.createElement('button');
            back.type = 'button';
            back.className = 'act-btn act-back';
            back.textContent = BACK[act] || 'Back';
            back.addEventListener('click', function () { close(group); });

            btns.appendChild(yes);
            btns.appendChild(back);
            box.appendChild(msg);
            box.appendChild(btns);

            group.classList.add('is-confirming');
            group.appendChild(box);
            (act === 'cancel' || act === 'withhold' || act === 'delete' ? back : yes).focus();
            // make sure the question is visible even when the table is scrolled sideways
            box.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
        });
    });

    // Esc key closes the question
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('.act-group.is-confirming').forEach(close);
    });
})();
</script>

<!-- Page footer -->
<?php admin_footer(); ?>