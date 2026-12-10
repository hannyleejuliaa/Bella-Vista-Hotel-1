<?php

// Handles the booking form: validates everything, saves the reservations, then goes to payment. Start the session and load files.
session_start();

include __DIR__ . "/database.php";
include __DIR__ . "/booking_config.php";
include_once __DIR__ . "/booking_lib.php";

// Only accept form submissions (POST)
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: booking.php");
    exit;
}

// Get form information

// Read the guest details from the form
$firstName = trim($_POST['first_name'] ?? '');
$middleName = trim($_POST['middle_name'] ?? '');
$surname = trim($_POST['surname'] ?? '');
$fullname = trim(implode(' ', array_filter([$firstName, $middleName, $surname], 'strlen')));
$email = trim($_POST['email'] ?? '');
$contact = trim($_POST['contact'] ?? '');

$checkIn = $_POST['check_in'] ?? '';
$checkOut = $_POST['check_out'] ?? '';

// Rooms chosen on the booking page (JSON list)

// The room list sent by the booking page (JSON), turned into an array
$cart = json_decode($_POST['cart'] ?? '', true);

// Validate information

// Check the guest details, email, phone number (+639...) and the terms checkbox
if (
    !preg_match('/^\p{L}[\p{L} .\'\-]+$/u', $firstName) ||
    ($middleName !== '' && !preg_match('/^\p{L}[\p{L} .\'\-]+$/u', $middleName)) ||
    !preg_match('/^\p{L}[\p{L} .\'\-]+$/u', $surname) ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !preg_match('/\.com$/i', $email) ||
    !preg_match('/^\+639\d{9}$/', $contact) ||
    !is_array($cart) || count($cart) === 0 ||
    empty($_POST['agree'])
) {
    die("Please provide valid booking information.");
}

// Validate dates

// Check the dates: real dates, not in the past, check-out after check-in
$in = DateTime::createFromFormat('!Y-m-d', $checkIn);
$out = DateTime::createFromFormat('!Y-m-d', $checkOut);
$today = new DateTime('today');

if (
    !$in || !$out ||
    $in->format('Y-m-d') !== $checkIn ||
    $out->format('Y-m-d') !== $checkOut ||
    $in < $today ||
    $out <= $in
) {
    die("Invalid reservation dates.");
}

// Number of nights
$nights = $in->diff($out)->days;

// Load rooms

// Load all rooms from the database
$rooms = [];
$result = $conn->query("SELECT * FROM rooms");

while ($row = $result->fetch_assoc()) {
    $rooms[(int) $row['room_id']] = $row;
}

// Validate every selected room and work out the price on the server

// Check every selected room again on the server and work out the price (never trust the browser's numbers)
$lines = [];          // one entry per selected room line
$roomQty = [];        // total quantity requested per room type

foreach ($cart as $item) {

    $roomId   = filter_var($item['room_id'] ?? null, FILTER_VALIDATE_INT);
    $rate     = $item['rate'] ?? '';
    $qty      = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
    $adults   = filter_var($item['adults'] ?? null, FILTER_VALIDATE_INT);
    $children = filter_var($item['children'] ?? 0, FILTER_VALIDATE_INT);

    if (
        !$roomId || !isset($rooms[$roomId]) ||
        !rate_allowed((int) $roomId, $rate) ||
        !$qty || $qty < 1 || $qty > room_units((int) $roomId) ||
        !$adults || $adults < 1 ||
        $children === false || $children < 0
    ) {
        die("Please provide valid booking information.");
    }

    $room = $rooms[$roomId];
    $guests = $adults + $children;

    if ($guests > max_guests($room)) {
        die("The selected room cannot accommodate that number of guests.");
    }

    $roomQty[$roomId] = ($roomQty[$roomId] ?? 0) + $qty;

    if ($roomQty[$roomId] > room_units((int) $roomId)) {
        die("You can book at most " . room_units((int) $roomId) . " of the " . $room['room_name'] . ".");
    }

    // Price of ONE room for the whole stay
    // Price of ONE room for the whole stay

    // Extra person fee (Standard: more than 3 guests, Event Hall: more than 30 guests)
    $extraPersons = extra_persons($room, $guests);
    $extraUnit    = extra_fee_for_stay($room, $guests, $nights);

    $nightly = $room['price'] + meal_per_guest($rate) * $guests;
    $unitSubtotal = $nightly * $nights + $extraUnit;
    $unitTotal = round($unitSubtotal * (1 + TAX_RATE), 2);

    $lines[] = [
        'room_id'       => $roomId,
        'deposit_unit'  => security_deposit_for((int) $roomId),
        'room_name'     => $room['room_name'],
        'rate'          => $rate,
        'rate_name'     => RATE_PLANS[$rate],
        'qty'           => $qty,
        'adults'        => $adults,
        'children'      => $children,
        'guests'        => $guests,
        'extra_persons' => $extraPersons,
        'extra_unit'    => $extraUnit,
        'unit_subtotal' => $unitSubtotal,
        'unit_total'    => $unitTotal,
    ];
}

// Make sure extra database columns/tables exist
ensure_deposit_columns($conn);
ensure_maintenance_table($conn);   // creates the table before the transaction starts (CREATE TABLE would end it)

// Use a transaction so everything is saved together or not at all
try {

    $conn->begin_transaction();

    // Check that enough rooms are free for the dates (locks the rows while checking)
    // Check overlapping reservations (each room type has room_units() rooms)

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS booked
         FROM reservations
         WHERE room_id = ?
         AND status <> 'Cancelled'
         AND check_in < ?
         AND check_out > ?
         FOR UPDATE"
    );

    // Units currently under maintenance
    $maint = maintenance_units($conn);

    foreach ($roomQty as $roomId => $qty) {

        $stmt->bind_param("iss", $roomId, $checkOut, $checkIn);
        $stmt->execute();

        $booked = (int) $stmt->get_result()->fetch_assoc()['booked'];

        // Units the admin put under maintenance cannot be booked
        $units = bookable_units((int) $roomId, $maint);

        if ($booked + $qty > $units) {
            $conn->rollback();
            $left = max(0, $units - $booked);
            die("Sorry, only " . $left . " " . $rooms[$roomId]['room_name'] . " unit(s) left for those dates.");
        }
    }

    // Is a customer logged in? (guests can book too)
    // Get logged-in user if available

    $userId = $_SESSION['user_id'] ?? null;

    // Save one reservation row for every room booked
    // Save one reservation row for every room booked

    $stmt = $conn->prepare(
        "INSERT INTO reservations
        (user_id, room_id, fullname, email, contact,
         check_in, check_out, guests, total_amount, downpayment, balance, security_deposit, extra_fee_total)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    $reservationIds = [];
    $subtotal = 0;
    $totalAmount = 0;
    $downTotal = 0;
    $depositTotal = 0;

    // Loop through each room line
    foreach ($lines as &$line) {

        // One reservation row per unit booked
        for ($i = 0; $i < $line['qty']; $i++) {

            // Paid now by QR: downpayment + taxes + security deposit. Balance is paid at check-in.
            // Paid now by QR: downpayment (share of the room subtotal) + taxes + refundable security deposit.
            // Balance = the rest of the room charges, paid upon check-in.
            $down = round($line['unit_subtotal'] * DOWNPAYMENT_RATE, 2);
            $bal  = round($line['unit_subtotal'] - $down, 2);
            $dep  = $line['deposit_unit'];
            $downTotal    += $down;
            $depositTotal += $dep;

            $stmt->bind_param(
                "iisssssiddddd",
                $userId,
                $line['room_id'],
                $fullname,
                $email,
                $contact,
                $checkIn,
                $checkOut,
                $line['guests'],
                $line['unit_total'],
                $down,
                $bal,
                $dep,
                $line['extra_unit']
            );

            $stmt->execute();

            // Remember the new reservation's ID
            $reservationIds[] = $conn->insert_id;
        }

        $line['line_subtotal'] = $line['unit_subtotal'] * $line['qty'];
        $line['line_total']    = $line['unit_total'] * $line['qty'];
        $line['extra_total']   = $line['extra_unit'] * $line['qty'];

        $subtotal    += $line['line_subtotal'];
        $totalAmount += $line['line_total'];
    }
    unset($line);

    // Everything saved: confirm the transaction
    $conn->commit();

// Something failed: undo everything
} catch (mysqli_sql_exception $e) {

    $conn->rollback();
    die("Unable to save reservation.");
}

// Taxes, invoice number and totals for the summary
$taxes = round($totalAmount - $subtotal, 2);
$invoiceNo = invoice_number($conn, $reservationIds);   // random, unguessable invoice number
$totalGuests = 0;
$roomNames = [];

foreach ($lines as $line) {
    $totalGuests += $line['guests'] * $line['qty'];
    $roomNames[] = $line['room_name'] . ($line['qty'] > 1 ? ' x' . $line['qty'] : '');
}

// Store the booking in the session for the payment and invoice pages
// Store booking information for invoice

$_SESSION['booking'] = [
    'reservation_id'  => $reservationIds[0],
    'reservation_ids' => $reservationIds,
    'invoice_no'      => $invoiceNo,
    'fullname'        => $fullname,
    'email'           => $email,
    'contact'         => $contact,
    'room_name'       => implode(', ', $roomNames),
    'check_in'        => $checkIn,
    'check_out'       => $checkOut,
    'nights'          => $nights,
    'guests'          => $totalGuests,
    'lines'           => $lines,
    'subtotal'        => $subtotal,
    'taxes'           => $taxes,
    'total_amount'    => $totalAmount,
    'downpayment'     => $downTotal,
    'security_deposit'=> $depositTotal,
    'total_now'       => round($downTotal + $taxes + $depositTotal, 2),
    'balance'         => round($subtotal - $downTotal, 2)
];

// Next step: pay with the QR codes, then the invoice
// Next step: pay with the QR codes, then the invoice

header("Location: payment.php");
exit;

?>