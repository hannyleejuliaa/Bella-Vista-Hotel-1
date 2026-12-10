<?php

// Customer account page. Start the session.
session_start();

// Only logged-in users may see this page
// Only logged-in users may see this page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Load the database and booking helper functions
include __DIR__ . "/database.php";
require_once __DIR__ . "/booking_lib.php";

// The logged-in user's ID
$userId = (int) $_SESSION['user_id'];

// Get the account details (name, email, type)
// Get the account details
$stmt = $conn->prepare(
    "SELECT fullname, email, user_type FROM users WHERE user_id = ?"
);
$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

// If the account no longer exists, log the visitor out
// The account no longer exists: log the visitor out
if (!$user) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

// Get all of this user's reservations, newest first
// Get this user's reservations
$stmt = $conn->prepare(
    "SELECT r.reservation_id, rm.room_name, r.check_in, r.check_out,
            r.guests, r.total_amount, r.status
     FROM reservations r
     JOIN rooms rm ON rm.room_id = r.room_id
     WHERE r.user_id = ?
     ORDER BY r.check_in DESC"
);
$stmt->bind_param("i", $userId);
$stmt->execute();

$reservations = $stmt->get_result();

// Reservations from the current session's booking can open their invoice
// Reservations from the booking still stored in this session can open their invoice
$invoiceIds = array_map('intval', $_SESSION['booking']['reservation_ids'] ?? []);

?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account | Bella Vista</title>
    <link rel="stylesheet" href="Design.css">
    <script src="music.js"></script>
</head>
<body>

<!-- Top banner and navigation bar -->
<?php include __DIR__ . '/membership_banner.php'; ?>
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Account section -->
<section class="account">

    <h1>Welcome, <?php echo htmlspecialchars($user['fullname']); ?>!</h1>

    <!-- Box showing the user's details -->
    <div class="account-box">
        <h2>Your Details</h2>
        <p><strong>Name:</strong> <?php echo htmlspecialchars($user['fullname']); ?></p>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
        <p><strong>Account type:</strong> <?php echo htmlspecialchars(ucfirst($user['user_type'])); ?></p>

    </div>

    <!-- Box showing the user's reservations -->
    <div class="account-box">
        <h2>Your Reservations</h2>

        <!-- Show a message if there are no reservations, otherwise the table -->
        <?php if ($reservations->num_rows === 0): ?>

            <p>You have no reservations yet.</p>

        <?php else: ?>

            <div class="table-wrap">
            <table class="booking-table">
                <tr>
                    <th>No.</th>
                    <th>Room</th>
                    <th>Check-in</th>
                    <th>Check-out</th>
                    <th>Guests</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Invoice</th>
                    <th>Cancel</th>
                </tr>

                <!-- One table row per reservation -->
                <?php while ($row = $reservations->fetch_assoc()): ?>
                <tr>
                    <td><?php echo (int) $row['reservation_id']; ?></td>
                    <td><?php echo htmlspecialchars($row['room_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['check_in']); ?></td>
                    <td><?php echo htmlspecialchars($row['check_out']); ?></td>
                    <td><?php echo (int) $row['guests']; ?></td>
                    <td>&#8369;<?php echo number_format((float) $row['total_amount'], 2); ?></td>
                    <!-- Status badge (Pending, Confirmed, ...) -->
                    <?php $st = $row['status'] ?? 'Pending'; ?>
                    <td><span class="badge badge-<?php echo htmlspecialchars($st); ?>"><?php echo htmlspecialchars($st); ?></span></td>
                    <!-- Invoice link (only for the current booking) -->
                    <td>
                        <?php if (in_array((int) $row['reservation_id'], $invoiceIds, true)): ?>
                            <a href="invoice.php">View invoice</a>
                        <?php else: ?>&mdash;<?php endif; ?>
                    </td>
                    <!-- Cancel button (only if cancelling is still allowed) -->
                    <td>
                        <?php if (can_cancel($st, $row['check_in'])): ?>
                            <button type="button" class="btn js-cancel" data-ids="<?php echo (int) $row['reservation_id']; ?>" data-refundable="<?php echo is_refundable($row['check_in']) ? '1' : '0'; ?>">Cancel</button>
                        <?php else: ?>&mdash;<?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </table>
            </div>
            <p><small>Cancelling <?php echo CANCEL_MIN_DAYS; ?> or more days before check-in is refunded within <?php echo REFUND_TEXT; ?>. Cancelling closer to check-in is allowed but non-refundable.</small></p>

        <?php endif; ?>

    </div>

</section>

<!-- Chat assistant script -->
<script src="chatbot.js"></script>
<!-- The cancel popup (see cancel_modal.php) -->
<?php include __DIR__ . '/cancel_modal.php'; ?>
</body>
</html>