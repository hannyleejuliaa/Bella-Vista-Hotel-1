<?php
/* =========================================================
   mailer.php
   Sends the guest's invoice by email, automatically:
     1) when the guest sends the proof of payment  -> "Pending confirmation" invoice
     2) when the hotel accepts the reservation      -> "Confirmed" invoice
   No extra library needed: a small SMTP client is included below.
   Settings (SMTP account) are in booking_config.php.
   ========================================================= */

// Load the email settings and booking helpers
require_once __DIR__ . '/booking_config.php';
require_once __DIR__ . '/booking_lib.php';

/* ---------------------------------------------------------
   Table that remembers each booking (so the "Confirmed" email can be
   built later, when the admin accepts and there is no guest session)
   --------------------------------------------------------- */
// Creates the invoice_emails table (remembers each booking's email status) once per request
function ensure_email_table(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS invoice_emails (
            email_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reservation_id INT(11) NOT NULL,
            reservation_ids VARCHAR(255) NOT NULL,
            to_email VARCHAR(255) NOT NULL,
            booking_json MEDIUMTEXT NOT NULL,
            received_sent_at DATETIME NULL,
            confirmed_sent_at DATETIME NULL,
            last_error VARCHAR(255) NULL,
            UNIQUE KEY uq_res (reservation_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

/* ---------------------------------------------------------
   Minimal SMTP client (AUTH LOGIN over SSL or STARTTLS).
   Returns [true, ''] on success or [false, 'reason'] on failure.
   --------------------------------------------------------- */
// Sends one email through the hotel's SMTP account. Returns [true, ''] on success or [false, 'reason'] on failure.
function smtp_send(string $toEmail, string $toName, string $subject, string $html, string $text): array
{
    // Stop early if email is turned off or no password is set
    if (!MAIL_ENABLED)  return [false, 'Email is turned off (MAIL_ENABLED).'];
    // Google shows the app password in 4 groups with spaces; the spaces are not part of it
    $smtpPass = str_replace(' ', '', trim(SMTP_PASS));
    if ($smtpPass === '') return [false, 'Email is not set up yet: SMTP_PASS is empty in booking_config.php (paste the Gmail app password there).'];

    // Connect to the mail server (SSL or TLS)
    $fp = null;
    try {
        $remote = (SMTP_SECURE === 'ssl' ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15);
        if (!$fp) throw new Exception("Cannot connect to the mail server $remote ($errstr). Check that extension=openssl is enabled in php.ini, that the internet works, and that port " . SMTP_PORT . " is not blocked.");
        stream_set_timeout($fp, 15);

        // Helper: read one answer from the mail server
        // read one (possibly multi-line) SMTP answer
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') break;
            }
            return $data;
        };
        // Helper: send a command and check the server's answer code
        // send a command and check that the answer starts with the expected code
        $cmd = function (?string $c, string $expect) use ($fp, $read): string {
            if ($c !== null) fwrite($fp, $c . "\r\n");
            $r = $read();
            if (strpos($r, $expect) !== 0) throw new Exception(trim($r) ?: 'No answer from the mail server.');
            return $r;
        };

        // Talk to the server: greet, (optional TLS), log in, say who sends and who receives
        $cmd(null, '220');
        $cmd('EHLO bellavista.local', '250');
        if (SMTP_SECURE === 'tls') {
            $cmd('STARTTLS', '220');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception('Could not start a secure (TLS) connection.');
            }
            $cmd('EHLO bellavista.local', '250');
        }
        $cmd('AUTH LOGIN', '334');
        $cmd(base64_encode(SMTP_USER), '334');
        $cmd(base64_encode($smtpPass), '235');
        $cmd('MAIL FROM:<' . SMTP_USER . '>', '250');
        $cmd('RCPT TO:<' . $toEmail . '>', '25');      // 250 or 251
        $cmd('DATA', '354');

        // Build the message: headers + plain text and HTML versions
        // ----- the message: plain text + HTML versions -----
        $enc  = function (string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
        $bnd  = 'bv_' . bin2hex(random_bytes(8));
        $head = "From: " . $enc(MAIL_FROM_NAME) . " <" . SMTP_USER . ">\r\n"
              . "To: " . ($toName !== '' ? $enc($toName) . " " : '') . "<" . $toEmail . ">\r\n"
              . "Subject: " . $enc($subject) . "\r\n"
              . "Date: " . date('r') . "\r\n"
              . "MIME-Version: 1.0\r\n"
              . "Content-Type: multipart/alternative; boundary=\"$bnd\"\r\n";
        $body = "--$bnd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($text))
              . "--$bnd\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($html))
              . "--$bnd--\r\n";
        // Send the message and close the connection
        fwrite($fp, $head . "\r\n" . $body . "\r\n.\r\n");
        $cmd(null, '250');
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, ''];
    // Any problem: close the connection and return the error text
    } catch (Throwable $e) {
        if (is_resource($fp)) @fclose($fp);
        return [false, $e->getMessage()];
    }
}

/* ---------------------------------------------------------
   The invoice as an email (same figures as invoice.php).
   $status = Pending | Confirmed
   --------------------------------------------------------- */
// Builds the invoice email (subject, HTML and plain text) for a booking. $status is Pending or Confirmed.
function invoice_email_parts(array $booking, string $status): array
{
    // Small helpers: safe HTML text, peso amounts, formatted dates
    $e    = function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
    $peso = function ($n): string { return '&#8369;' . number_format((float) $n, 2); };
    $fd   = function ($d): string { $t = strtotime((string) $d); return $t ? date('F j, Y', $t) : (string) $d; };

    $nights = max(1, (int) ($booking['nights'] ?? 1));
    $lines  = $booking['lines'] ?? [];

    // Split the room subtotal into accommodation, meals and extra-person fees
    // Split the room subtotal into accommodation, meals and extra-person fees
    $accommodation = 0; $meals = 0; $extraFees = 0; $extraGuests = 0;
    $roomRows = '';
    foreach ($lines as $line) {
        $qty       = (int) $line['qty'];
        $mealUnit  = meal_per_guest($line['rate'] ?? '') * (int) $line['guests'] * $nights;
        $extraUnit = (float) ($line['extra_unit'] ?? 0);
        $meals         += $mealUnit * $qty;
        $extraFees     += $extraUnit * $qty;
        $accommodation += $line['line_subtotal'] - $mealUnit * $qty - $extraUnit * $qty;
        $extraGuests   += (int) ($line['extra_persons'] ?? 0) * $qty;
        $roomRows .= $e($line['room_name']) . ($qty > 1 ? ' &times; ' . $qty : '') . ' (' . $e($line['rate_name']) . ')<br>';
    }
    if ($roomRows === '') $roomRows = $e($booking['room_name'] ?? '');

    $invoiceNo = ($booking['invoice_no'] ?? '');
    $resNos    = implode(', ', array_map('intval', $booking['reservation_ids'] ?? [$booking['reservation_id']]));
    $totalNow  = $booking['total_now'] ?? ($booking['downpayment'] + $booking['taxes']);

    // Message about the reservation status (shown in the email)
    $statusText = $status === 'Confirmed' ? 'Confirmed' : 'Pending confirmation';
    $statusNote = $status === 'Confirmed'
        ? 'Your reservation has been accepted by the hotel. We look forward to welcoming you!'
        : 'We received your proof of payment. Your reservation stays Pending until the hotel checks your payment and accepts it. You will get another email once it is confirmed.';

    // Helpers that build table rows for the email
    $row = function (string $label, string $value): string {
        return '<tr><td style="padding:5px 10px;color:#555;width:42%">' . $label . '</td><td style="padding:5px 10px">' . $value . '</td></tr>';
    };
    $th  = function (string $t): string {
        return '<tr><td colspan="2" style="background:#395442;color:#fff;padding:7px 10px;font-weight:bold">' . $t . '</td></tr>';
    };
    $tbl = 'width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d8d2bd;border-collapse:collapse;margin:0 0 14px"';

    // The HTML version of the email (tables: invoice, guest, stay, charges, payment, terms)
    $html = '<div style="background:#f2ebd8;padding:20px 10px;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222">'
      . '<div style="max-width:640px;margin:0 auto;background:#fff;padding:24px;border-radius:10px">'
      . '<h2 style="margin:0 0 4px;color:#395442">Hotel Invoice</h2>'
      . '<p style="margin:0 0 16px;color:#555">Hi ' . $e($booking['fullname']) . ', here is your invoice from Bella Vista Hotel.</p>'

      . '<table ' . $tbl . '>' . $th('Invoice')
      . $row('Invoice Number', '<strong>' . $e($invoiceNo) . '</strong>')
      . $row('Reservation No', $e($resNos))
      . $row('Date', date('F j, Y'))
      . $row('Status', '<strong>' . $e($statusText) . '</strong>')
      . '</table>'

      . '<table ' . $tbl . '>' . $th('Guest Details')
      . $row('Name', $e($booking['fullname']))
      . $row('Email', $e($booking['email']))
      . $row('Contact', $e($booking['contact'] ?? ''))
      . '</table>'

      . '<table ' . $tbl . '>' . $th('Stay Details')
      . $row('Check-in', $e($fd($booking['check_in'])) . ' (from 2:00 PM)')
      . $row('Check-out', $e($fd($booking['check_out'])) . ' (until 12:00 NN)')
      . $row('Room Type', $roomRows)
      . $row('Number of Nights', (string) $nights)
      . $row('Number of Guests', (string) (int) $booking['guests'])
      . '</table>'

      . '<table ' . $tbl . '>' . $th('Summary of Charges')
      . $row('Accommodation (Room Charges)', $peso($accommodation))
      . $row('Meals (Food Buffet)', $peso($meals))
      . ($extraFees > 0 ? $row('Extra Person Fee (' . (int) $extraGuests . ' extra guest' . ($extraGuests > 1 ? 's' : '') . ')', $peso($extraFees)) : '')
      . $row('Subtotal', '<strong>' . $peso($booking['subtotal']) . '</strong>')
      . $row('Taxes and fees', $peso($booking['taxes']))
      . $row('<strong>Total Amount Due</strong>', '<strong>' . $peso($booking['total_amount']) . '</strong>')
      . '</table>'

      . '<table ' . $tbl . '>' . $th('Payment')
      . $row('Downpayment (' . (int) round(DOWNPAYMENT_RATE * 100) . '% of room charges)', $peso($booking['downpayment']))
      . $row('Taxes and fees', $peso($booking['taxes']))
      . $row('Security deposit (refundable)', $peso($booking['security_deposit'] ?? 0))
      . $row('<strong>Total paid now by QR</strong>', '<strong>' . $peso($totalNow) . '</strong>')
      . $row('Balance upon check-in', $peso($booking['balance']))
      . '</table>'

      . '<p style="background:#e5e9cf;padding:10px 12px;border-radius:8px">' . $e($statusNote) . '</p>'
      . '<p style="background:#fbf7e6;border:1px solid #e3dcb5;padding:10px 12px;border-radius:8px"><strong>Track your reservation or cancel it anytime:</strong> open our website, choose <strong>Track Invoice</strong>, then enter your invoice number <strong>' . $e($invoiceNo) . '</strong> and this email address. Keep this number private.</p>'

      . '<p style="margin:16px 0 4px"><strong>Terms &amp; Conditions</strong></p>'
      . '<ol style="margin:0;padding-left:20px;color:#444;font-size:13px;line-height:1.5">'
      . '<li>All amounts shown include taxes and fees.</li>'
      . '<li>Check-in time: 2:00 PM, Check-out time: 12:00 NN.</li>'
      . '<li>The balance is paid upon check-in.</li>'
      . '<li>The security deposit is refundable within ' . REFUND_TEXT . ' after check-out when there is no damage or loss to hotel property.</li>'
      . '<li>Cancellations made at least ' . CANCEL_MIN_DAYS . ' days before check-in are refunded within ' . REFUND_TEXT . '. Cancellations made less than ' . CANCEL_MIN_DAYS . ' days before check-in are strictly non-refundable.</li>'
      . '<li>Guests are liable for any damage or loss to hotel property. Smoking inside guest rooms is prohibited (&#8369;2,000 fine).</li>'
      . '</ol>'

      . '<p style="margin:16px 0 0;color:#555;font-size:13px">Bella Vista Hotel &middot; 3QJC+86V, Unnamed Road, Nasugbu, Batangas<br>'
      . '+63 980 714 4321 / bellavistahotel@gmail.com</p>'
      . '<p style="margin:8px 0 0;color:#555;font-size:13px">Thank you for choosing Bella Vista Hotel. We hope you have a pleasant stay!</p>'
      . '</div></div>';

    // Plain-text version (for mail apps that do not show HTML)
    // Plain-text version (for mail apps that do not show HTML)
    $text = "Hotel Invoice - Bella Vista Hotel\n"
          . "Invoice Number: $invoiceNo\nReservation No: $resNos\nStatus: $statusText\n\n"
          . "Guest: {$booking['fullname']}\n"
          . "Check-in: " . $fd($booking['check_in']) . "\nCheck-out: " . $fd($booking['check_out']) . "\n"
          . "Nights: $nights   Guests: " . (int) $booking['guests'] . "\n\n"
          . "Total Amount Due: PHP " . number_format((float) $booking['total_amount'], 2) . "\n"
          . "Total paid now by QR: PHP " . number_format((float) $totalNow, 2) . "\n"
          . "Balance upon check-in: PHP " . number_format((float) $booking['balance'], 2) . "\n\n"
          . $statusNote . "\n\n"
          . "Track your reservation or cancel it anytime: open our website, choose Track Invoice, then enter your invoice number $invoiceNo and this email address. Keep this number private.\n";

    // Email subject line
    $subject = 'Your Bella Vista Hotel invoice ' . $invoiceNo . ' (' . $statusText . ')';
    return [$subject, $html, $text];
}

/* ---------------------------------------------------------
   1) The guest sent the proof of payment -> email the invoice (Pending).
      Also remembers the booking so the "Confirmed" email can be sent later.
      $force  = true -> send again even if it was already sent (the "Send my invoice again" button)
      $status = which version of the invoice to send: 'Pending' or 'Confirmed'
      Returns [bool sent, string error].
   --------------------------------------------------------- */
// Sends the Pending invoice when the guest submits the proof of payment (also remembers the booking so the Confirmed email can be sent later)
function send_invoice_email(mysqli $conn, array $booking, bool $force = false, string $status = 'Pending'): array
{
    ensure_email_table($conn);

    $rid  = (int) $booking['reservation_id'];
    $ids  = implode(',', array_map('intval', $booking['reservation_ids'] ?? [$rid]));
    $mail = (string) $booking['email'];
    $booking['invoice_no'] = invoice_number($conn, $booking['reservation_ids'] ?? [$rid]);
    $json = json_encode($booking);

    // Remember the booking (first time only)
    // remember the booking (first time only)
    $stmt = $conn->prepare(
        "INSERT IGNORE INTO invoice_emails (reservation_id, reservation_ids, to_email, booking_json) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param("isss", $rid, $ids, $mail, $json);
    $stmt->execute();

    // Do not send the same "received" email twice
    // do not send the same "received" email twice
    $stmt = $conn->prepare("SELECT received_sent_at FROM invoice_emails WHERE reservation_id = ?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$force && $row && $row['received_sent_at']) return [true, ''];

    // Build and send the email
    [$subject, $html, $text] = invoice_email_parts($booking, $status);
    [$ok, $err] = smtp_send($mail, (string) $booking['fullname'], $subject, $html, $text);

    // Remember which version was sent, or save the error
    if ($ok) {
        // remember which version was sent
        $col  = $status === 'Confirmed' ? 'confirmed_sent_at' : 'received_sent_at';
        $stmt = $conn->prepare("UPDATE invoice_emails SET $col = NOW(), last_error = NULL WHERE reservation_id = ?");
        $stmt->bind_param("i", $rid);
    } else {
        $err = substr($err, 0, 250);
        $stmt = $conn->prepare("UPDATE invoice_emails SET last_error = ? WHERE reservation_id = ?");
        $stmt->bind_param("si", $err, $rid);
    }
    $stmt->execute();
    return [$ok, $err];
}

/* ---------------------------------------------------------
   2) The admin accepted a reservation -> email the Confirmed invoice.
      Sent only when every reservation of that booking is Confirmed,
      and only once. Returns [bool sent, string message]; message is '' when nothing had to be sent.
   --------------------------------------------------------- */
// Sends the Confirmed invoice when the admin accepts a reservation (only once, and only when every room of the booking is confirmed)
function send_confirmation_email(mysqli $conn, int $acceptedId): array
{
    ensure_email_table($conn);

    // Find the saved booking that includes this reservation
    $stmt = $conn->prepare("SELECT * FROM invoice_emails WHERE FIND_IN_SET(?, reservation_ids) LIMIT 1");
    $idStr = (string) $acceptedId;
    $stmt->bind_param("s", $idStr);
    $stmt->execute();
    $rec = $stmt->get_result()->fetch_assoc();
    if (!$rec)                       return [false, ''];   // guest never sent a proof -> no email on file
    if ($rec['confirmed_sent_at'])   return [true, ''];    // already sent

    $ids = array_map('intval', explode(',', $rec['reservation_ids']));
    if (booking_status($conn, $ids) !== 'Confirmed') return [false, ''];   // wait until all rooms are accepted

    // Rebuild the booking and send the Confirmed email
    $booking = json_decode($rec['booking_json'], true);
    if (!is_array($booking)) return [false, 'Saved booking data could not be read.'];
    $booking['invoice_no'] = invoice_number($conn, $ids);

    [$subject, $html, $text] = invoice_email_parts($booking, 'Confirmed');
    [$ok, $err] = smtp_send((string) $rec['to_email'], (string) $booking['fullname'], $subject, $html, $text);

    $rid = (int) $rec['reservation_id'];
    if ($ok) {
        $stmt = $conn->prepare("UPDATE invoice_emails SET confirmed_sent_at = NOW(), last_error = NULL WHERE reservation_id = ?");
        $stmt->bind_param("i", $rid);
    } else {
        $err = substr($err, 0, 250);
        $stmt = $conn->prepare("UPDATE invoice_emails SET last_error = ? WHERE reservation_id = ?");
        $stmt->bind_param("si", $err, $rid);
    }
    $stmt->execute();
    return [$ok, $err];
}