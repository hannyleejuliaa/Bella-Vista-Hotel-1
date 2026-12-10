<?php
/* =========================================================
   payment_proof.php
   Receives the guest's proof of payment from payment.php (sent with fetch)
   and saves it: e-bank used, transaction ID and the screenshot.
   It always answers in JSON: {"ok":true,...} or {"ok":false,"error":"..."}.
   ========================================================= */
// Start the session and answer in JSON (never cached)
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Load settings, database, booking helpers and the email sender
require_once __DIR__ . '/booking_config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking_lib.php';
require_once __DIR__ . '/mailer.php';          // sends the invoice email

// Helper: send an error message to the page and stop
// Small helper: send an error message to the page and stop
function fail(string $msg, int $code = 422): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

// Only a form POST is accepted
// Only a form POST is accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Invalid request.', 405);

// The guest must have a booking in progress
// The guest must have a booking in progress (created in the earlier booking steps)
$booking = $_SESSION['booking'] ?? null;
if (!$booking) fail('Your booking session has expired. Please start again.', 401);

// Security check (CSRF token)
// CSRF check: the token was created in payment.php and sent back inside the form
if (!hash_equals($_SESSION['proof_csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
    fail('Session check failed. Please refresh the page and try again.', 403);
}

// Once the hotel accepted or cancelled the reservation, no more proofs are taken
// Once the hotel accepted or cancelled the reservation, no more proofs are taken
$ids = array_map('intval', $booking['reservation_ids'] ?? [$booking['reservation_id']]);
if (booking_status($conn, $ids) !== 'Pending') fail('This reservation can no longer accept a payment proof.');

/* ---------- 1. The e-bank (must be one of GCash / Maya / MariBank in booking_config.php) ---------- */
$method = (string) ($_POST['method'] ?? '');
if (!isset(PAYMENT_METHODS[$method])) fail('Please choose GCash, Maya or MariBank.');

/* ---------- 2. Transaction ID (UTR / Reference No.): digits only, exactly 6 or 13 ---------- */
$txn = trim((string) ($_POST['transaction_id'] ?? ''));
$txn = preg_replace('/[\s-]+/', '', $txn);          // ignore spaces and dashes the guest may type
if (!valid_transaction_id($txn)) {                  // helper in booking_lib.php
    fail('The transaction ID (UTR / Reference No.) must be exactly 6 or 13 digits.');
}

/* ---------- 3. Screenshot ---------- */
$f = $_FILES['screenshot'] ?? null;
if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) fail('Please upload your payment screenshot.');
if ($f['error'] !== UPLOAD_ERR_OK) fail('The screenshot could not be uploaded. Please try again.');
if ($f['size'] > PROOF_MAX_BYTES) fail('The screenshot is too large (maximum 5 MB).');

// Check the real file content (not just the name): it must really be a JPG, PNG or WEBP picture
$info  = @getimagesize($f['tmp_name']);
$types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
if (!$info || !isset($types[$info[2]])) fail('The screenshot must be a JPG, PNG or WEBP image.');
$ext = $types[$info[2]];                            // the extension comes from the content, not from the guest

ensure_proof_table($conn);                          // creates the payment_proofs table if it does not exist yet

// The same transaction ID cannot be used twice on the same e-bank (stops reused receipts)
$stmt = $conn->prepare("SELECT reservation_id FROM payment_proofs WHERE method = ? AND transaction_id = ?");
$stmt->bind_param("ss", $method, $txn);
$stmt->execute();
if ($stmt->get_result()->fetch_assoc()) fail('This transaction ID was already submitted. Please check the number on your receipt.');

/* ---------- 4. Save the picture in uploads/proofs ---------- */
$dir = __DIR__ . '/uploads/proofs';
if (!is_dir($dir) && !mkdir($dir, 0755, true)) fail('The screenshot could not be saved.', 500);

// Safety: do not let PHP run inside the upload folder (Apache). Created once.
if (!is_file($dir . '/.htaccess')) {
    @file_put_contents($dir . '/.htaccess', "php_flag engine off\nRemoveHandler .php .phtml\nOptions -Indexes\n");
}

// Random file name, so nobody can guess another guest's screenshot link
$file = 'proof_' . (int) $booking['reservation_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $file)) fail('The screenshot could not be saved.', 500);

/* ---------- 5. Save the record in the database ---------- */
$invoiceNo = invoice_number($conn, $booking['reservation_ids'] ?? [$booking['reservation_id']]);
// Amount the guest had to send now: downpayment + taxes + security deposit
$amount    = (float) $booking['downpayment'] + (float) $booking['taxes'] + (float) ($booking['security_deposit'] ?? 0);
$path      = 'uploads/proofs/' . $file;             // path saved in the DB (used by the admin "View screenshot" link)
$rid       = (int) $booking['reservation_id'];

$stmt = $conn->prepare(
    "INSERT INTO payment_proofs (reservation_id, invoice_no, method, transaction_id, screenshot, amount, submitted_at)
     VALUES (?, ?, ?, ?, ?, ?, NOW())"
);
$stmt->bind_param("issssd", $rid, $invoiceNo, $method, $txn, $path, $amount);
if (!$stmt->execute()) {
    @unlink($dir . '/' . $file);                    // do not keep the picture when the DB save failed
    fail('Your proof could not be saved. Please try again.', 500);
}

/* ---------- 6. Email the invoice to the guest automatically ---------- */
// A failed email never cancels the proof: the proof is already saved, the page just tells the guest.
[$emailed, $emailError] = send_invoice_email($conn, $booking);

// Tell payment.php it worked
echo json_encode([
    'ok'      => true,
    'method'  => PAYMENT_METHODS[$method]['name'],
    'txn'     => $txn,
    'emailed' => $emailed,
    'email'   => (string) $booking['email'],
]);