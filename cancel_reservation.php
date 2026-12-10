<?php
/* =========================================================
   Guest cancellation: confirmation page + cancel action.
   cancel_reservation.php?ids=1,2   (GET shows the confirmation,
   POST cancels). Allowed until check-in; refunded only when
   check-in is at least CANCEL_MIN_DAYS days away.
   ========================================================= */
// Start the session and load the database and booking helpers
session_start();

require __DIR__ . '/database.php';
require __DIR__ . '/booking_lib.php';
// Make sure the deposit columns exist in the database
ensure_deposit_columns($conn);

// Short helper to safely show text in HTML
function hc($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

// Reservation IDs to cancel (from the form or the URL), cleaned into a list of numbers
$raw = $_POST['ids'] ?? $_GET['ids'] ?? '';
$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $raw)))));

// Who is logged in and which reservations belong to the current booking session
$userId   = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$ownedBySession = array_map('intval', $_SESSION['booking']['reservation_ids'] ?? []);
// Guests who opened their booking with Track Invoice (invoice number + email) may cancel it too (valid for 2 hours)
// Guests who opened their booking with Track Invoice Status (invoice number + email) may cancel it too
$tracked = $_SESSION['tracked'] ?? null;
$trackedIds = ($tracked && time() - (int) ($tracked['at'] ?? 0) < 7200)
    ? array_map('intval', $tracked['ids'] ?? []) : [];
$ownedBySession = array_merge($ownedBySession, $trackedIds);

// Where the "Back" button goes
// Where "Back" goes
$back = $userId ? 'user_page.php' : 'Homepage.php';
if (!$userId && $ownedBySession) { $back = 'invoice.php'; }
if ($trackedIds && array_intersect($ids, $trackedIds)) { $back = 'track_invoice.php'; }

// Error message (if any) and the reservation rows found
$error = null;
$rows  = [];

// Check every selected reservation
if (!$ids) {
    $error = 'No reservation was selected.';
} else {
    $in = implode(',', $ids);
    $res = $conn->query(
        "SELECT r.reservation_id, r.user_id, r.check_in, r.check_out, r.total_amount,
                r.downpayment, r.balance, r.security_deposit, COALESCE(r.status, 'Pending') AS status, rm.room_name
         FROM reservations r JOIN rooms rm ON rm.room_id = r.room_id
         WHERE r.reservation_id IN ($in)"
    );
    while ($r = $res->fetch_assoc()) { $rows[(int) $r['reservation_id']] = $r; }

    // Each reservation must exist, belong to this person, and still be cancellable
    foreach ($ids as $id) {
        if (!isset($rows[$id])) { $error = 'Reservation not found.'; break; }
        $r = $rows[$id];
        $mine = ($userId && (int) $r['user_id'] === $userId) || in_array($id, $ownedBySession, true);
        if (!$mine) { $error = 'You can only cancel your own reservations.'; break; }
        if (!can_cancel($r['status'], $r['check_in'])) {
            $error = ($r['status'] === 'Cancelled')
                ? 'This reservation is already cancelled.'
                : 'This reservation can no longer be cancelled online because check-in has passed. Please contact the hotel.';
            break;
        }
    }
}

// Security token (CSRF) so the cancel request can only come from this site
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }

// Cancel only when the form was submitted (POST) and the token matches
$done = false;
if (!$error && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } else {
        // Mark the reservation(s) as Cancelled
        $stmt = $conn->prepare(
            "UPDATE reservations SET status = 'Cancelled'
             WHERE reservation_id = ? AND COALESCE(status, 'Pending') IN ('Pending', 'Confirmed')"
        );
        foreach ($ids as $id) { $stmt->bind_param('i', $id); $stmt->execute(); }
        $done = true;
    }
}

// Work out totals and whether the refund applies
$totalAll = 0; $downAll = 0; $nonRefundable = false;
foreach ($rows as $r) {
    if (!is_refundable($r['check_in'])) { $nonRefundable = true; }
    $totalAll += (float) $r['total_amount'];
    // Payments count as received only once the hotel has accepted (Confirmed) the reservation.
    // Paid by QR = downpayment + taxes + security deposit = total - balance + security deposit.
    if ($r['status'] === 'Confirmed') {
        // Late cancellations (less than CANCEL_MIN_DAYS before check-in) get no refund.
        if (is_refundable($r['check_in'])) {
            $downAll += (float) $r['total_amount'] - (float) $r['balance'] + (float) $r['security_deposit'];
        }
    }
}

// Popup requests (ajax=1) get a JSON answer instead of a web page
// Same-page popup (invoice / account page) calls this with ajax=1 and gets JSON back
if (($_POST['ajax'] ?? '') === '1') {
    header('Content-Type: application/json');
    echo json_encode($done ? ['ok' => true] : ['ok' => false, 'message' => $error ?: 'Could not cancel.']);
    exit;
}
?>
<!-- Confirmation page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cancel Reservation | Bella Vista</title>
    <link rel="stylesheet" href="Design.css">
    <link rel="stylesheet" href="invoice.css?v=<?php echo filemtime(__DIR__ . '/invoice.css'); ?>">
    <script src="music.js"></script>
</head>
<body>
<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<div class="cx-wrap">
<div class="account-box">
    <h1>Cancel Reservation</h1>

<!-- After cancelling: success message and refund information -->
<?php if ($done): ?>

    <p class="cx-ok"><strong>Your reservation has been cancelled.</strong> The room<?php echo count($ids) > 1 ? 's are' : ' is'; ?> now released.</p>
    <?php if ($downAll > 0): ?>
    <p class="cx-note">Your refund of <strong>&#8369;<?php echo number_format($downAll, 2); ?></strong> will be processed within <strong><?php echo REFUND_TEXT; ?></strong>.</p>
    <?php elseif ($nonRefundable): ?>
    <p class="cx-note">Because check-in was less than <?php echo CANCEL_MIN_DAYS; ?> days away, this cancellation is <strong>non-refundable</strong>.</p>
    <?php else: ?>
    <p>No payment has been recorded for this reservation, so there is nothing to refund.</p>
    <?php endif; ?>
    <div class="cx-actions">
        <a class="btn" href="<?php echo hc($back); ?>">Back</a>
        <a class="btn" href="booking.php">Book a Room</a>
    </div>

<!-- Error message -->
<?php elseif ($error): ?>

    <p class="cx-error"><?php echo hc($error); ?></p>
    <div class="cx-actions"><a class="btn" href="<?php echo hc($back); ?>">Back</a></div>

<!-- Confirmation question: table of reservations, refund notice and Yes / Keep buttons -->
<?php else: ?>

    <p><?php echo $nonRefundable ? 'Do you want to cancel the reservation below?' : 'Please confirm that you want to cancel the reservation below.'; ?></p>

    <div class="table-wrap">
    <table class="booking-table">
        <tr><th>No.</th><th>Room</th><th>Check-in</th><th>Check-out</th><th>Total</th></tr>
        <?php foreach ($ids as $id): $r = $rows[$id]; ?>
        <tr>
            <td><?php echo (int) $id; ?></td>
            <td><?php echo hc($r['room_name']); ?></td>
            <td><?php echo hc(date('M j, Y', strtotime($r['check_in']))); ?></td>
            <td><?php echo hc(date('M j, Y', strtotime($r['check_out']))); ?></td>
            <td>&#8369;<?php echo number_format((float) $r['total_amount'], 2); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>

    <?php if ($nonRefundable): ?>
    <div class="cx-error">
        <strong>No refund.</strong> Check-in is less than <?php echo CANCEL_MIN_DAYS; ?> days away, so this cancellation is strictly non-refundable.
        Your downpayment, taxes and security deposit will not be returned. <strong>This cannot be undone.</strong>
    </div>
    <?php else: ?>
    <div class="cx-note">
        Cancellation is free of fees only when made <?php echo CANCEL_MIN_DAYS; ?> or more days before check-in.
        <?php if ($downAll > 0): ?>Your payments (downpayment, taxes and security deposit) totaling <strong>&#8369;<?php echo number_format($downAll, 2); ?></strong> will be refunded within <strong><?php echo REFUND_TEXT; ?></strong>.<?php endif; ?>
        <strong>This cannot be undone.</strong>
    </div>
    <?php endif; ?>

    <div class="cx-actions">
        <form method="POST" action="cancel_reservation.php">
            <input type="hidden" name="ids" value="<?php echo hc(implode(',', $ids)); ?>">
            <input type="hidden" name="csrf" value="<?php echo hc($_SESSION['csrf']); ?>">
            <button type="submit" class="btn btn-danger"><?php echo $nonRefundable ? 'Yes, cancel without refund' : 'Yes, cancel reservation'; ?></button>
        </form>
        <a class="btn" href="<?php echo hc($back); ?>"><?php echo $nonRefundable ? 'No, keep reservation' : 'Keep reservation'; ?></a>
    </div>

<?php endif; ?>
</div>
</div>

<script src="chatbot.js"></script>
</body>
</html>