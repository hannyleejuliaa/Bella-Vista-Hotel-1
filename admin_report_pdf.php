<?php
/* =========================================================
   Downloads the reservations of ONE month as a PDF.
   admin_report_pdf.php?month=2026-12&status=Completed   (status is optional)
   The month is matched on the check-in date. Only logged-in admins can use it.
   ========================================================= */
// Start buffering so nothing is printed before the PDF is created
ob_start();                                     // nothing may be printed before the PDF
// Load admin layout (login check + database), booking helpers and the PDF builder
require_once __DIR__ . '/admin_layout.php';     // admin login check + database
require_once __DIR__ . '/booking_lib.php';
require_once __DIR__ . '/report_pdf_lib.php';
// Make sure the deposit columns exist in the database
ensure_deposit_columns($conn);

// Optional exact date (YYYY-MM-DD); ignored if it is not a real date
$date = (string) ($_GET['date'] ?? '');
if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm) || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
    $date = '';
}

// Month to report on: from the exact date, or from the "month" in the URL
$month = $date !== '' ? substr($date, 0, 7) : (string) ($_GET['month'] ?? '');
// Invalid month: stop with an error message
if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
    ob_end_clean();
    http_response_code(400);
    exit('Please choose a valid month.');
}

// Only allow known statuses as filter
$allowedStatus = ['Pending', 'Confirmed', 'Completed', 'Cancelled'];
$status = in_array($_GET['status'] ?? '', $allowedStatus, true) ? $_GET['status'] : '';

// Optional search text
$q = trim((string) ($_GET['q'] ?? ''));

// First and last day to include (one day, or the whole month)
// An exact date gives that one day; otherwise the whole month
$first = $date !== '' ? $date : $month . '-01';
$last  = $date !== '' ? $date : date('Y-m-t', strtotime($month . '-01'));

// Build the query for reservations in that period, adding the status and search filters when used
$sql = "SELECT r.*, COALESCE(r.status, 'Pending') AS status, rm.room_name
        FROM reservations r
        JOIN rooms rm ON rm.room_id = r.room_id
        WHERE r.check_in >= ? AND r.check_in <= ?"
     . ($status !== '' ? " AND COALESCE(r.status, 'Pending') = ?" : "")
     . ($q !== '' ? " AND (r.fullname LIKE ? OR r.email LIKE ? OR r.contact LIKE ? OR rm.room_name LIKE ? OR r.reservation_id = ?)" : "")
     . " ORDER BY r.check_in ASC, r.reservation_id ASC";

// Prepare the query and attach the values (prevents SQL injection)
$stmt = $conn->prepare($sql);
$types = 'ss';
$params = [$first, $last];
if ($status !== '') { $types .= 's'; $params[] = $status; }
if ($q !== '') {
    $like = '%' . $q . '%';
    $types .= 'ssssi';
    array_push($params, $like, $like, $like, $like, (int) $q);
}
$stmt->bind_param($types, ...$params);
$stmt->execute();
// Get all matching reservations
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Labels printed on the report heading
$monthLabel  = $date !== '' ? date('F j, Y', strtotime($date)) : date('F Y', strtotime($first));
$statusLabel = ($status !== '' ? $status . ' only' : 'All statuses') . ($q !== '' ? ' - search: ' . $q : '');
$by          = (string) ($_SESSION['admin_name'] ?? 'admin');

// Create the PDF
$pdf = build_reservation_report($rows, $monthLabel, $statusLabel, $by);

// Record the download in the activity log
admin_log($conn, (int) $_SESSION['admin_id'], $by, 'Report', "Downloaded the reservations report for $monthLabel ($statusLabel, " . count($rows) . " reservations)");

// Name the file, discard buffered output and send the PDF as a download
$file = 'Bella-Vista-Reservations-' . ($date !== '' ? $date : $month) . ($status !== '' ? '-' . $status : '') . '.pdf';
ob_end_clean();
$pdf->Output('D', $file);
exit;