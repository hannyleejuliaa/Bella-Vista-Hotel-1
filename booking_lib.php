<?php
/* =========================================================
   Shared helpers for the booking steps
   ========================================================= */

require_once __DIR__ . '/booking_config.php';

// Load all rooms keyed by room_id
function load_rooms(mysqli $conn): array
{
    $rooms = [];
    $result = $conn->query("SELECT * FROM rooms");

    while ($row = $result->fetch_assoc()) {
        $rooms[(int) $row['room_id']] = $row;
    }

    return $rooms;
}

// ---------- Room maintenance ----------
// The admin can put some (or all) units of a room type under maintenance. Those units cannot be
// booked until the admin marks them as available again.

// Creates the room_maintenance table (units of a room that are temporarily unavailable) once per request
function ensure_maintenance_table(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS room_maintenance (
            maintenance_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            room_id INT(11) NOT NULL,
            units INT(11) NOT NULL DEFAULT 1,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            started_at DATETIME NOT NULL,
            started_by VARCHAR(120) NOT NULL DEFAULT '',
            ended_at DATETIME DEFAULT NULL,
            ended_by VARCHAR(120) DEFAULT NULL,
            INDEX idx_room_active (room_id, ended_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

// Units under maintenance right now for every room. Returns [room_id => units]
// Adds up how many units of each room are in maintenance now
function maintenance_units(mysqli $conn): array
{
    ensure_maintenance_table($conn);

    $out = [];
    $res = $conn->query("SELECT room_id, SUM(units) AS u FROM room_maintenance WHERE ended_at IS NULL GROUP BY room_id");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out[(int) $row['room_id']] = (int) $row['u'];
        }
    }
    return $out;
}

// Units of a room that can be sold at all (total units minus the ones under maintenance)
// Units that can still be sold (total units minus maintenance)
function bookable_units(int $roomId, array $maintenance): int
{
    return max(0, room_units($roomId) - ($maintenance[$roomId] ?? 0));
}

// Units still free for every room between two dates (a unit is taken by any
// reservation that overlaps the dates and is not cancelled; units under maintenance are not counted).
// Returns [room_id => units_left]
function rooms_left(mysqli $conn, string $checkIn, string $checkOut, ?array $rooms = null): array
{
    // Use the given room list, or load it from the database
    $rooms = $rooms ?? load_rooms($conn);

    // Count reservations that overlap the dates and are not cancelled, per room
    $booked = [];
    $stmt = $conn->prepare(
        "SELECT room_id, COUNT(*) AS booked
         FROM reservations
         WHERE COALESCE(status, 'Pending') <> 'Cancelled'
         AND check_in < ?
         AND check_out > ?
         GROUP BY room_id"
    );
    $stmt->bind_param("ss", $checkOut, $checkIn);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $booked[(int) $row['room_id']] = (int) $row['booked'];
    }

    // Subtract booked and maintenance units from each room's total
    $maint = maintenance_units($conn);

    $left = [];
    foreach ($rooms as $id => $room) {
        $left[(int) $id] = max(0, bookable_units((int) $id, $maint) - ($booked[(int) $id] ?? 0));
    }
    return $left;
}

// Validate the check-in / check-out dates. Returns the number of nights or 0.
// Check the dates (real dates, not in the past, check-out after check-in)
function stay_nights(string $checkIn, string $checkOut): int
{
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
        return 0;
    }

    return (int) $in->diff($out)->days;
}

// Validate the selected rooms and work out the price.
// Returns ['error' => string|null, 'cart' => normalized cart, 'lines' => [...], totals...]
function price_cart($cart, array $rooms, int $nights): array
{
    // Small helper that builds an error result
    $fail = function ($msg) {
        return ['error' => $msg];
    };

    // Nothing selected: error
    if (!is_array($cart) || count($cart) === 0) {
        return $fail("Please choose at least one room.");
    }

    // $lines = rows shown on the summary; $clean = safe copy of the cart; $roomQty = rooms requested per type
    $lines = [];
    $clean = [];
    $roomQty = [];
    $subtotal = 0;
    $total = 0;

    foreach ($cart as $item) {

        // Read and validate each chosen room (id, rate plan, quantity, adults, children)
        $roomId   = filter_var($item['room_id'] ?? null, FILTER_VALIDATE_INT);
        $rate     = $item['rate'] ?? '';
        $qty      = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
        $adults   = filter_var($item['adults'] ?? null, FILTER_VALIDATE_INT);
        $children = filter_var($item['children'] ?? 0, FILTER_VALIDATE_INT);

        // Reject anything invalid
        if (
            !$roomId || !isset($rooms[$roomId]) ||
            !rate_allowed((int) $roomId, $rate) ||
            !$qty || $qty < 1 || $qty > room_units((int) $roomId) ||
            !$adults || $adults < 1 ||
            $children === false || $children < 0
        ) {
            return $fail("Please provide valid booking information.");
        }

        // Count the guests and make sure the room can hold them
        $room = $rooms[$roomId];
        $guests = $adults + $children;

        if ($guests > max_guests($room)) {
            return $fail("The selected room cannot accommodate that number of guests.");
        }

        // Make sure the same room type is not booked more than its number of units
        $roomQty[$roomId] = ($roomQty[$roomId] ?? 0) + $qty;

        if ($roomQty[$roomId] > room_units((int) $roomId)) {
            return $fail("You can book at most " . room_units((int) $roomId) . " of the " . $room['room_name'] . ".");
        }

        // Extra person fee (Standard: more than 3 guests, Event Hall: more than 30 guests)
        $extraPersons = extra_persons($room, $guests);
        $extraUnit    = extra_fee_for_stay($room, $guests, $nights);

        // Price of one room for the whole stay: (room price + meals) x nights + extra person fee
        $nightly = $room['price'] + meal_per_guest($rate) * $guests;
        $unitSubtotal = $nightly * $nights + $extraUnit;
        // Same price with taxes added
        $unitTotal = round($unitSubtotal * (1 + TAX_RATE), 2);

        // Row for the price summary (all rooms of this line)
        $lines[] = [
            'room_name'     => $room['room_name'],
            'rate_name'     => RATE_PLANS[$rate],
            'qty'           => $qty,
            'adults'        => $adults,
            'children'      => $children,
            'guests'        => $guests,
            'line_subtotal' => $unitSubtotal * $qty,
            'extra_persons' => $extraPersons,
            'extra_unit'    => $extraUnit,
            'extra_total'   => $extraUnit * $qty,
        ];

        // Safe version of the cart item
        $clean[] = [
            'room_id'  => $roomId,
            'rate'     => $rate,
            'qty'      => $qty,
            'adults'   => $adults,
            'children' => $children,
        ];

        // Add this line to the running totals
        $subtotal += $unitSubtotal * $qty;
        $total    += $unitTotal * $qty;
    }

    // Return the result: totals and the taxes amount
    return [
        'error'    => null,
        'cart'     => $clean,
        'lines'    => $lines,
        'subtotal' => $subtotal,
        'taxes'    => round($total - $subtotal, 2),
        'total'    => $total,
    ];
}

// Current status of a group of reservations (one booking can hold several rooms).
// Returns Pending, Confirmed, Completed or Cancelled, based on what the admin has done.
// Combines the status of all reservations in one booking into a single status
function booking_status(mysqli $conn, array $ids): string
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return 'Pending';

    $in = implode(',', $ids);
    $res = $conn->query("SELECT COALESCE(status, 'Pending') AS s FROM reservations WHERE reservation_id IN ($in)");

    $found = [];
    while ($row = $res->fetch_assoc()) {
        $found[$row['s']] = true;
    }

    if (!$found)                              return 'Pending';
    if (isset($found['Pending']))             return 'Pending';    // still waiting on the hotel
    if (isset($found['Confirmed']))           return 'Confirmed';
    if (isset($found['Completed']))           return 'Completed';
    return 'Cancelled';
}

// ---------- Cancellation ----------

// Whole days from today until check-in (negative once check-in has passed)
// Days left before check-in
function days_until_checkin(string $checkIn): int
{
    $in = DateTime::createFromFormat('!Y-m-d', $checkIn);
    if (!$in) return -1;
    $today = new DateTime('today');
    $d = (int) $today->diff($in)->days;
    return $in < $today ? -$d : $d;
}

// A guest may cancel any Pending/Confirmed reservation until the check-in date passes.
// Whether it is refunded depends on is_refundable().
function can_cancel(?string $status, string $checkIn): bool
{
    $status = $status ?: 'Pending';
    return in_array($status, ['Pending', 'Confirmed'], true)
        && days_until_checkin($checkIn) >= 0;
}

// Refundable only when cancelled at least CANCEL_MIN_DAYS days before check-in.
// Closer than that, the cancellation is allowed but strictly non-refundable.
function is_refundable(string $checkIn): bool
{
    return days_until_checkin($checkIn) >= CANCEL_MIN_DAYS;
}

// ---------- Payment (downpayment + taxes + security deposit) ----------

// Adds the security-deposit columns to `reservations` if the database was created before they existed
// Create the deposit columns if the database is older
function ensure_deposit_columns(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $has = $conn->query("SHOW COLUMNS FROM reservations LIKE 'security_deposit'");
    if ($has && $has->num_rows === 0) {
        $conn->query("ALTER TABLE reservations ADD COLUMN security_deposit DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    }
    $has = $conn->query("SHOW COLUMNS FROM reservations LIKE 'deposit_status'");
    if ($has && $has->num_rows === 0) {
        // Held -> Refunded (no damages) or Withheld (damages found)
        $conn->query("ALTER TABLE reservations ADD COLUMN deposit_status VARCHAR(20) NOT NULL DEFAULT 'Held'");
    }
}

// What the guest pays now through the three QR codes.
// $cart = normalized cart (room_id, qty, ...). Downpayment is a share of the room subtotal (before taxes).
// Calculates the amounts due now: downpayment, taxes, deposit, and the balance paid at check-in
function due_now(float $subtotal, float $taxes, array $cart): array
{
    $down = round($subtotal * DOWNPAYMENT_RATE, 2);
    $deposit = 0.0;
    foreach ($cart as $c) {
        $deposit += security_deposit_for((int) $c['room_id']) * (int) $c['qty'];
    }
    return [
        'downpayment'      => $down,
        'taxes'            => round($taxes, 2),
        'security_deposit' => round($deposit, 2),
        'total_now'        => round($down + $taxes + $deposit, 2),
        'balance'          => round($subtotal - $down, 2),   // room charges paid on check-in
    ];
}

// ---------- Proof of payment ----------

// Creates the table that stores the guests' proofs of payment (runs only once per request).
// One row = one proof: which reservation, which e-bank, the transaction ID and the screenshot path.
// UNIQUE (method, transaction_id) stops the same receipt from being used twice.
// Creates the payment_proofs table once per request
function ensure_proof_table(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS payment_proofs (
            proof_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reservation_id INT(11) NOT NULL,
            invoice_no VARCHAR(30) NOT NULL,
            method VARCHAR(30) NOT NULL,
            transaction_id VARCHAR(20) NOT NULL,
            screenshot VARCHAR(255) NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            submitted_at DATETIME NOT NULL,
            INDEX idx_res (reservation_id),
            UNIQUE KEY uq_txn (method, transaction_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

// The transaction ID / UTR / reference number: digits only, exactly 6 or 13 of them
// Checks that a transaction ID is digits only and has an allowed length
function valid_transaction_id(string $id): bool
{
    return preg_match('/^\d+$/', $id) === 1 && in_array(strlen($id), PROOF_ID_LENGTHS, true);
}


// ---------- Random invoice number + guest tracking ----------
// The invoice number is random (BV-XXXX-XXXX-XXXX) so nobody can guess another guest's number.
// Guests (members or not) use it together with their booking email on track_invoice.php to see their
// status and to cancel.

// Characters allowed in invoice numbers (looks-alike characters removed)
const INVOICE_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no 0/O/1/I/L, easy to read out loud
const TRACK_MAX_FAILS       = 8;     // wrong lookups allowed ...
const TRACK_WINDOW_MINUTES  = 15;    // ... per visitor (IP address) in this many minutes

// Creates the invoice_codes table and the track_attempts table (failed lookups)
function ensure_invoice_code_table(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS invoice_codes (
            code_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reservation_id INT(11) NOT NULL,
            reservation_ids VARCHAR(255) NOT NULL,
            invoice_no VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_invoice (invoice_no),
            UNIQUE KEY uq_res (reservation_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS track_attempts (
            attempt_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            attempted_at DATETIME NOT NULL,
            INDEX idx_ip_time (ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

// A new random invoice number, for example BV-7K3M-9QX4-TD2P (12 random characters = about 59 bits)
// Creates a random invoice number
function make_invoice_code(): string
{
    $n = strlen(INVOICE_CODE_ALPHABET);
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        $out .= INVOICE_CODE_ALPHABET[random_int(0, $n - 1)];
        if ($i % 4 === 3 && $i < 11) $out .= '-';
    }
    return 'BV-' . $out;
}

// The invoice number of a booking (all its reservation ids). Created the first time it is asked for.
// Returns the invoice number for a booking (creates one if it does not exist yet)
function invoice_number(mysqli $conn, array $reservationIds): string
{
    ensure_invoice_code_table($conn);

    $ids = array_values(array_unique(array_filter(array_map('intval', $reservationIds))));
    if (!$ids) return '';
    $first = $ids[0];

    $find = $conn->prepare("SELECT invoice_no FROM invoice_codes WHERE reservation_id = ?");
    $find->bind_param("i", $first);
    $find->execute();
    $row = $find->get_result()->fetch_assoc();
    if ($row) return $row['invoice_no'];

    // Try a few times in case two requests collide
    $idStr = implode(',', $ids);
    for ($try = 0; $try < 5; $try++) {
        $code = make_invoice_code();
        $ins = $conn->prepare(
            "INSERT IGNORE INTO invoice_codes (reservation_id, reservation_ids, invoice_no, created_at) VALUES (?, ?, ?, NOW())"
        );
        $ins->bind_param("iss", $first, $idStr, $code);
        $ins->execute();
        if ($ins->affected_rows === 1) return $code;

        // another request may have just created it for this booking
        $find->execute();
        $row = $find->get_result()->fetch_assoc();
        if ($row) return $row['invoice_no'];
    }
    return '';
}

// Turns what the guest typed (any case, with or without dashes/spaces) into BV-XXXX-XXXX-XXXX, or '' if it cannot be one
// Cleans up typed invoice numbers into the standard format
function normalize_invoice_code(string $raw): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
    if (strpos($s, 'BV') === 0) $s = substr($s, 2);
    if (strlen($s) !== 12) return '';
    return 'BV-' . substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8, 4);
}

// The visitor's IP address
function track_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

// Too many wrong lookups from this visitor recently? (stops people from guessing invoice numbers)
// Blocks a visitor with too many wrong lookups
function track_is_blocked(mysqli $conn): bool
{
    ensure_invoice_code_table($conn);
    $ip  = track_client_ip();
    $min = TRACK_WINDOW_MINUTES;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM track_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL $min MINUTE)");
    $stmt->bind_param("s", $ip);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_row()[0] >= TRACK_MAX_FAILS;
}

// Records one failed lookup (and removes old records)
function track_record_failure(mysqli $conn): void
{
    ensure_invoice_code_table($conn);
    $ip = track_client_ip();
    $stmt = $conn->prepare("INSERT INTO track_attempts (ip, attempted_at) VALUES (?, NOW())");
    $stmt->bind_param("s", $ip);
    $stmt->execute();
    $conn->query("DELETE FROM track_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");   // keep the table small
}

// Finds a booking from invoice number + the email used for the booking.
// Returns ['invoice_no' => ..., 'ids' => [reservation ids]] or null when they do not match.
// Looks up a booking by invoice number and email
function find_tracked_booking(mysqli $conn, string $code, string $email): ?array
{
    ensure_invoice_code_table($conn);

    $stmt = $conn->prepare("SELECT reservation_ids FROM invoice_codes WHERE invoice_no = ?");
    $stmt->bind_param("s", $code);
    $stmt->execute();
    $rec = $stmt->get_result()->fetch_assoc();
    if (!$rec) return null;

    // Get the reservations linked to that invoice
    $ids = array_values(array_filter(array_map('intval', explode(',', $rec['reservation_ids']))));
    if (!$ids) return null;

    $in  = implode(',', $ids);
    // The email must match one of those reservations
    $res = $conn->query("SELECT email FROM reservations WHERE reservation_id IN ($in)");
    $email = strtolower(trim($email));
    while ($res && ($r = $res->fetch_assoc())) {
        if (hash_equals(strtolower(trim($r['email'])), $email)) {
            return ['invoice_no' => $code, 'ids' => $ids];
        }
    }
    return null;
}
