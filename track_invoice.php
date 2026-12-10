<?php
/* =========================================================
   Track your invoice status (members AND guests without an account).
   The guest types the random invoice number (BV-XXXX-XXXX-XXXX) from the invoice / email,
   plus the email used for the booking. Both must match, so nobody can open another guest's booking
   by guessing. Too many wrong tries from one visitor are blocked for a while.
   After that the guest sees the live status and can cancel the reservation.
   ========================================================= */
// Start the session and load settings, database and booking helpers
session_start();

require_once __DIR__ . '/booking_config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking_lib.php';
// Make sure the deposit columns and invoice code tables exist
ensure_deposit_columns($conn);
ensure_invoice_code_table($conn);

// ht(): safely show text in HTML; pt(): show an amount with the peso sign
function ht($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function pt($n) { return '&#8369;' . number_format((float) $n, 2); }

// Security token (CSRF) for the lookup form
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }

// Title and message shown for each reservation status
$statusInfo = [
    'Pending'   => ['Pending confirmation', 'Your reservation is waiting for the hotel to accept it. This page updates automatically once it is accepted.'],
    'Confirmed' => ['Confirmed', 'Your reservation has been accepted by the hotel. We look forward to welcoming you!'],
    'Completed' => ['Completed', 'This stay has been completed. Thank you for staying with us!'],
    'Cancelled' => ['Cancelled', 'This reservation has been cancelled. Any payment made will be refunded within ' . REFUND_TEXT . '. Please contact the hotel if you have any questions.'],
];

// Loads the live data of the booking that was opened in this session (null if none / expired / deleted)
// Loads the live data of the booking that was opened in this session (null if none / expired / deleted)
function load_tracked(mysqli $conn): ?array
{
    $t = $_SESSION['tracked'] ?? null;
    // Access to the booking lasts 2 hours
    if (!$t || time() - (int) ($t['at'] ?? 0) > 7200) {      // access lasts 2 hours
        unset($_SESSION['tracked']);
        return null;
    }
    $ids = array_values(array_filter(array_map('intval', $t['ids'] ?? [])));
    if (!$ids) { unset($_SESSION['tracked']); return null; }

    // Get the reservations of this booking
    $in  = implode(',', $ids);
    $res = $conn->query(
        "SELECT r.reservation_id, r.fullname, r.email, r.check_in, r.check_out, r.guests, r.total_amount, r.downpayment,
                r.balance, r.security_deposit, COALESCE(r.status, 'Pending') AS status, rm.room_name
         FROM reservations r JOIN rooms rm ON rm.room_id = r.room_id
         WHERE r.reservation_id IN ($in) ORDER BY r.reservation_id"
    );
    $rows = [];
    while ($res && ($r = $res->fetch_assoc())) { $rows[] = $r; }
    if (!$rows) { unset($_SESSION['tracked']); return null; }

    return ['invoice_no' => (string) $t['invoice_no'], 'ids' => $ids, 'rows' => $rows];
}

// Live status (polled by the page every 15 seconds): answers in JSON
/* ---------- Live status (polled by the page every 15 seconds) ---------- */
if (isset($_GET['status'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    $t = load_tracked($conn);
    echo json_encode(['status' => $t ? booking_status($conn, $t['ids']) : null]);
    exit;
}

// "Track another invoice": forget the current one
/* ---------- "Track another invoice" ---------- */
if (isset($_GET['new'])) {
    unset($_SESSION['tracked']);
    header('Location: track_invoice.php');
    exit;
}

// Lookup form: invoice number + email
/* ---------- Lookup form ---------- */
$error = null;
$codeValue = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codeValue  = trim((string) ($_POST['invoice_no'] ?? ''));
    $emailValue = trim((string) ($_POST['email'] ?? ''));

    // Check the security token and whether this visitor tried too many times
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } elseif (track_is_blocked($conn)) {
        $error = 'Too many unsuccessful tries. Please wait ' . TRACK_WINDOW_MINUTES . ' minutes and try again, or contact the hotel.';
    } else {
        // Clean up the invoice number and look the booking up (invoice number and email must match)
        $code = normalize_invoice_code($codeValue);
        $found = ($code !== '' && filter_var($emailValue, FILTER_VALIDATE_EMAIL))
            ? find_tracked_booking($conn, $code, $emailValue) : null;

        // Found: remember it in the session and show the booking
        if ($found) {
            session_regenerate_id(true);
            $_SESSION['tracked'] = ['invoice_no' => $found['invoice_no'], 'ids' => $found['ids'], 'at' => time()];
            header('Location: track_invoice.php');
            exit;
        }
        // Not found: record the failed try
        track_record_failure($conn);
        // Same message for "wrong number" and "wrong email" on purpose, so nothing can be learned by guessing
        // Same message for "wrong number" and "wrong email" on purpose, so nothing can be learned by guessing
        $error = 'We could not find a reservation with that invoice number and email address. Please check them and try again.';
    }
}

// Load the booking to show (if any)
$t = load_tracked($conn);

if ($t) {
    $rows   = $t['rows'];
    $status = booking_status($conn, $t['ids']);

    // Work out the totals and which reservations can still be cancelled
    $first = $rows[0];
    $totalAll = 0; $paidNow = 0; $balanceAll = 0; $cancelIds = []; $refundable = true;
    foreach ($rows as $r) {
        $totalAll   += (float) $r['total_amount'];
        $balanceAll += (float) $r['balance'];
        $paidNow    += (float) $r['total_amount'] - (float) $r['balance'] + (float) $r['security_deposit'];
        if (can_cancel($r['status'], $r['check_in'])) {
            $cancelIds[] = (int) $r['reservation_id'];
            if (!is_refundable($r['check_in'])) { $refundable = false; }
        }
    }
    $canCancel = !empty($cancelIds);
}
?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Invoice Status | Bella Vista</title>
    <!-- Main stylesheet, invoice stylesheet and tracking stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <link rel="stylesheet" href="invoice.css?v=<?php echo filemtime(__DIR__ . '/invoice.css'); ?>">
    <script src="music.js"></script>
    <link rel="stylesheet" href="track_invoice.css?v=<?php echo filemtime(__DIR__ . '/track_invoice.css'); ?>">
</head>
<body>
<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Page card -->
<div class="tr-page<?php echo $t ? ' is-result' : ''; ?>">
<div class="tr-card">

<!-- No booking opened yet: show the lookup form -->
<?php if (!$t): ?>

    <h1>Track Invoice Status</h1>
    <p class="tr-lead">Enter your invoice number and the email you used to book. No account needed. You can check your reservation status and cancel it here.</p>

    <?php if ($error): ?><p class="tr-err" role="alert"><?php echo ht($error); ?></p><?php endif; ?>

    <form class="tr-form" method="POST" action="track_invoice.php" autocomplete="off" novalidate>
        <input type="hidden" name="csrf" value="<?php echo ht($_SESSION['csrf']); ?>">

        <label for="invoice_no">Invoice Number</label>
        <input type="text" name="invoice_no" id="invoice_no" value="<?php echo ht($codeValue); ?>" placeholder="BV-7K3M-9QX4-TD2P" maxlength="20" required>
        <p class="tr-hint">Found on your invoice page and in the invoice email we sent you.</p>

        <label for="email">Email Address</label>
        <input type="email" name="email" id="email" value="<?php echo ht($emailValue); ?>" placeholder="juan@example.com" required>
        <p class="tr-hint">The email address you used when booking.</p>

        <button type="submit" class="btn btn-dark">Track my reservation</button>
    </form>

    <p class="tr-privacy">Your invoice number is private. Please do not share it with anyone.</p>

    <!-- Script: shows the number as BV-XXXX-XXXX-XXXX while the guest types -->
    <script>
    (function () {
        // Shows the number as BV-XXXX-XXXX-XXXX while the guest types
        var box = document.getElementById('invoice_no');
        box.addEventListener('input', function () {
            var s = box.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (s.indexOf('BV') === 0) s = s.slice(2);
            s = s.slice(0, 12);
            var parts = s.match(/.{1,4}/g) || [];
            box.value = parts.length ? 'BV-' + parts.join('-') : box.value.replace(/[^A-Za-z0-9-]/g, '').toUpperCase();
        });
    })();
    </script>

<!-- Booking opened: show its status, rooms and payment summary -->
<?php else: ?>

    <div class="tr-top">
        <div>
            <h1>Your Reservation</h1>
            <span class="tr-invlabel">Invoice Number</span>
            <span class="tr-invno"><?php echo ht($t['invoice_no']); ?></span>
        </div>
        <a class="btn btn-outline" href="track_invoice.php?new=1">Track another</a>
    </div>

    <!-- Status box (Pending / Confirmed / Completed / Cancelled) -->
    <div class="tr-statusbox s-<?php echo ht($status); ?>" id="trStatusBox">
        <span class="tr-dot"></span>
        <div>
            <p class="tr-statustitle" id="trBadge"><?php echo ht($statusInfo[$status][0]); ?></p>
            <p class="tr-statusnote" id="trNote"><?php echo ht($statusInfo[$status][1]); ?></p>
        </div>
    </div>

    <!-- Reservation details: one row per room -->
    <div class="tr-section">
        <h2>Reservation details</h2>
        <p class="tr-guest" style="margin-bottom:12px">Guest: <strong><?php echo ht($first['fullname']); ?></strong></p>
        <?php foreach ($rows as $r): ?>
        <div class="tr-room">
            <div>
                <p class="tr-room-name"><?php echo ht($r['room_name']); ?></p>
                <p class="tr-room-meta">
                    Reservation No. <?php echo (int) $r['reservation_id']; ?> &middot;
                    <?php echo ht(date('M j, Y', strtotime($r['check_in']))); ?> &rarr; <?php echo ht(date('M j, Y', strtotime($r['check_out']))); ?>
                </p>
            </div>
            <span class="badge badge-<?php echo ht($r['status']); ?>"><?php echo ht($r['status']); ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Payment summary: total, paid now and balance at check-in -->
    <div class="tr-section">
        <h2>Payment summary</h2>
        <div class="tr-summary">
            <div class="tr-row total"><span>Total amount</span><span><?php echo pt($totalAll); ?></span></div>
            <div class="tr-row"><span>Paid now by QR (downpayment, taxes, deposit)</span><span><?php echo pt($paidNow); ?></span></div>
            <div class="tr-row"><span>Balance upon check-in</span><span><?php echo pt($balanceAll); ?></span></div>
        </div>
    </div>

    <!-- Cancel button (only if cancelling is still possible) and Back button -->
    <div class="tr-actions">
        <?php if ($canCancel): ?>
            <button type="button" class="btn btn-danger js-cancel" data-ids="<?php echo ht(implode(',', $cancelIds)); ?>" data-refundable="<?php echo $refundable ? '1' : '0'; ?>">Cancel Reservation</button>
        <?php endif; ?>
        <a class="btn btn-outline" href="Homepage.php">Back to Homepage</a>
    </div>

    <!-- Cancellation notes (refund rules) -->
    <?php if ($canCancel && $refundable): ?>
        <p class="tr-cancel-note">Cancel at least <?php echo CANCEL_MIN_DAYS; ?> days before check-in and your payment will be refunded within <strong><?php echo REFUND_TEXT; ?></strong>.</p>
    <?php elseif ($canCancel): ?>
        <p class="tr-cancel-note">Check-in is less than <?php echo CANCEL_MIN_DAYS; ?> days away, so you can still cancel but your payment will be <strong>non-refundable</strong>. You will be asked to confirm.</p>
    <?php elseif ($status === 'Completed'): ?>
        <p class="tr-cancel-note">This stay is already completed, so it can no longer be cancelled.</p>
    <?php elseif ($status === 'Cancelled'): ?>
        <p class="tr-cancel-note">This reservation is already cancelled.</p>
    <?php else: ?>
        <p class="tr-cancel-note">Check-in has passed, so this reservation can no longer be cancelled online. Please contact the hotel.</p>
    <?php endif; ?>

    <!-- Script: reloads the page when the hotel accepts or cancels the reservation -->
    <script>
    (function () {
        var info = <?php echo json_encode($statusInfo); ?>;
        var current = <?php echo json_encode($status); ?>;
        // Refreshes by itself when the hotel accepts or cancels the reservation
        setInterval(function () {
            fetch('track_invoice.php?status=1', { cache: 'no-store', credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.status && d.status !== current && info[d.status]) { window.location.reload(); } })
                .catch(function () {});
        }, 15000);
    })();
    </script>

<?php endif; ?>

</div>
</div>

<!-- Page scripts and chat assistant -->
<script src="JavaScriptt.js"></script>
<script src="chatbot.js"></script>
<!-- The cancel popup (see cancel_modal.php) -->
<?php if ($t && !empty($canCancel)) { include __DIR__ . '/cancel_modal.php'; } ?>
</body>
</html>
