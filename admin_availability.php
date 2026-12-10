<?php
/* =========================================================
   Admin - Room availability
   - Monthly grid: every room x every day, showing how many units are still free
   - Daily detail: click a date to see who is staying and what is left
   - Stay checker: pick check-in / check-out and see the rooms free for the whole stay
   A unit is taken on a night by any reservation (Pending, Confirmed or Completed)
   that covers it. Cancelled reservations free the room again.
   ========================================================= */
require_once __DIR__ . "/admin_layout.php";
require_once __DIR__ . "/booking_lib.php";

/* ---------- Which month / day are we looking at? ---------- */
// Today's date
$today = new DateTimeImmutable('today');

// The date the admin clicked (if any), checked so only a real date is accepted
$selDate = null;
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '')) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['date']);
    if ($d && $d->format('Y-m-d') === $_GET['date']) $selDate = $d;
}

// Month being shown: from the URL, from the clicked date, or the current month
$monthStart = $today->modify('first day of this month');
if (preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '')) {
    $m = DateTimeImmutable::createFromFormat('!Y-m', $_GET['month']);
    if ($m) $monthStart = $m;
} elseif ($selDate) {
    $monthStart = $selDate->modify('first day of this month');
}

// Month facts: number of days, last day, previous and next month links
$daysInMonth = (int) $monthStart->format('t');
$monthEnd    = $monthStart->modify('last day of this month');
$prevMonth   = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth   = $monthStart->modify('+1 month')->format('Y-m');
$monthKey    = $monthStart->format('Y-m');

// Show the daily detail for the picked date; if none picked, today (when it is in this month)
// Show the daily detail for the picked date; if none picked, today (when it is in this month)
if (!$selDate && $today->format('Y-m') === $monthKey) $selDate = $today;
if ($selDate && $selDate->format('Y-m') !== $monthKey) $selDate = null;

/* ---------- Rooms ---------- */
// Load all rooms, sorted by id
$rooms = load_rooms($conn);
ksort($rooms);

// Units the admin put under maintenance are not available on any day
// Units the admin put under maintenance are not available on any day
$maint = maintenance_units($conn);

/* ---------- Month grid: units booked per room per day ---------- */
// MONTH GRID: first and last date to look at
$gridFrom = $monthStart->format('Y-m-d');
$gridTo   = $monthEnd->modify('+1 day')->format('Y-m-d');

// How many units are taken for each room on each day
$booked = [];   // [room_id][day number] => units taken
// Get every active reservation that touches this month
$stmt = $conn->prepare(
    "SELECT room_id, check_in, check_out
     FROM reservations
     WHERE COALESCE(status, 'Pending') <> 'Cancelled'
       AND check_in < ? AND check_out > ?"
);
$stmt->bind_param("ss", $gridTo, $gridFrom);
$stmt->execute();
$res = $stmt->get_result();
// Add one to every night of the stay that falls inside the month
while ($r = $res->fetch_assoc()) {
    $rid = (int) $r['room_id'];
    $in  = max(new DateTimeImmutable($r['check_in']), $monthStart);
    $out = min(new DateTimeImmutable($r['check_out']), $monthEnd->modify('+1 day'));
    for ($d = $in; $d < $out; $d = $d->modify('+1 day')) {
        $day = (int) $d->format('j');
        $booked[$rid][$day] = ($booked[$rid][$day] ?? 0) + 1;
    }
}

// DAILY DETAIL: guests staying on the picked date, grouped by room
/* ---------- Daily detail ---------- */
$dayRows = [];
if ($selDate) {
    $dKey = $selDate->format('Y-m-d');
    $stmt = $conn->prepare(
        "SELECT r.reservation_id, r.room_id, r.fullname, r.contact, r.check_in, r.check_out,
                r.guests, COALESCE(r.status, 'Pending') AS status
         FROM reservations r
         WHERE COALESCE(r.status, 'Pending') <> 'Cancelled'
           AND r.check_in <= ? AND r.check_out > ?
         ORDER BY r.room_id, r.check_in"
    );
    $stmt->bind_param("ss", $dKey, $dKey);
    $stmt->execute();
    $q = $stmt->get_result();
    while ($r = $q->fetch_assoc()) {
        $dayRows[(int) $r['room_id']][] = $r;
    }
}

// STAY CHECKER: check-in / check-out dates typed by the admin
/* ---------- Stay checker ---------- */
$chkIn  = (string) ($_GET['check_in'] ?? '');
$chkOut = (string) ($_GET['check_out'] ?? '');
$chkLeft = null;
$chkMsg  = '';
// If both dates are valid, work out the rooms free for the whole stay
if ($chkIn !== '' || $chkOut !== '') {
    $a = DateTimeImmutable::createFromFormat('!Y-m-d', $chkIn);
    $b = DateTimeImmutable::createFromFormat('!Y-m-d', $chkOut);
    if ($a && $b && $a->format('Y-m-d') === $chkIn && $b->format('Y-m-d') === $chkOut && $b > $a) {
        $chkLeft = rooms_left($conn, $chkIn, $chkOut, $rooms);
    } else {
        $chkMsg = 'Please pick a check-in date and a later check-out date.';
    }
}

// Builds a link to this page with the given settings
function av_url(array $extra): string
{
    return 'admin_availability.php?' . http_build_query($extra);
}

// Draw the admin header
admin_header('availability', 'Room Availability');
?>
<!-- Styles for this page -->
<style>
.av-top { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px; margin-bottom: 18px; }
.av-month { display: flex; align-items: center; gap: 10px; }
.av-month h2 { margin: 0; min-width: 190px; text-align: center; font-size: 1.35rem; }
.av-nav { display: inline-block; padding: 8px 18px; font-weight: 700; color: var(--forest); text-decoration: none; background: var(--card); border: 1.5px solid var(--line); border-radius: 999px; }
.av-nav:hover { background: var(--mist); }
.av-legend { display: flex; flex-wrap: wrap; gap: 14px; margin-left: auto; font-size: .85rem; color: var(--muted); }
.av-legend i { display: inline-block; width: 14px; height: 14px; margin-right: 6px; vertical-align: -2px; border-radius: 4px; }

.av-grid-wrap { overflow-x: auto; }
.av-grid { border-collapse: separate; border-spacing: 3px; width: 100%; font-size: .82rem; }
.av-grid th { padding: 4px 0; font-weight: 700; color: var(--forest); text-align: center; }
.av-grid th a { display: block; padding: 4px 0; color: inherit; text-decoration: none; border-radius: 8px; line-height: 1.2; }
.av-grid th a small { display: block; font-weight: 400; color: var(--muted); font-size: .68rem; }
.av-grid th a:hover { background: var(--mist); }
.av-grid th.is-today a { background: var(--gold); color: #5a3d00; }
.av-grid th.is-today a small { color: #5a3d00; }
.av-grid th.is-sel a { background: var(--forest); color: var(--paper); }
.av-grid th.is-sel a small { color: var(--paper); }
.av-grid th.is-wknd { color: #8a6a2d; }
.av-grid td.room { position: sticky; left: 0; z-index: 1; min-width: 150px; padding: 6px 12px 6px 4px; text-align: left; font-weight: 700; color: var(--forest); background: var(--card); white-space: nowrap; }
.av-grid td.room small { display: block; font-weight: 400; color: var(--muted); font-size: .72rem; }
.av-grid td.cell { min-width: 34px; height: 38px; padding: 0; text-align: center; font-weight: 800; border-radius: 8px; }
.av-grid td.cell a { display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; min-height: 38px; color: inherit; text-decoration: none; border-radius: 8px; }
.av-free { background: #dcebd0; color: #2f5a2a; }
.av-part { background: #f7e9c0; color: #7a5a00; }
.av-full { background: #efc9c9; color: #8a2d2d; }
.av-maint { background: #e4e0d6; color: #6b6556; }
.av-past { opacity: .45; }
.av-grid td.cell.is-sel { outline: 3px solid var(--forest); outline-offset: -1px; }

.av-card { margin-top: 26px; }
.av-card h2 { margin-top: 0; }
.av-day-room { padding: 14px 0; border-bottom: 1px solid var(--line); }
.av-day-room:last-child { border-bottom: 0; }
.av-day-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
.av-day-head strong { font-size: 1.02rem; color: var(--forest); }
.av-pill { padding: 3px 14px; font-size: .8rem; font-weight: 700; border-radius: 999px; }
.av-guests { margin: 8px 0 0; padding: 0; list-style: none; font-size: .88rem; color: var(--muted); }
.av-guests li { padding: 2px 0; }
.av-check { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; margin-bottom: 16px; }
.av-check label { display: flex; flex-direction: column; gap: 4px; font-size: .85rem; font-weight: 600; color: var(--muted); }
.av-check input { padding: 9px 14px; font: inherit; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; }
.av-check button { padding: 10px 26px; font: inherit; font-weight: 700; color: var(--paper); background: var(--forest); border: 0; border-radius: 999px; cursor: pointer; }
.av-check button:hover { background: #2b4033; }
.av-result { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px; }
.av-result div { padding: 10px 14px; border-radius: 12px; font-weight: 600; }
.av-result small { display: block; font-weight: 400; }
</style>

<!-- Month navigation (Prev / Next / Today) and the colour legend -->
<div class="av-top">
    <div class="av-month">
        <a class="av-nav" href="<?php echo av_url(['month' => $prevMonth]); ?>">&larr; Prev</a>
        <h2><?php echo h($monthStart->format('F Y')); ?></h2>
        <a class="av-nav" href="<?php echo av_url(['month' => $nextMonth]); ?>">Next &rarr;</a>
        <a class="av-nav" href="admin_availability.php">Today</a>
    </div>
    <div class="av-legend">
        <span><i class="av-free"></i>All free</span>
        <span><i class="av-part"></i>Some booked</span>
        <span><i class="av-full"></i>Fully booked</span>
        <span><i class="av-maint"></i>Under maintenance</span>
        <span>Numbers = rooms still free</span>
    </div>
</div>

<!-- Monthly grid: one row per room, one column per day -->
<div class="account-box">
    <h2>Monthly availability <small class="count-note">click a date for the daily details</small></h2>
    <div class="av-grid-wrap">
    <table class="av-grid">
        <tr>
            <th></th>
            <!-- Header row: the days of the month (links to the daily detail) -->
            <?php for ($day = 1; $day <= $daysInMonth; $day++):
                $dt = $monthStart->setDate((int) $monthStart->format('Y'), (int) $monthStart->format('n'), $day);
                $isToday = $dt->format('Y-m-d') === $today->format('Y-m-d');
                $isSel   = $selDate && $dt->format('Y-m-d') === $selDate->format('Y-m-d');
                $isWknd  = in_array($dt->format('N'), ['6', '7'], true);
            ?>
            <th class="<?php echo trim(($isToday ? 'is-today ' : '') . ($isSel ? 'is-sel ' : '') . ($isWknd ? 'is-wknd' : '')); ?>">
                <a href="<?php echo av_url(['month' => $monthKey, 'date' => $dt->format('Y-m-d')]); ?>"
                   title="<?php echo h($dt->format('l, F j, Y')); ?>">
                    <?php echo $day; ?><small><?php echo h($dt->format('D')); ?></small>
                </a>
            </th>
            <?php endfor; ?>
        </tr>

        <!-- One row per room; each cell shows how many units are free that day (colour = how full it is) -->
        <?php foreach ($rooms as $rid => $room):
            $all   = room_units((int) $rid);
            $total = bookable_units((int) $rid, $maint);
            $under = $all - $total; ?>
        <tr>
            <td class="room"><?php echo h($room['room_name']); ?>
                <small><?php echo $all; ?> room<?php echo $all > 1 ? 's' : ''; ?> in total<?php echo $under > 0 ? ' &middot; ' . $under . ' under maintenance' : ''; ?></small></td>
            <?php for ($day = 1; $day <= $daysInMonth; $day++):
                $dt   = $monthStart->setDate((int) $monthStart->format('Y'), (int) $monthStart->format('n'), $day);
                $used = $booked[(int) $rid][$day] ?? 0;
                $free = max(0, $total - $used);
                $cls  = $total === 0 ? 'av-maint' : ($free === 0 ? 'av-full' : (($used > 0 || $under > 0) ? 'av-part' : 'av-free'));
                $past = $dt < $today ? ' av-past' : '';
                $sel  = $selDate && $dt->format('Y-m-d') === $selDate->format('Y-m-d') ? ' is-sel' : '';
            ?>
            <td class="cell <?php echo $cls . $past . $sel; ?>"
                title="<?php echo h($room['room_name'] . ' - ' . $dt->format('M j') . ': ' . ($total === 0 ? 'under maintenance' : $free . ' of ' . $total . ' free')); ?>">
                <a href="<?php echo av_url(['month' => $monthKey, 'date' => $dt->format('Y-m-d')]); ?>"><?php echo $free; ?></a>
            </td>
            <?php endfor; ?>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>

<!-- Daily detail: who is staying each room on the picked date -->
<?php if ($selDate): ?>
<div class="account-box av-card">
    <h2>Night of <?php echo h($selDate->format('l, F j, Y')); ?></h2>
    <p><small>Rooms occupied the night of this date (guests who check in that day up to guests checking out the next day).</small></p>

    <?php foreach ($rooms as $rid => $room):
        $all   = room_units((int) $rid);
        $total = bookable_units((int) $rid, $maint);
        $under = $all - $total;
        $list  = $dayRows[(int) $rid] ?? [];
        $used  = count($list);
        $free  = max(0, $total - $used);
        $cls   = $total === 0 ? 'av-maint' : ($free === 0 ? 'av-full' : (($used > 0 || $under > 0) ? 'av-part' : 'av-free'));
    ?>
    <div class="av-day-room">
        <div class="av-day-head">
            <strong><?php echo h($room['room_name']); ?></strong>
            <span class="av-pill <?php echo $cls; ?>"><?php echo $total === 0 ? 'Under maintenance' : $free . ' of ' . $total . ' available'; ?></span>
            <?php if ($used): ?><span><small><?php echo $used; ?> booked</small></span><?php endif; ?>
            <?php if ($under > 0 && $total > 0): ?><span><small><?php echo $under; ?> under maintenance</small></span><?php endif; ?>
        </div>
        <?php if ($list): ?>
        <ul class="av-guests">
            <?php foreach ($list as $g): ?>
            <li>
                <span class="badge badge-<?php echo h($g['status']); ?>"><?php echo h($g['status']); ?></span>
                <strong>#<?php echo (int) $g['reservation_id']; ?></strong>
                <?php echo h($g['fullname']); ?> &middot; <?php echo h($g['contact']); ?>
                &middot; <?php echo h($g['check_in']); ?> &rarr; <?php echo h($g['check_out']); ?>
                &middot; <?php echo (int) $g['guests']; ?> guest<?php echo (int) $g['guests'] > 1 ? 's' : ''; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Stay checker: pick check-in and check-out to see the rooms free for the whole stay -->
<div class="account-box av-card">
    <h2>Check a stay</h2>
    <p><small>Pick the check-in and check-out dates to see the rooms that are free for the <em>whole</em> stay.</small></p>
    <form class="av-check" method="GET">
        <input type="hidden" name="month" value="<?php echo h($monthKey); ?>">
        <label>Check-in <input type="date" name="check_in" value="<?php echo h($chkIn); ?>" required></label>
        <label>Check-out <input type="date" name="check_out" value="<?php echo h($chkOut); ?>" required></label>
        <button type="submit">Check availability</button>
    </form>

    <?php if ($chkMsg): ?>
        <p><?php echo h($chkMsg); ?></p>
    <?php elseif ($chkLeft !== null): ?>
        <div class="av-result">
            <?php foreach ($rooms as $rid => $room):
                $free  = $chkLeft[(int) $rid] ?? 0;
                $total = room_units((int) $rid);
                $isMt  = bookable_units((int) $rid, $maint) === 0;
                $cls   = $isMt ? 'av-maint' : ($free === 0 ? 'av-full' : ($free < $total ? 'av-part' : 'av-free')); ?>
                <div class="<?php echo $cls; ?>"><?php echo h($room['room_name']); ?>
                    <small><?php echo $isMt ? 'Under maintenance' : ($free === 0 ? 'Fully booked' : $free . ' of ' . $total . ' available'); ?></small></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Page footer -->
<?php admin_footer(); ?>