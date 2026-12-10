<?php
// Admin dashboard: summary numbers and charts. Load the admin layout (login check, database).
require_once __DIR__ . "/admin_layout.php";

// ---------- Chart helpers (plain SVG, no internet needed) ----------
// ---------- Chart helpers (plain SVG, no internet needed) ----------
// Shortens numbers: 1500 becomes 1.5k, 2000000 becomes 2M
function chart_short($v)
{
    if ($v >= 1000000) return rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.') . 'M';
    if ($v >= 1000)    return rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'k';
    return (string) (int) round($v);
}

// Draws a bar chart as an SVG picture ($labels = names under bars, $values = bar heights, $colors = bar colours, $prefix = e.g. the peso sign)
function bar_chart(array $labels, array $values, array $colors, string $prefix = ''): string
{
    $w = 480; $h = 260;
    $left = 52; $right = 12; $top = 22; $bottom = 38;
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;

    // Pick a "nice" step for the vertical scale (always 4 steps)
    $max = max($values ?: [0]);

    if ($max > 0) {
        $rough = $max / 4;
        $mag = pow(10, floor(log10($rough)));
        $step = $mag;
        foreach ([1, 2, 5, 10] as $m) {
            if ($m * $mag >= $rough) { $step = $m * $mag; break; }
        }
        if ($prefix === '' && $step < 1) $step = 1;
    } else {
        $step = ($prefix === '') ? 1 : 250;
    }
    $topVal = $step * 4;

    // Start the SVG and draw the horizontal grid lines with their numbers
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="chart-svg" role="img">';

    for ($i = 0; $i <= 4; $i++) {
        $y = round($top + $plotH - ($plotH * $i / 4), 1);
        $svg .= '<line x1="' . $left . '" y1="' . $y . '" x2="' . ($w - $right) . '" y2="' . $y . '" class="chart-line"/>';
        $svg .= '<text x="' . ($left - 8) . '" y="' . ($y + 4) . '" text-anchor="end" class="chart-text">'
              . $prefix . chart_short($step * $i) . '</text>';
    }

    // Size of each bar
    $n = count($values);
    $slot = $plotW / max($n, 1);
    $barW = min(56, $slot * 0.6);

    // Draw each bar, its value above it and its label below it
    foreach ($values as $i => $v) {
        $bh = $topVal > 0 ? $plotH * $v / $topVal : 0;
        $x = round($left + $slot * $i + ($slot - $barW) / 2, 1);
        $y = round($top + $plotH - $bh, 1);
        $cx = round($x + $barW / 2, 1);

        $svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . round($barW, 1) . '" height="' . round($bh, 1)
              . '" rx="6" fill="' . $colors[$i % count($colors)] . '"/>';

        if ($v > 0) {
            $svg .= '<text x="' . $cx . '" y="' . ($y - 6) . '" text-anchor="middle" class="chart-value">'
                  . $prefix . chart_short($v) . '</text>';
        }

        $svg .= '<text x="' . $cx . '" y="' . ($top + $plotH + 20) . '" text-anchor="middle" class="chart-text">'
              . htmlspecialchars($labels[$i]) . '</text>';
    }

    // Show "No data yet" if every value is zero
    if ($max <= 0) {
        $svg .= '<text x="' . ($left + $plotW / 2) . '" y="' . ($top + $plotH / 2) . '" text-anchor="middle" class="chart-empty">No data yet</text>';
    }

    return $svg . '</svg>';
}

// Summary numbers: total, pending, confirmed reservations and revenue (not counting cancelled)
// Summary numbers
$stats = $conn->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(COALESCE(status,'Pending') = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Confirmed'), 0) AS confirmed,
            COALESCE(SUM(CASE WHEN COALESCE(status,'Pending') <> 'Cancelled' THEN total_amount END), 0) AS revenue
     FROM reservations"
)->fetch_assoc();

// Counts of users, admins and rooms
$userCount  = $conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
$adminCount = $conn->query("SELECT COUNT(*) AS c FROM admins")->fetch_assoc()['c'];
$roomCount  = $conn->query("SELECT COUNT(*) AS c FROM rooms")->fetch_assoc()['c'];

// Chart data: number of reservations per status
// ---------- Chart data ----------
$statusCounts = ['Pending' => 0, 'Confirmed' => 0, 'Cancelled' => 0, 'Completed' => 0];
$res = $conn->query("SELECT COALESCE(status, 'Pending') AS s, COUNT(*) AS c FROM reservations GROUP BY s");
while ($row = $res->fetch_assoc()) {
    if (isset($statusCounts[$row['s']])) {
        $statusCounts[$row['s']] = (int) $row['c'];
    }
}

// Chart data: revenue for each of the last 6 months
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $d = new DateTime('first day of this month');
    $d->modify("-$i month");
    $months[$d->format('Y-m')] = ['label' => $d->format('M'), 'revenue' => 0.0];
}
$res = $conn->query(
    "SELECT DATE_FORMAT(check_in, '%Y-%m') AS ym, SUM(total_amount) AS rev
     FROM reservations
     WHERE COALESCE(status, 'Pending') <> 'Cancelled'
     GROUP BY ym"
);
while ($row = $res->fetch_assoc()) {
    if (isset($months[$row['ym']])) {
        $months[$row['ym']]['revenue'] = (float) $row['rev'];
    }
}

// Chart data: number of bookings per room
$roomChart = [];
$res = $conn->query(
    "SELECT rm.room_name, COUNT(r.reservation_id) AS c
     FROM rooms rm
     LEFT JOIN reservations r
            ON r.room_id = rm.room_id AND COALESCE(r.status, 'Pending') <> 'Cancelled'
     GROUP BY rm.room_id, rm.room_name
     ORDER BY rm.room_id"
);
while ($row = $res->fetch_assoc()) {
    $roomChart[] = $row;
}
$roomMax = max(array_merge([1], array_map(fn($r) => (int) $r['c'], $roomChart)));

// ---------- Completed payments (money actually collected) ----------
// A reservation is fully paid once the admin marks it Completed: the guest has paid the
// downpayment + taxes online and the remaining balance at check-in.
// "Estimated revenue" above = every non-cancelled booking; this section = Completed bookings only.
$paid = $conn->query(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(total_amount), 0) AS collected,
            COALESCE(SUM(downpayment + balance), 0) AS room_charges,
            COALESCE(SUM(GREATEST(total_amount - downpayment - balance, 0)), 0) AS taxes,
            COALESCE(SUM(CASE WHEN deposit_status = 'Withheld' THEN security_deposit END), 0) AS dep_withheld,
            COALESCE(SUM(CASE WHEN deposit_status = 'Refunded' THEN security_deposit END), 0) AS dep_refunded,
            COALESCE(SUM(CASE WHEN deposit_status = 'Held'     THEN security_deposit END), 0) AS dep_held
     FROM reservations
     WHERE status = 'Completed'"
)->fetch_assoc();

// Bookings that are accepted/waiting but not fully paid yet
// Bookings that are accepted/waiting but not fully paid yet
$open = $conn->query(
    "SELECT COALESCE(SUM(total_amount), 0) AS remaining,
            COALESCE(SUM(CASE WHEN status = 'Confirmed' THEN balance END), 0) AS balance_due
     FROM reservations
     WHERE COALESCE(status, 'Pending') IN ('Pending', 'Confirmed')"
)->fetch_assoc();

// Estimated revenue vs collected revenue
$estimated   = (float) $stats['revenue'];
$collected   = (float) $paid['collected'];

// Collected per month (same 6 months and same check-in date as the estimated chart, so they compare 1:1)
$paidMonths = [];
foreach ($months as $ym => $m) {
    $paidMonths[$ym] = ['label' => $m['label'], 'revenue' => 0.0];
}
$res = $conn->query(
    "SELECT DATE_FORMAT(check_in, '%Y-%m') AS ym, SUM(total_amount) AS rev
     FROM reservations
     WHERE status = 'Completed'
     GROUP BY ym"
);
while ($row = $res->fetch_assoc()) {
    if (isset($paidMonths[$row['ym']])) {
        $paidMonths[$row['ym']]['revenue'] = (float) $row['rev'];
    }
}

// Collected money per room
// Collected per room
$paidRooms = [];
$res = $conn->query(
    "SELECT rm.room_name, COALESCE(SUM(r.total_amount), 0) AS amt, COUNT(r.reservation_id) AS c
     FROM rooms rm
     LEFT JOIN reservations r ON r.room_id = rm.room_id AND r.status = 'Completed'
     GROUP BY rm.room_id, rm.room_name
     ORDER BY rm.room_id"
);
while ($row = $res->fetch_assoc()) {
    $paidRooms[] = $row;
}
$paidRoomMax = max(array_merge([1], array_map(fn($r) => (float) $r['amt'], $paidRooms)));

?>
<!-- Draw the admin header (page title and tabs) -->
<?php admin_header('dashboard', 'Dashboard'); ?>

    <!-- Summary cards -->
    <div class="admin-stats">
        <a class="admin-stat stat-link" href="admin_reservations.php"><strong><?php echo (int) $stats['total']; ?></strong><span>Total reservations</span></a>
        <a class="admin-stat stat-link" href="admin_reservations.php?status=Pending"><strong><?php echo (int) $stats['pending']; ?></strong><span>Pending (needs action)</span></a>
        <a class="admin-stat stat-link" href="admin_reservations.php?status=Confirmed"><strong><?php echo (int) $stats['confirmed']; ?></strong><span>Confirmed</span></a>
        <div class="admin-stat"><strong class="stat-money">&#8369;<?php echo number_format((float) $stats['revenue'], 2); ?></strong><span>Revenue (not cancelled)</span></div>
        <a class="admin-stat stat-link" href="admin_users.php"><strong><?php echo (int) $userCount; ?></strong><span>Registered users</span></a>
        <?php if (is_super_admin()): ?>
        <a class="admin-stat stat-link" href="admin_accounts.php"><strong><?php echo (int) $adminCount; ?></strong><span>Admin accounts</span></a>
        <?php endif; ?>
        <a class="admin-stat stat-link" href="admin_rooms.php"><strong><?php echo (int) $roomCount; ?></strong><span>Rooms</span></a>
    </div>

    <!-- Reminder when reservations are waiting for approval -->
    <?php if ((int) $stats['pending'] > 0): ?>
        <div class="admin-flash">
            <?php echo (int) $stats['pending']; ?> reservation(s) are waiting for your approval.
            <a href="admin_reservations.php?status=Pending">Review pending &rarr;</a>
        </div>
    <?php endif; ?>

    <!-- First row of charts: status, monthly revenue, bookings per room -->
    <div class="chart-grid">

        <div class="account-box chart-card">
            <h2>Reservations by Status</h2>
            <?php echo bar_chart(
                array_keys($statusCounts),
                array_values($statusCounts),
                ['#EBBA4A', '#879B74', '#c96b6b', '#7ba3c2']
            ); ?>
        </div>

        <div class="account-box chart-card">
            <h2>Revenue &middot; Last 6 Months</h2>
            <?php echo bar_chart(
                array_column($months, 'label'),
                array_column($months, 'revenue'),
                ['#395442'],
                '&#8369;'
            ); ?>
        </div>

        <div class="account-box chart-card">
            <h2>Bookings per Room</h2>
            <?php foreach ($roomChart as $rc): ?>
                <div class="hbar">
                    <span class="hbar-label"><?php echo h($rc['room_name']); ?></span>
                    <span class="hbar-track"><span class="hbar-fill" style="width: <?php echo round(100 * (int) $rc['c'] / $roomMax); ?>%"></span></span>
                    <span class="hbar-num"><?php echo (int) $rc['c']; ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$roomChart): ?><p>No rooms yet.</p><?php endif; ?>
        </div>

    </div>

    <!-- =====  Completed payments section (money really collected)  ===== -->
    <!-- =====================  COMPLETED PAYMENTS  ===================== -->
    <h2 class="pay-section-title">Completed Payments</h2>
    <p class="pay-section-note">
        Money that is fully collected: reservations marked <strong>Completed</strong> (downpayment and taxes paid online,
        balance paid at check-in). The revenue card above is only an estimate because it also counts bookings that are not fully paid yet.
    </p>

    <!-- Payment summary cards -->
    <div class="admin-stats pay-stats">
        <div class="admin-stat"><strong>&#8369;<?php echo number_format($collected, 2); ?></strong><span>Collected revenue (Completed)</span></div>
        <a class="admin-stat stat-link" href="admin_reservations.php?status=Completed"><strong><?php echo (int) $paid['cnt']; ?></strong><span>Fully paid reservations</span></a>
        <div class="admin-stat"><strong>&#8369;<?php echo number_format((float) $open['remaining'], 2); ?></strong><span>Still to collect (Pending + Confirmed)</span></div>
        <div class="admin-stat"><strong>&#8369;<?php echo number_format((float) $open['balance_due'], 2); ?></strong><span>Balance due at check-in (Confirmed)</span></div>
        <div class="admin-stat"><strong>&#8369;<?php echo number_format((float) $paid['dep_withheld'], 2); ?></strong><span>Deposits kept for damages</span></div>
    </div>

    <!-- Second row of charts and the breakdown tables -->
    <div class="chart-grid pay-grid">

        <div class="account-box chart-card">
            <h2>Collected Revenue &middot; Last 6 Months</h2>
            <?php echo bar_chart(
                array_column($paidMonths, 'label'),
                array_column($paidMonths, 'revenue'),
                ['#879B74'],
                '&#8369;'
            ); ?>
        </div>

        <div class="account-box chart-card">
            <h2>Estimated vs Collected</h2>
            <?php echo bar_chart(
                ['Estimated', 'Collected', 'To collect'],
                [$estimated, $collected, (float) $open['remaining']],
                ['#395442', '#879B74', '#EBBA4A'],
                '&#8369;'
            ); ?>
        </div>

        <div class="account-box chart-card">
            <h2>Collected per Room</h2>
            <?php foreach ($paidRooms as $pr): ?>
                <div class="hbar">
                    <span class="hbar-label"><?php echo h($pr['room_name']); ?></span>
                    <span class="hbar-track"><span class="hbar-fill" style="width: <?php echo round(100 * (float) $pr['amt'] / $paidRoomMax); ?>%"></span></span>
                    <span class="hbar-num">&#8369;<?php echo chart_short((float) $pr['amt']); ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$paidRooms): ?><p>No rooms yet.</p><?php endif; ?>
        </div>

        <div class="account-box chart-card">
            <h2>Where the Collected Money Comes From</h2>
            <table class="booking-table pay-mini">
                <tr><td>Room charges (downpayment + balance)</td><td class="num"><?php echo peso_html($paid['room_charges']); ?></td></tr>
                <tr><td>Taxes and fees</td><td class="num"><?php echo peso_html($paid['taxes']); ?></td></tr>
                <tr class="pay-mini-total"><td>Collected revenue</td><td class="num"><?php echo peso_html($collected); ?></td></tr>
            </table>
            <h2 class="pay-sub">Security deposits (not revenue)</h2>
            <table class="booking-table pay-mini">
                <tr><td>Held (not yet refunded)</td><td class="num"><?php echo peso_html($paid['dep_held']); ?></td></tr>
                <tr><td>Refunded to guests</td><td class="num"><?php echo peso_html($paid['dep_refunded']); ?></td></tr>
                <tr><td>Withheld for damages</td><td class="num"><?php echo peso_html($paid['dep_withheld']); ?></td></tr>
            </table>
        </div>

    </div>

<!-- Page footer -->
<?php admin_footer(); ?>