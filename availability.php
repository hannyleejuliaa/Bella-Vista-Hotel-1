<?php
/* =========================================================
   Returns how many units of each room are still free for
   the chosen dates:  availability.php?check_in=...&check_out=...
   Response: { "ok": true, "left": { "1": 5, "2": 3, ... } }
   ========================================================= */
// Load the database and booking helper functions
require __DIR__ . '/database.php';
require __DIR__ . '/booking_lib.php';

// Reply as JSON; never cache so the numbers are always current
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Read the check-in and check-out dates from the URL
$checkIn  = (string) ($_GET['check_in'] ?? '');
$checkOut = (string) ($_GET['check_out'] ?? '');

// Convert the text into real dates (Y-m-d format)
$in  = DateTime::createFromFormat('!Y-m-d', $checkIn);
$out = DateTime::createFromFormat('!Y-m-d', $checkOut);

// If either date is invalid or check-out is not after check-in, report failure
if (!$in || !$out || $in->format('Y-m-d') !== $checkIn || $out->format('Y-m-d') !== $checkOut || $out <= $in) {
    echo json_encode(['ok' => false]);
    exit;
}

// Return how many units of each room type are still free for these dates
echo json_encode(['ok' => true, 'left' => rooms_left($conn, $checkIn, $checkOut)]);