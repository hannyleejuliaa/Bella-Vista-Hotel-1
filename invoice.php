<?php
// Invoice page shown after payment. Start the session and load settings, database and booking helpers.
session_start();

require_once __DIR__ . '/booking_config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking_lib.php';

// The booking saved in the session
$booking = $_SESSION['booking'] ?? null;

/* ---- Hotel details (edit these if they change) ---- */
$hotelName    = 'Bella Vista Hotel';
$hotelAddress = '3QJC+86V, Unnamed Road, Nasugbu, Batangas';
$hotelContact = '+63 980 714 4321 / bellavistahotel@gmail.com';

/* Hotel location for the ETA map (taken from the Plus Code 3QJC+86V, Nasugbu).
   If the pin is off, right-click the hotel in Google Maps and copy its coordinates here. */
$hotelLat = 14.0808;
$hotelLng = 120.7706;

/* Downpayment is due this many days after the invoice date
   (never later than the check-in date). */
$dueDays = 3;

// h_inv(): safely show text in HTML
function h_inv($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// peso(): show an amount with the peso sign
function peso($n)
{
    return '&#8369;' . number_format((float) $n, 2);
}

// fdate(): show a date like "December 8, 2026"
function fdate($d)
{
    $t = strtotime((string) $d);
    return $t ? date('F j, Y', $t) : htmlspecialchars((string) $d);
}

// Only when there is a booking: work out everything the invoice shows
if ($booking) {
    $nights = max(1, (int) ($booking['nights'] ?? 1));
    $lines  = $booking['lines'] ?? [];

    // Split the room subtotal into accommodation, meals and extra person fees
    // Split the room subtotal into accommodation, meals and extra person fees
    $accommodation = 0;
    $meals         = 0;
    $extraFees     = 0;
    $extraGuests   = 0;

    foreach ($lines as $i => $line) {
        $qty      = (int) $line['qty'];
        $mealUnit = meal_per_guest($line['rate'] ?? '') * (int) $line['guests'] * $nights;

        $extraUnit = (float) ($line['extra_unit'] ?? 0);

        $lines[$i]['meal_total']   = $mealUnit * $qty;
        $lines[$i]['extra_total']  = $extraUnit * $qty;
        $lines[$i]['room_total']   = $line['line_subtotal'] - $mealUnit * $qty - $extraUnit * $qty;
        $lines[$i]['rate_per_night'] = (($line['unit_subtotal'] - $extraUnit) / $nights)
            - meal_per_guest($line['rate'] ?? '') * (int) $line['guests'];

        $accommodation += $lines[$i]['room_total'];
        $meals         += $lines[$i]['meal_total'];
        $extraFees     += $lines[$i]['extra_total'];
        $extraGuests   += (int) ($line['extra_persons'] ?? 0) * $qty;
    }

    // Name of the meal charge on the invoice
    // Name of the meal charge on the invoice (every meal plan is now a Food Buffet)
    $mealNames = [];
    foreach ($lines as $l) {
        if (meal_per_guest($l['rate'] ?? '') > 0) {
            $mealNames[(string) $l['rate']] = 'Food Buffet';
        }
    }
    $mealLabel = $mealNames ? implode(' / ', array_values(array_unique($mealNames))) : 'Food Buffet';

    // The random invoice number, invoice date and the date the downpayment is due (never later than check-in)
    $invoiceNo = invoice_number($conn, $booking['reservation_ids'] ?? [$booking['reservation_id']]);

    $invoiceDate = new DateTime('today');
    $due         = (clone $invoiceDate)->modify("+{$dueDays} days");
    $checkIn     = DateTime::createFromFormat('!Y-m-d', (string) $booking['check_in']);
    if ($checkIn && $due > $checkIn) {
        $due = $checkIn;
    }

    // Reservation numbers of this booking
    $reservationIds = array_map('intval', $booking['reservation_ids'] ?? [$booking['reservation_id']]);
    $reservationNos = implode(', ', $reservationIds);

    // Live status: changes when an admin accepts or cancels the booking
    // Live status: changes when an admin accepts or cancels the booking
    $status = booking_status($conn, $reservationIds);

    // A proof of payment is required before the invoice can be opened; without one, go back to the payment page
    // A proof of payment is required before the invoice can be opened.
    // Pending reservation + no proof yet -> back to the payment page.
    ensure_proof_table($conn);
    if ($status === 'Pending') {
        $stmtP = $conn->prepare("SELECT COUNT(*) FROM payment_proofs WHERE reservation_id = ?");
        $ridP  = (int) $booking['reservation_id'];
        $stmtP->bind_param("i", $ridP);
        $stmtP->execute();
        if ((int) $stmtP->get_result()->fetch_row()[0] === 0) {
            header('Location: payment.php');
            exit;
        }
    }

    // Was the invoice emailed to the guest? (sent by mailer.php when the proof of payment was submitted)
    // Was the invoice emailed to the guest? (sent by mailer.php when the proof of payment was submitted)
    require_once __DIR__ . '/mailer.php';
    ensure_email_table($conn);
    $stmtM = $conn->prepare("SELECT received_sent_at, confirmed_sent_at, last_error FROM invoice_emails WHERE reservation_id = ?");
    $ridM  = (int) $booking['reservation_id'];
    $stmtM->bind_param("i", $ridM);
    $stmtM->execute();
    $mailInfo = $stmtM->get_result()->fetch_assoc() ?: null;
    $emailSent = !empty($mailInfo['received_sent_at']);

    // AUTOMATIC retry: if the invoice email was not sent yet, try again when the guest opens this page (at most once every 30 seconds)
    // AUTOMATIC retry: if the invoice email was not sent yet (for example the mail server was down
    // when the proof was submitted), try again by itself when the guest opens this page.
    // Only guests who already sent a proof of payment, and at most once every 30 seconds per visitor.
    if (($status === 'Pending' || $status === 'Confirmed') && time() - (int) ($_SESSION['mail_try_at'] ?? 0) >= 30) {
        $needMail = $status === 'Confirmed' ? empty($mailInfo['confirmed_sent_at']) : empty($mailInfo['received_sent_at']);
        if ($needMail) {
            $stmtH = $conn->prepare("SELECT COUNT(*) FROM payment_proofs WHERE reservation_id = ?");
            $stmtH->bind_param("i", $ridM);
            $stmtH->execute();
            if ((int) $stmtH->get_result()->fetch_row()[0] > 0) {
                $_SESSION['mail_try_at'] = time();
                send_invoice_email($conn, $booking, true, $status);
                // read the result again for the notice below
                $stmtM->execute();
                $mailInfo  = $stmtM->get_result()->fetch_assoc() ?: null;
                $emailSent = !empty($mailInfo['received_sent_at']);
            }
        }
    }

    // Cancel button: available until check-in; refundable only CANCEL_MIN_DAYS or more days ahead
    // Cancel button: available until check-in; refundable only CANCEL_MIN_DAYS or more days ahead
    $canCancel = ($status === 'Pending' || $status === 'Confirmed')
        && can_cancel($status, (string) $booking['check_in']);
    $cancelRefundable = $canCancel && is_refundable((string) $booking['check_in']);
    $cancelBlocked = false;
}

// Title and message shown for each reservation status
$statusInfo = [
    'Pending'   => ['Pending confirmation', 'Your reservation is waiting for the hotel to accept it. This page updates automatically once it is accepted.'],
    'Confirmed' => ['Confirmed', 'Your reservation has been accepted by the hotel. We look forward to welcoming you!'],
    'Completed' => ['Completed', 'This stay has been completed. Thank you for staying with us!'],
    'Cancelled' => ['Cancelled', 'This reservation has been cancelled. Any payment made will be refunded within ' . REFUND_TEXT . '. Please contact the hotel if you have any questions.'],
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Page layout -->
    <title>Hotel Invoice | <?php echo htmlspecialchars($hotelName); ?></title>
    <!-- Main stylesheet, invoice stylesheet and background music script -->
    <link rel="stylesheet" href="Design.css">
    <link rel="stylesheet" href="invoice.css?v=<?php echo filemtime(__DIR__ . '/invoice.css'); ?>">
    <script src="music.js"></script>
    <!-- Print rules live here too, so the invoice prints on ONE page even if invoice.css is cached -->
    <!-- Styles for the email notice -->
    <style>
        /* "Your invoice was sent to your email" notice */
        .inv-mailnote { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 16px; padding: 14px 18px; border-radius: 14px; line-height: 1.5; background: #e5e9cf; color: #2f4a3a; border: 1.5px solid #b9c79a; }
        .inv-mailnote .ic { flex: none; width: 26px; height: 26px; border-radius: 50%; background: #3f8f4f; color: #fff; text-align: center; line-height: 26px; font-weight: bold; }
        .inv-mailnote.warn { background: #fbefd9; border-color: #e3c58a; color: #6b4a12; }
        .inv-mailnote.warn .ic { background: #c88a1c; }
        .inv-mailnote small { display: block; opacity: .85; }
    </style>
    <!-- Print styles: hide the menus and buttons so the invoice fits one page -->
    <style media="print">
        .inv-mailnote { display: none !important; }
        @page { size: A4 portrait; margin: 8mm 10mm; }
        .member-banner, .member-dialog, .navbar, .inv-actions, .inv-side,
        #musicButton, .music-toggle, #chatToggle, #chatWindow { display: none !important; }
        html, body { background: #fff !important; height: auto !important; min-height: 0 !important; }
        body { padding: 0 !important; margin: 0 !important; }
        .inv-wrap { margin: 0 !important; max-width: none !important; padding: 0 !important; }
        .inv-layout { display: block !important; }
        .inv-sheet { border: 0 !important; border-radius: 0 !important; padding: 0 !important;
                     font-size: 11px !important; line-height: 1.3 !important; }
        .inv-sheet h1 { font-size: 17px !important; margin: 0 0 8px !important; }
        .inv-head { margin-bottom: 8px !important; gap: 16px !important; }
        .inv-head p { margin: 1px 0 !important; }
        .inv-head .right { min-width: 220px !important; }
        .inv-sheet table { margin-bottom: 7px !important; break-inside: avoid; page-break-inside: avoid; }
        .inv-sheet th, .inv-sheet td { padding: 2px 8px !important; }
        .inv-total { margin: -2px 0 6px !important; }
        .inv-total p { margin: 1px 0 !important; }
        .inv-sheet p { margin: 3px 0 !important; }
        .inv-sheet ol { margin: 3px 0 6px !important; padding-left: 18px !important; }
        .inv-sheet ol li { margin-bottom: 1px !important; }
        .inv-note { margin-top: 6px !important; }
    </style>
</head>
<body>

<!-- Navigation bar -->
<?php include __DIR__ . '/navbar.php'; ?>

<!-- Invoice content -->
<div class="inv-wrap">

<!-- A booking exists: show the invoice -->
<?php if ($booking): ?>

<div class="inv-layout">
<!-- LEFT: the invoice and its buttons -->
<div class="inv-main">

    <!-- Colours for the email notice box (written inline so it always looks right) -->
    <?php
    // Inline styles for the email notice (inline on purpose, so it always looks right)
    $noteBox  = 'display:flex;gap:12px;align-items:flex-start;margin:0 0 16px;padding:14px 18px;border-radius:14px;line-height:1.5;';
    $noteOk   = $noteBox . 'background:#e5e9cf;color:#2f4a3a;border:1.5px solid #b9c79a;';
    $noteWarn = $noteBox . 'background:#fbefd9;color:#6b4a12;border:1.5px solid #e3c58a;';
    $icon     = 'flex:none;width:26px;height:26px;border-radius:50%;color:#fff;text-align:center;line-height:26px;font-weight:bold;';
    $small    = 'display:block;opacity:.85;font-size:.9em;margin-top:4px;';
    ?>

    <!-- Notice: the invoice was automatically sent to the guest's email (guests without a membership account cannot open it later) -->
    <?php if ($emailSent): ?>
        <div class="inv-mailnote" id="invMailNote" role="status" style="<?php echo $noteOk; ?>">
            <span class="ic" style="<?php echo $icon; ?>background:#3f8f4f;">&#10003;</span>
            <div>
                <strong>Your invoice has been sent to your email address.</strong>
                A copy was emailed to <strong><?php echo h_inv($booking['email']); ?></strong>. Please keep that email, you can open or print your invoice from it anytime.
                <?php if (!empty($mailInfo['confirmed_sent_at'])): ?>
                    <small style="<?php echo $small; ?>">We also emailed you the confirmed invoice after the hotel accepted your reservation.</small>
                <?php else: ?>
                    <small style="<?php echo $small; ?>">You will get another email once the hotel accepts your reservation.</small>
                <?php endif; ?>
                <small style="<?php echo $small; ?>">Cannot find it? Please check your spam or junk folder.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="inv-mailnote warn" id="invMailNote" role="status" style="<?php echo $noteWarn; ?>">
            <span class="ic" style="<?php echo $icon; ?>background:#c88a1c;">!</span>
            <div>
                <strong>We could not send your invoice to <?php echo h_inv($booking['email']); ?> yet.</strong>
                We will keep trying automatically whenever you open this page. For now, please print or save this page.
                <?php if (MAIL_SHOW_ERRORS): ?>
                    <small style="<?php echo $small; ?>">
                        Reason (shown while the email is being set up): <?php echo !empty($mailInfo['last_error']) ? h_inv($mailInfo['last_error']) : 'not tried yet - wait 30 seconds and refresh this page.'; ?>
                    </small>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- THE INVOICE SHEET -->
    <div class="inv-sheet">

        <h1>Hotel Invoice</h1>

        <!-- Hotel details and reservation / invoice numbers -->
        <div class="inv-head">
            <div class="left">
                <p><strong>Hotel Name:</strong> <?php echo htmlspecialchars($hotelName); ?></p>
                <p><strong>Address:</strong> <?php echo htmlspecialchars($hotelAddress); ?></p>
                <p><strong>Contact:</strong> <?php echo htmlspecialchars($hotelContact); ?></p>
            </div>
            <div class="right">
                <p><strong>Reservation No:</strong> <?php echo htmlspecialchars($reservationNos); ?></p>
                <p><strong>Invoice Number:</strong> <?php echo htmlspecialchars($invoiceNo); ?></p>
                <p><strong>Date:</strong> <?php echo $invoiceDate->format('F j, Y'); ?></p>
            </div>
        </div>

        <!-- Guest details -->
        <table>
            <tr><th colspan="2">Guest Details</th></tr>
            <tr><td class="lbl">Name:</td><td><?php echo htmlspecialchars($booking['fullname']); ?></td></tr>
            <tr><td class="lbl">Email:</td><td><?php echo htmlspecialchars($booking['email']); ?></td></tr>
            <tr><td class="lbl">Contact:</td><td><?php echo htmlspecialchars($booking['contact'] ?? ''); ?></td></tr>
        </table>

        <!-- Stay details: dates, rooms, rate, nights, guests -->
        <table>
            <tr><th colspan="2">Stay Details</th></tr>
            <tr><td class="lbl">Check-in Date:</td><td><?php echo fdate($booking['check_in']); ?> (from 2:00 PM)</td></tr>
            <tr><td class="lbl">Check-out Date:</td><td><?php echo fdate($booking['check_out']); ?> (until 12:00 NN)</td></tr>
            <tr>
                <td class="lbl">Room Type:</td>
                <td>
                    <?php if (!empty($lines)): ?>
                        <?php foreach ($lines as $line): ?>
                            <?php echo htmlspecialchars($line['room_name']); ?>
                            <?php echo $line['qty'] > 1 ? '&times; ' . (int) $line['qty'] : ''; ?>
                            (<?php echo htmlspecialchars($line['rate_name']); ?>)<br>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php echo htmlspecialchars($booking['room_name']); ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if (!empty($lines)): ?>
            <tr>
                <td class="lbl">Room Rate per Night:</td>
                <td>
                    <?php foreach ($lines as $line): ?>
                        <?php echo peso($line['rate_per_night']); ?><br>
                    <?php endforeach; ?>
                </td>
            </tr>
            <?php endif; ?>
            <tr><td class="lbl">Number of Nights:</td><td><?php echo $nights; ?></td></tr>
            <tr><td class="lbl">Number of Guests:</td><td><?php echo (int) $booking['guests']; ?></td></tr>
        </table>

        <!-- Summary of charges -->
        <table>
            <tr><th>Summary of Charges</th><th class="amt">Amount (PHP)</th></tr>
            <tr><td>Accommodation (Room Charges)</td><td class="amt"><?php echo peso($accommodation); ?></td></tr>
            <tr><td>Meals (<?php echo h_inv($mealLabel); ?>)</td><td class="amt"><?php echo peso($meals); ?></td></tr>
            <?php if ($extraFees > 0): ?>
            <tr><td>Extra Person Fee (<?php echo (int) $extraGuests; ?> extra guest<?php echo $extraGuests > 1 ? 's' : ''; ?>)</td><td class="amt"><?php echo peso($extraFees); ?></td></tr>
            <?php endif; ?>
            <tr><td>Other Services</td><td class="amt"><?php echo peso(0); ?></td></tr>
            <tr><td><strong>Subtotal</strong></td><td class="amt"><strong><?php echo peso($booking['subtotal']); ?></strong></td></tr>
        </table>

        <!-- Tax details -->
        <table>
            <tr><th>Tax Details</th><th class="amt">Amount (PHP)</th></tr>
            <tr><td>Taxes and fees @ <?php echo rtrim(rtrim(number_format(TAX_RATE * 100, 2), '0'), '.'); ?>%</td><td class="amt"><?php echo peso($booking['taxes']); ?></td></tr>
            <tr><td><strong>Total Tax</strong></td><td class="amt"><strong><?php echo peso($booking['taxes']); ?></strong></td></tr>
        </table>

        <!-- Totals: amount due, downpayment, deposit, paid now and balance at check-in -->
        <div class="inv-total">
            <p><strong>Total Amount Due: <?php echo peso($booking['total_amount']); ?></strong></p>
            <p>Downpayment (<?php echo (int) round(DOWNPAYMENT_RATE * 100); ?>% of room charges): <?php echo peso($booking['downpayment']); ?></p>
            <p>Taxes and fees: <?php echo peso($booking['taxes']); ?></p>
            <p>Security deposit (refundable): <?php echo peso($booking['security_deposit'] ?? 0); ?></p>
            <p><strong>Total paid now by QR: <?php echo peso($booking['total_now'] ?? ($booking['downpayment'] + $booking['taxes'])); ?></strong></p>
            <p>Balance upon check-in: <?php echo peso($booking['balance']); ?></p>
        </div>

        <!-- Reservation status (updated live by the script below) -->
        <p>Reservation Status:
            <span class="badge badge-<?php echo h_inv($status); ?>" id="invStatusBadge"><?php echo h_inv($statusInfo[$status][0]); ?></span>
        </p>
        <p id="invStatusNote"><?php echo h_inv($statusInfo[$status][1]); ?></p>
        <p id="invDueNote" <?php echo $status === 'Pending' ? '' : 'style="display:none"'; ?>>Please pay the downpayment, taxes and security deposit by <strong><?php echo $due->format('F j, Y'); ?></strong> to confirm your reservation. <a href="payment.php">Show payment QR codes</a></p>
        <p>Accepted Payment Methods: Cash, Credit/Debit Card, Online Transfer, etc.</p>

        <!-- Terms and conditions -->
        <p><strong>Terms &amp; Conditions:</strong></p>
        <ol>
            <li>All amounts shown include taxes and fees.</li>
            <li>An extra person fee applies to Standard Rooms with more than 3 guests (₱1,000 per extra person, maximum 4 guests) and to the Event Hall above 30 guests (₱500 per extra person, maximum 40 guests).</li>
            <li>Check-in time: 2:00 PM, Check-out time: 12:00 NN.</li>
            <li>A <?php echo (int) round(DOWNPAYMENT_RATE * 100); ?>% downpayment on the room charges, the taxes and fees, and a security deposit are paid by QR to confirm the reservation; the balance is paid upon check-in.</li>
            <li>The security deposit is refundable within <?php echo REFUND_TEXT; ?> after check-out when there is no damage or loss to hotel property.</li>
            <li>Cancellations made at least <?php echo CANCEL_MIN_DAYS; ?> days before check-in are refunded within <?php echo REFUND_TEXT; ?>. Cancellations made less than <?php echo CANCEL_MIN_DAYS; ?> days before check-in are strictly non-refundable.</li>
            <li>Guests are liable for any damage or loss to hotel property. Smoking inside guest rooms is prohibited (&#8369;2,000 fine).</li>
        </ol>

        <p class="inv-note">For any queries regarding this invoice or to request a duplicate copy, please contact us at the details provided above.</p>
        <p>Thank you for choosing <?php echo htmlspecialchars($hotelName); ?>. We hope you have a pleasant stay!</p>

    </div>

    <!-- Buttons: Print, Cancel, Track Invoice, Back to Homepage -->
    <div class="inv-actions">
        <button class="btn" onclick="window.print()">Print Invoice</button>
        <?php if (!empty($canCancel)): ?>
            <button type="button" class="btn js-cancel" data-ids="<?php echo h_inv(implode(',', $reservationIds)); ?>" data-refundable="<?php echo !empty($cancelRefundable) ? '1' : '0'; ?>">Cancel Reservation</button>
        <?php elseif (!empty($cancelBlocked)): ?>
            <button type="button" class="btn" disabled title="Cancellation is only allowed <?php echo CANCEL_MIN_DAYS; ?> or more days before check-in">Cancel Reservation</button>
        <?php endif; ?>
        <a href="track_invoice.php" class="btn">Track Invoice Status</a>
        <a href="Homepage.php" class="btn">Back to Homepage</a>
    </div>
    <p class="inv-cancel-note">Keep your invoice number <strong><?php echo h_inv($invoiceNo); ?></strong>. You can use it with your booking email on <a href="track_invoice.php">Track Invoice Status</a> to check or cancel this reservation anytime, even without an account.</p>
    <?php if (!empty($cancelRefundable)): ?>
        <p class="inv-cancel-note">Cancel at least <?php echo CANCEL_MIN_DAYS; ?> days before check-in and your payment will be refunded within <strong><?php echo REFUND_TEXT; ?></strong>.</p>
    <?php elseif (!empty($canCancel)): ?>
        <p class="inv-cancel-note">Check-in is less than <?php echo CANCEL_MIN_DAYS; ?> days away, so you can still cancel but your payment will be <strong>non-refundable</strong>. You will be asked to confirm.</p>
    <?php endif; ?>

</div><!-- /inv-main -->

<!-- RIGHT: map and estimated time of arrival (ETA) -->
<aside class="inv-side">
    <div class="eta-card">
        <h2>Estimated Time of Arrival</h2>
        <p class="sub"><?php echo htmlspecialchars($hotelName); ?> &ndash; <?php echo htmlspecialchars($hotelAddress); ?></p>

        <div id="etaMap"></div>

        <div class="eta-info" id="etaInfo">
            Tap <strong>Show my ETA</strong> to see how long it takes to get here from where you are.
        </div>

        <div class="eta-actions">
            <button type="button" class="btn" id="etaLocate">Show my ETA</button>
            <a class="btn" id="etaGmaps" target="_blank" rel="noopener"
               href="https://www.google.com/maps/dir/?api=1&amp;destination=<?php echo $hotelLat . ',' . $hotelLng; ?>">Open in Google Maps</a>
        </div>

        <p class="eta-checkin">
            Check-in is from 2:00 PM on <strong><?php echo fdate($booking['check_in']); ?></strong>.
            Travel time is an estimate for driving and may vary with traffic.
        </p>
    </div>
</aside>

</div><!-- /inv-layout -->

<!-- No booking found: show a message and links -->
<?php else: ?>

    <div class="inv-sheet" style="text-align:center;">
        <p>No booking information found.</p>
        <a href="booking.php" class="btn">Book a Room</a>
        <a href="track_invoice.php" class="btn">Track Invoice Status</a>
        <a href="Homepage.php" class="btn">Back to Homepage</a>
    </div>
    <p class="inv-cancel-note">Keep your invoice number <strong><?php echo h_inv($invoiceNo); ?></strong>. You can use it with your booking email on <a href="track_invoice.php">Track Invoice Status</a> to check or cancel this reservation anytime, even without an account.</p>

<?php endif; ?>

</div>

<!-- Scripts (only when there is a booking) -->
<?php if ($booking): ?>
<!-- Script: checks the status every 15 seconds and updates the page without reloading -->
<script>
(function () {
    var info = <?php echo json_encode($statusInfo); ?>;
    var current = <?php echo json_encode($status); ?>;
    var badge = document.getElementById('invStatusBadge');
    var note  = document.getElementById('invStatusNote');
    var due   = document.getElementById('invDueNote');
    if (!badge) return;

    function check() {
        fetch('invoice_status.php', { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.status || d.status === current || !info[d.status]) return;
                current = d.status;
                badge.className = 'badge badge-' + current;
                badge.textContent = info[current][0];
                note.textContent = info[current][1];
                if (due) due.style.display = current === 'Pending' ? '' : 'none';
            })
            .catch(function () {});
    }
    setInterval(check, 15000);
})();
</script>
<!-- Script: the ETA map (Leaflet + OpenStreetMap) and the route time from the guest's location -->
<script>
(function () {
    var HOTEL = [<?php echo $hotelLat; ?>, <?php echo $hotelLng; ?>];
    var mapEl = document.getElementById('etaMap');
    if (!mapEl) return;

    // Loads the map library (stylesheet and script)
    function load(cb) {
        if (window.L) { cb(); return; }
        // Wait for BOTH the stylesheet and the script, otherwise the map is built
        // without Leaflet's CSS and the tiles show up scattered and overflowing.
        var pending = 2;
        function ready() { if (--pending === 0) cb(); }
        function fail() {
            document.getElementById('etaInfo').textContent = 'The map could not be loaded. Please check your internet connection.';
        }
        var css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css';
        css.onload = ready;
        css.onerror = fail;
        document.head.appendChild(css);
        var js = document.createElement('script');
        js.src = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js';
        js.onload = ready;
        js.onerror = fail;
        document.head.appendChild(js);
    }

    // Turns seconds into "1 hr 5 min"
    function fmtDuration(sec) {
        var m = Math.round(sec / 60), h = Math.floor(m / 60);
        m = m % 60;
        return h > 0 ? h + ' hr ' + m + ' min' : m + ' min';
    }

    // Build the map, put a marker on the hotel
    load(function () {
        var map = L.map(mapEl).setView(HOTEL, 14);
        setTimeout(function () { map.invalidateSize(); }, 300);
        window.addEventListener('load', function () { map.invalidateSize(); });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        L.marker(HOTEL).addTo(map).bindPopup('<?php echo htmlspecialchars($hotelName, ENT_QUOTES); ?>').openPopup();

        var routeLine = null, youMarker = null;
        var btn  = document.getElementById('etaLocate');
        var info = document.getElementById('etaInfo');
        var gmaps = document.getElementById('etaGmaps');

        // "Show my ETA": find the guest's location, ask the route service for the driving time and draw the route
        btn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                info.textContent = 'Your browser does not support location. Use "Open in Google Maps" instead.';
                return;
            }
            btn.disabled = true;
            info.textContent = 'Finding your location...';

            navigator.geolocation.getCurrentPosition(function (pos) {
                var me = [pos.coords.latitude, pos.coords.longitude];

                gmaps.href = 'https://www.google.com/maps/dir/?api=1&origin=' + me[0] + ',' + me[1] +
                             '&destination=' + HOTEL[0] + ',' + HOTEL[1];

                var url = 'https://router.project-osrm.org/route/v1/driving/' +
                          me[1] + ',' + me[0] + ';' + HOTEL[1] + ',' + HOTEL[0] +
                          '?overview=full&geometries=geojson';

                fetch(url).then(function (r) { return r.json(); }).then(function (data) {
                    if (!data.routes || !data.routes.length) throw new Error('no route');
                    var r = data.routes[0];

                    if (routeLine) map.removeLayer(routeLine);
                    if (youMarker) map.removeLayer(youMarker);

                    routeLine = L.geoJSON(r.geometry, { style: { color: '#395442', weight: 5, opacity: .85 } }).addTo(map);
                    youMarker = L.circleMarker(me, { radius: 8, color: '#fff', weight: 2, fillColor: '#2a6fdb', fillOpacity: 1 })
                                 .addTo(map).bindPopup('You are here');
                    map.fitBounds(routeLine.getBounds(), { padding: [30, 30] });

                    var arrive = new Date(Date.now() + r.duration * 1000);
                    var hh = arrive.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

                    info.innerHTML =
                        '<strong class="big">' + fmtDuration(r.duration) + '</strong>' +
                        'Distance: <strong>' + (r.distance / 1000).toFixed(1) + ' km</strong><br>' +
                        'If you leave now, you would arrive around <strong>' + hh + '</strong>.';
                }).catch(function () {
                    info.textContent = 'Could not calculate the route right now. Use "Open in Google Maps" instead.';
                }).then(function () { btn.disabled = false; });

            }, function () {
                info.textContent = 'Location permission was denied. Allow location access, or use "Open in Google Maps".';
                btn.disabled = false;
            }, { enableHighAccuracy: true, timeout: 15000 });
        });
    });
})();
</script>
<?php endif; ?>

<!-- Script: shrinks the invoice to fit one page when printing -->
<script>
/* Safety net: if the invoice is still taller than one A4 page when printing
   (for example a booking with many room lines), shrink it to fit one page. */
(function () {
    var MAX_PX = 1000; /* A4 height minus margins, in CSS px, with a little spare */
    function fit() {
        var sheet = document.querySelector('.inv-sheet');
        if (!sheet) return;
        sheet.style.zoom = '';
        var h = sheet.getBoundingClientRect().height;
        if (h > MAX_PX) { sheet.style.zoom = (MAX_PX / h).toFixed(3); }
    }
    function reset() {
        var sheet = document.querySelector('.inv-sheet');
        if (sheet) sheet.style.zoom = '';
    }
    window.addEventListener('beforeprint', fit);
    window.addEventListener('afterprint', reset);
    if (window.matchMedia) {
        var mq = window.matchMedia('print');
        var h = function (e) { if (e.matches) { fit(); } else { reset(); } };
        if (mq.addEventListener) { mq.addEventListener('change', h); }
        else if (mq.addListener) { mq.addListener(h); }
    }
})();
</script>
<!-- Page scripts and chat assistant -->
<script src="JavaScriptt.js"></script>

<script src="chatbot.js"></script>
<!-- The cancel popup (see cancel_modal.php) -->
<?php if (!empty($canCancel)) { include __DIR__ . '/cancel_modal.php'; } ?>
</body>
</html>