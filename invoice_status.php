<?php
// Returns the live status of the booking in the current session (used by invoice.php)
// Resume the session to read the current booking
session_start();
// Reply as JSON and tell the browser never to cache the answer (always fresh)
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Load the database connection and booking helper functions
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking_lib.php';

// The booking the customer is currently working on (saved in the session)
$booking = $_SESSION['booking'] ?? null;

// No active booking: report a null status and stop
if (!$booking) {
    echo json_encode(['status' => null]);
    exit;
}

// Look up the latest status of the booking's reservation(s) and return it as JSON
echo json_encode(['status' => booking_status($conn, $booking['reservation_ids'] ?? [$booking['reservation_id']])]);
