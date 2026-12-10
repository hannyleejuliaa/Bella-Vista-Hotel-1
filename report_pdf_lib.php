<?php
/* =========================================================
   Builds the monthly reservations report as a PDF (A4 landscape).
   Pure layout code: no database and no session in here.
   Uses the FPDF library in the fpdf/ folder.
   ========================================================= */

// Load the FPDF library
require_once __DIR__ . '/fpdf/fpdf.php';

// Converts UTF-8 text into Latin-1, which the built-in PDF fonts understand
// The built-in PDF fonts understand Latin-1 only, so convert the UTF-8 text first (the peso sign is written as "PHP")
function pdf_txt($s): string
{
    return mb_convert_encoding((string) $s, 'ISO-8859-1', 'UTF-8');
}

// Formats an amount with 2 decimals
function pdf_money($n): string
{
    return number_format((float) $n, 2);
}

// The report PDF: extends FPDF with a custom header and footer
class ReservationReportPDF extends FPDF
{
    public string $title1 = '';
    public string $title2 = '';

    // Header drawn at the top of every page: green bar, report title, subtitle, "Confidential" text
    function Header()
    {
        $this->SetFillColor(57, 84, 66);
        $this->Rect(0, 0, $this->GetPageWidth(), 22, 'F');

        $this->SetTextColor(242, 235, 216);
        $this->SetFont('Helvetica', 'B', 16);
        $this->SetXY(10, 5);
        $this->Cell(180, 8, pdf_txt($this->title1), 0, 0, 'L');

        $this->SetFont('Helvetica', '', 10);
        $this->SetXY(10, 13);
        $this->Cell(180, 5, pdf_txt($this->title2), 0, 0, 'L');

        $this->SetFont('Helvetica', '', 8);
        $this->SetXY($this->GetPageWidth() - 100, 9);
        $this->Cell(90, 5, pdf_txt('Confidential - for hotel staff only'), 0, 0, 'R');

        $this->SetY(27);
        $this->SetTextColor(57, 84, 66);
    }

    // Footer drawn at the bottom of every page: page number
    function Footer()
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(110, 120, 112);
        $this->Cell(0, 5, pdf_txt('Bella Vista Hotel  |  Page ' . $this->PageNo() . ' of {nb}'), 0, 0, 'C');
    }

    // Cuts text so it fits in $w mm (adds "..." when something was cut)
    // Cuts text so it fits in $w mm (adds "..." when something was cut)
    function fit(string $text, float $w): string
    {
        $text = pdf_txt($text);
        if ($this->GetStringWidth($text) <= $w) return $text;
        while ($text !== '' && $this->GetStringWidth($text . '...') > $w) {
            $text = substr($text, 0, -1);
        }
        return rtrim($text) . '...';
    }
}

// Builds the whole report PDF from the reservation rows and returns it
/**
 * $rows    = reservations (reservation_id, fullname, email, contact, room_name, check_in, check_out, guests,
 *            total_amount, downpayment, balance, security_deposit, deposit_status, status)
 * $monthLabel e.g. "December 2026", $statusLabel e.g. "All statuses", $by = admin who downloads it
 */
function build_reservation_report(array $rows, string $monthLabel, string $statusLabel, string $by): ReservationReportPDF
{
    // Create an A4 landscape page with the titles
    $pdf = new ReservationReportPDF('L', 'mm', 'A4');
    $pdf->title1 = 'Bella Vista Hotel - Reservations Report';
    $pdf->title2 = $monthLabel . '  (check-in dates in this month)  |  ' . $statusLabel;
    $pdf->AliasNbPages('{nb}');
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();

    $pageW  = $pdf->GetPageWidth();
    $bottom = $pdf->GetPageHeight() - 14;

    // SUMMARY: count reservations per status and add up the money (cancelled ones are not counted)
    /* ---------- Summary ---------- */
    $count = ['Pending' => 0, 'Confirmed' => 0, 'Completed' => 0, 'Cancelled' => 0];
    $sumTotal = $sumDown = $sumBal = $sumDep = 0.0;       // everything except cancelled
    $completedTotal = 0.0;
    foreach ($rows as $r) {
        $st = $r['status'] ?: 'Pending';
        if (isset($count[$st])) $count[$st]++;
        if ($st !== 'Cancelled') {
            $sumTotal += (float) $r['total_amount'];
            $sumDown  += (float) $r['downpayment'];
            $sumBal   += (float) $r['balance'];
            $sumDep   += (float) $r['security_deposit'];
        }
        if ($st === 'Completed') $completedTotal += (float) $r['total_amount'];
    }

    // The summary boxes shown at the top of the report
    $boxes = [
        ['Reservations', (string) count($rows)],
        ['Pending', (string) $count['Pending']],
        ['Confirmed', (string) $count['Confirmed']],
        ['Completed', (string) $count['Completed']],
        ['Cancelled', (string) $count['Cancelled']],
        ['Total booked (no cancelled)', 'PHP ' . pdf_money($sumTotal)],
        ['Completed stays total', 'PHP ' . pdf_money($completedTotal)],
    ];
    // Draw each summary box (label and value)
    $gap = 3;
    $widths = [30, 24, 24, 24, 24, 70, 63];                // with the 3 mm gaps this adds up to the usable width (277 mm)
    $x = 10; $y = $pdf->GetY();
    foreach ($boxes as $i => [$label, $value]) {
        $w = $widths[$i];
        $pdf->SetFillColor(228, 234, 203);
        $pdf->SetDrawColor(221, 214, 191);
        $pdf->Rect($x, $y, $w, 15, 'DF');
        $pdf->SetXY($x, $y + 1.5);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(82, 103, 90);
        $pdf->Cell($w, 4, pdf_txt($label), 0, 0, 'C');
        $pdf->SetXY($x, $y + 6.5);
        $pdf->SetFont('Helvetica', 'B', $i >= 5 ? 11 : 13);
        $pdf->SetTextColor(57, 84, 66);
        $pdf->Cell($w, 6, pdf_txt($value), 0, 0, 'C');
        $x += $w + $gap;
    }
    $pdf->SetY($y + 15 + 5);

    // TABLE: column names, widths (adding up to 277 mm) and alignment
    /* ---------- Table ---------- */
    // widths add up to 277 mm
    $cols = [
        ['No.',               10, 'C'],
        ['Guest',             60, 'L'],
        ['Room',              34, 'L'],
        ['Check-in',          22, 'C'],
        ['Check-out',         22, 'C'],
        ['Guests',            13, 'C'],
        ['Total (PHP)',       24, 'R'],
        ['Downpayment',       24, 'R'],
        ['Balance',           24, 'R'],
        ['Deposit',           22, 'R'],
        ['Status',            22, 'C'],
    ];
    $rowH = 12;

    // Draws the table heading row (repeated on every new page)
    $drawHead = function () use ($pdf, $cols) {
        $pdf->SetFillColor(57, 84, 66);
        $pdf->SetTextColor(242, 235, 216);
        $pdf->SetDrawColor(57, 84, 66);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $x = 10; $y = $pdf->GetY();
        foreach ($cols as [$name, $w, $al]) {
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, 8, pdf_txt($name), 0, 0, $al === 'L' ? 'L' : $al, true);
            $x += $w;
        }
        $pdf->SetY($y + 8);
    };

    // No reservations: show a message instead of a table
    if (!$rows) {
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(82, 103, 90);
        $pdf->Cell(0, 20, pdf_txt('No reservations with a check-in date in ' . $monthLabel . ' for this filter.'), 0, 1, 'C');
    } else {
        $drawHead();

        // Colour for each status
        $statusColor = [
            'Pending'   => [160, 106, 0],
            'Confirmed' => [47, 120, 66],
            'Completed' => [48, 100, 150],
            'Cancelled' => [179, 38, 30],
        ];

        // One table row per reservation
        foreach ($rows as $n => $r) {
            // New page when the row does not fit: repeat the table heading
            if ($pdf->GetY() + $rowH > $bottom) {          // new page: repeat the table heading
                $pdf->AddPage();
                $drawHead();
            }
            $y = $pdf->GetY();
            $st = $r['status'] ?: 'Pending';

            // Zebra background + thin line under the row
            // zebra background + thin line under the row
            if ($n % 2 === 0) {
                $pdf->SetFillColor(247, 245, 236);
                $pdf->Rect(10, $y, 277, $rowH, 'F');
            }
            $pdf->SetDrawColor(221, 214, 191);
            $pdf->Line(10, $y + $rowH, 287, $y + $rowH);

            $x = 10;
            $mid = $y + ($rowH - 4.5) / 2;            // vertical centre for one-line cells

            // No.
            // No.
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(57, 84, 66);
            $pdf->SetXY($x, $mid);
            $pdf->Cell($cols[0][1], 4.5, (string) (int) $r['reservation_id'], 0, 0, 'C');
            $x += $cols[0][1];

            // Guest: name, email, contact on three lines
            // Guest: name, email, contact on three lines
            $gw = $cols[1][1] - 2;
            $pdf->SetXY($x + 1, $y + 1);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetTextColor(40, 60, 48);
            $pdf->Cell($gw, 3.8, $pdf->fit($r['fullname'], $gw), 0, 0, 'L');
            $pdf->SetFont('Helvetica', '', 7);
            $pdf->SetTextColor(82, 103, 90);
            $pdf->SetXY($x + 1, $y + 4.8);
            $pdf->Cell($gw, 3.2, $pdf->fit($r['email'], $gw), 0, 0, 'L');
            $pdf->SetXY($x + 1, $y + 8);
            $pdf->Cell($gw, 3.2, $pdf->fit($r['contact'], $gw), 0, 0, 'L');
            $x += $cols[1][1];

            // Room
            // Room
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(57, 84, 66);
            $pdf->SetXY($x + 1, $mid);
            $pdf->Cell($cols[2][1] - 2, 4.5, $pdf->fit($r['room_name'], $cols[2][1] - 2), 0, 0, 'L');
            $x += $cols[2][1];

            // Dates and number of guests
            // Dates, guests
            foreach ([
                [3, date('M j, Y', strtotime($r['check_in']))],
                [4, date('M j, Y', strtotime($r['check_out']))],
                [5, (string) (int) $r['guests']],
            ] as [$ci, $txt]) {
                $pdf->SetXY($x, $mid);
                $pdf->Cell($cols[$ci][1], 4.5, pdf_txt($txt), 0, 0, 'C');
                $x += $cols[$ci][1];
            }

            // Money amounts (cancelled rows are greyed out because they do not count in the totals)
            // Money (cancelled rows are greyed out because they do not count in the totals)
            $pdf->SetTextColor($st === 'Cancelled' ? 150 : 57, $st === 'Cancelled' ? 150 : 84, $st === 'Cancelled' ? 150 : 66);
            foreach ([
                [6, $r['total_amount']],
                [7, $r['downpayment']],
                [8, $r['balance']],
                [9, $r['security_deposit']],
            ] as [$ci, $val]) {
                $pdf->SetXY($x, $mid);
                $pdf->Cell($cols[$ci][1] - 2, 4.5, pdf_money($val), 0, 0, 'R');
                $x += $cols[$ci][1];
            }

            // Status (coloured text)
            // Status
            [$cr, $cg, $cb] = $statusColor[$st] ?? [57, 84, 66];
            $pdf->SetTextColor($cr, $cg, $cb);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetXY($x, $mid);
            $pdf->Cell($cols[10][1], 4.5, pdf_txt($st), 0, 0, 'C');

            $pdf->SetY($y + $rowH);
        }

        // TOTALS row at the bottom
        /* ---------- Totals row ---------- */
        if ($pdf->GetY() + 11 > $bottom) {
            $pdf->AddPage();
            $drawHead();
        }
        $y = $pdf->GetY() + 2;
        $pdf->SetFillColor(228, 234, 203);
        $pdf->Rect(10, $y, 277, 9, 'F');
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(57, 84, 66);
        $x0 = 10 + $cols[0][1] + $cols[1][1] + $cols[2][1] + $cols[3][1] + $cols[4][1] + $cols[5][1];
        $pdf->SetXY(10, $y + 2);
        $pdf->Cell($x0 - 10 - 2, 5, pdf_txt('TOTAL (cancelled reservations not counted)'), 0, 0, 'R');
        $x = $x0;
        foreach ([[6, $sumTotal], [7, $sumDown], [8, $sumBal], [9, $sumDep]] as [$ci, $val]) {
            $pdf->SetXY($x, $y + 2);
            $pdf->Cell($cols[$ci][1] - 2, 5, pdf_money($val), 0, 0, 'R');
            $x += $cols[$ci][1];
        }
        $pdf->SetY($y + 9);
    }

    // Small note under the table
    // small note under the table
    $pdf->SetFont('Helvetica', '', 7.5);
    $pdf->SetTextColor(110, 120, 112);
    $pdf->SetXY(10, min($pdf->GetY() + 4, $bottom - 4));
    $pdf->Cell(0, 4, pdf_txt('Generated on ' . date('F j, Y g:i A') . ' by ' . $by . '. Balance is paid upon check-in; deposit is the refundable security deposit.'), 0, 0, 'L');

    return $pdf;
}
