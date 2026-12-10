<?php
/* Live data for the Activity Logs page (returns JSON, not a web page) */
// Load admin layout (also verifies the admin is logged in and updates their "online" status)
require_once __DIR__ . "/admin_layout.php";   // checks login and refreshes "online"

// This page outputs JSON data only (used by Activity Logs page for live updates)
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// "Ping" request: just a heartbeat to show the admin is still online
// Heartbeat sent by every admin page
if (isset($_GET['ping'])) {
    echo json_encode(['ok' => true]);
    exit;
}

// Only the super admin may view activity data; others get a 403 (forbidden) error
if (!is_super_admin()) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}

// Optional filters from the URL: event type and which admin (validated for safety)
$fEvent = in_array($_GET['event'] ?? '', ADMIN_LOG_EVENTS, true) ? $_GET['event'] : '';
$fAdmin = (int) ($_GET['admin'] ?? 0);

// Send the activity data as JSON
echo json_encode(['ok' => true] + admin_activity_data($conn, $fEvent, $fAdmin));