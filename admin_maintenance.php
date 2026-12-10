<?php
/* =========================================================
   Admin - Room maintenance
   - Put some (or all) units of a room under maintenance: guests cannot book them
   - Mark them as available again when they are ready to use
   Everything is written to the Activity Logs.
   ========================================================= */
require_once __DIR__ . "/admin_layout.php";
require_once __DIR__ . "/booking_lib.php";

// Make sure the maintenance table exists
ensure_maintenance_table($conn);

// Load all rooms, sorted by id
$rooms = load_rooms($conn);
ksort($rooms);

// Highest number of rooms already booked on any single night from today on (cancelled ones ignored)
// Finds the most rooms of this type that are booked on any one night from today on
function peak_booked(mysqli $conn, int $roomId): int
{
    $today = date('Y-m-d');
    $stmt = $conn->prepare(
        "SELECT check_in, check_out FROM reservations
         WHERE room_id = ? AND COALESCE(status, 'Pending') <> 'Cancelled' AND check_out > ?"
    );
    $stmt->bind_param("is", $roomId, $today);
    $stmt->execute();
    $res = $stmt->get_result();

    $perDay = [];
    while ($r = $res->fetch_assoc()) {
        $from = max(new DateTimeImmutable($r['check_in']), new DateTimeImmutable($today));
        $to   = new DateTimeImmutable($r['check_out']);
        for ($d = $from, $i = 0; $d < $to && $i < 800; $d = $d->modify('+1 day'), $i++) {
            $k = $d->format('Y-m-d');
            $perDay[$k] = ($perDay[$k] ?? 0) + 1;
        }
    }
    return $perDay ? max($perDay) : 0;
}

// START / END maintenance (form submitted)
/* ---------- Start / end maintenance ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Who is doing it and which button was pressed
    $adminId   = (int) $_SESSION['admin_id'];
    $adminName = (string) $_SESSION['admin_name'];
    $action    = $_POST['action'] ?? '';

    // Reject the request if the security token (CSRF) does not match
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = "Your session expired. Please try again.";

    // START: put some units of a room under maintenance
    } elseif ($action === 'start') {

        $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
        $units  = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
        $reason = trim((string) ($_POST['reason'] ?? ''));

        $maint  = maintenance_units($conn);
        $room   = $roomId ? ($rooms[$roomId] ?? null) : null;
        $free   = $room ? bookable_units((int) $roomId, $maint) : 0;

        // Check the room, the reason and the number of units
        if (!$room) {
            $_SESSION['admin_flash'] = "That room does not exist.";
        } elseif ($reason === '') {
            $_SESSION['admin_flash'] = "Please write what is wrong with the room (the reason).";
        } elseif (!$units || $units < 1 || $units > $free) {
            $_SESSION['admin_flash'] = $free < 1
                ? $room['room_name'] . " is already fully under maintenance."
                : "Choose between 1 and $free unit(s) for " . $room['room_name'] . ".";
        } else {
            $reason = mb_substr($reason, 0, 255);
            $now    = date('Y-m-d H:i:s');

            // Save the maintenance record
            $stmt = $conn->prepare(
                "INSERT INTO room_maintenance (room_id, units, reason, started_at, started_by) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("iisss", $roomId, $units, $reason, $now, $adminName);
            $stmt->execute();

            $msg = "$units unit(s) of {$room['room_name']} are now under maintenance and cannot be booked.";

            // Warn when guests have already booked more rooms than what is left
            // Warn when guests have already booked more rooms than what is left
            $stillBookable = $free - $units;
            $peak = peak_booked($conn, (int) $roomId);
            if ($peak > $stillBookable) {
                $msg .= " Heads up: up to $peak room(s) of this type are already booked on some upcoming nights, "
                      . "but only $stillBookable are bookable now. Those reservations were not cancelled - "
                      . "please check the Reservations page.";
            }
            $_SESSION['admin_flash'] = $msg;

            // Record it in the activity log
            admin_log($conn, $adminId, $adminName, 'Maintenance',
                "Put $units unit(s) of {$room['room_name']} under maintenance: $reason");
        }

    // END: mark some or all units as available again
    } elseif ($action === 'end') {

        $mid     = filter_var($_POST['maintenance_id'] ?? null, FILTER_VALIDATE_INT);
        $release = filter_var($_POST['release_units'] ?? null, FILTER_VALIDATE_INT);

        // Find the open maintenance record
        $stmt = $conn->prepare(
            "SELECT room_id, units, reason, started_at, started_by
             FROM room_maintenance WHERE maintenance_id = ? AND ended_at IS NULL"
        );
        $stmt->bind_param("i", $mid);
        $stmt->execute();
        $row = $mid ? $stmt->get_result()->fetch_assoc() : null;

        if (!$row) {
            $_SESSION['admin_flash'] = "That maintenance entry was already closed.";
        } else {
            $total = (int) $row['units'];
            $name  = $rooms[(int) $row['room_id']]['room_name'] ?? ('room #' . (int) $row['room_id']);

            if (!$release || $release < 1 || $release > $total) {
                $_SESSION['admin_flash'] = "Choose between 1 and $total unit(s) to make available for $name.";
            } else {
                $now = date('Y-m-d H:i:s');

                // All units are ready: close the whole record
                if ($release === $total) {
                    // every unit is ready: close the whole entry
                    $stmt = $conn->prepare("UPDATE room_maintenance SET ended_at = ?, ended_by = ? WHERE maintenance_id = ? AND ended_at IS NULL");
                    $stmt->bind_param("ssi", $now, $adminName, $mid);
                    $stmt->execute();

                    $_SESSION['admin_flash'] = "$release unit(s) of $name are available for booking again.";
                    admin_log($conn, $adminId, $adminName, 'Maintenance',
                        "Marked $release unit(s) of $name as available again");
                // Only some units are ready: the rest stay under maintenance (done as one transaction)
                } else {
                    // only some units are ready: the rest stay under maintenance
                    $left = $total - $release;
                    $conn->begin_transaction();
                    try {
                        // keep the entry open with the units that are still broken
                        $stmt = $conn->prepare("UPDATE room_maintenance SET units = ? WHERE maintenance_id = ? AND ended_at IS NULL");
                        $stmt->bind_param("ii", $left, $mid);
                        $stmt->execute();

                        // write the released units in the history as a finished entry
                        $rid = (int) $row['room_id'];
                        $stmt = $conn->prepare(
                            "INSERT INTO room_maintenance (room_id, units, reason, started_at, started_by, ended_at, ended_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?)"
                        );
                        $stmt->bind_param("iisssss", $rid, $release, $row['reason'], $row['started_at'], $row['started_by'], $now, $adminName);
                        $stmt->execute();
                        $conn->commit();
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $_SESSION['admin_flash'] = "Something went wrong. Nothing was changed. Please try again.";
                        header("Location: admin_maintenance.php");
                        exit;
                    }

                    $_SESSION['admin_flash'] = "$release unit(s) of $name are available for booking again. $left unit(s) are still under maintenance.";
                    admin_log($conn, $adminId, $adminName, 'Maintenance',
                        "Marked $release of $total unit(s) of $name as available again ($left still under maintenance)");
                }
            }
        }
    }

    // Reload the page so the form is not sent twice
    header("Location: admin_maintenance.php");
    exit;
}

// Message from the last action (shown once)
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// DATA FOR THE PAGE: units in maintenance, open records and the last 15 finished ones
/* ---------- Data for the page ---------- */
$maint = maintenance_units($conn);

$active = [];
$res = $conn->query("SELECT * FROM room_maintenance WHERE ended_at IS NULL ORDER BY started_at DESC");
while ($r = $res->fetch_assoc()) $active[] = $r;

$history = [];
$res = $conn->query("SELECT * FROM room_maintenance WHERE ended_at IS NOT NULL ORDER BY ended_at DESC LIMIT 15");
while ($r = $res->fetch_assoc()) $history[] = $r;

// Formats a date/time for display
function mt_when(?string $dt): string
{
    return $dt ? date('M j, Y g:i A', strtotime($dt)) : '';
}

// Draw the admin header
admin_header('maintenance', 'Maintenance');
?>
<!-- Styles for this page -->
<style>
.mt-note { margin: 0 0 18px; color: var(--muted); }
.mt-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 0; }
.mt-form input[type="number"] { width: 78px; padding: 8px 12px; font: inherit; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; }
.mt-form input[type="text"] { flex: 1 1 200px; min-width: 170px; padding: 8px 14px; font: inherit; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; }
.mt-form input:focus { outline: none; border-color: var(--sage); }
.mt-form label { font-size: .8rem; font-weight: 700; color: var(--muted); }
.mt-start { color: #fff; background: #8a5a14; }
.mt-start:hover { background: #6f4810; }
.badge-Maint { background: #f7e9c0; color: #7a5a00; }
.badge-Partly { background: #fbeed0; color: #7a5a00; }
.mt-full-note { color: var(--muted); font-size: .88rem; }
.mt-empty { padding: 14px 0; color: var(--muted); }
/* the result message floats on screen, so the page does not need to jump to the top */
.admin-flash { position: fixed; top: 96px; left: 50%; transform: translateX(-50%); z-index: 1000; width: max-content; max-width: min(720px, 92vw); margin: 0; background: #e5e9cf; box-shadow: 0 10px 30px rgba(28, 44, 34, .25); cursor: pointer; transition: opacity .4s; }
.admin-flash.is-hiding { opacity: 0; }
.mt-release { flex-wrap: wrap; }
.mt-form input.is-invalid { border-color: #b3261e; }
.mt-release input[type="number"] { width: 70px; }
.mt-of { font-size: .85rem; color: var(--muted); white-space: nowrap; }
</style>

<!-- Result message -->
<?php if ($flash): ?>
    <div class="admin-flash"><?php echo h($flash); ?></div>
<?php endif; ?>

<!-- Short explanation for the admin -->
<p class="mt-note">
    If something is wrong with a room (broken aircon, leak, repairs, deep cleaning), put it under maintenance so guests cannot book it.
    When it is ready to use, type how many units are ready in <strong>Units ready</strong> and press <strong>Mark as available</strong>. The units that are not ready stay under maintenance.
</p>

<!-- Room status table: one row per room with a form to put units under maintenance -->
<div class="account-box">
    <h2>Room status</h2>
    <div class="table-wrap">
    <table class="booking-table">
        <tr>
            <th>Room</th><th>Total units</th><th>Under maintenance</th><th>Bookable</th><th>Status</th><th>Put under maintenance</th>
        </tr>
        <?php foreach ($rooms as $rid => $room):
            $total   = room_units((int) $rid);
            $under   = min($total, $maint[(int) $rid] ?? 0);
            $bookable = $total - $under;
            if ($under === 0)              { $cls = 'badge-Confirmed'; $label = 'Available'; }
            elseif ($bookable === 0)       { $cls = 'badge-Cancelled'; $label = 'Under maintenance'; }
            else                           { $cls = 'badge-Partly';    $label = 'Partly under maintenance'; }
        ?>
        <tr>
            <td><strong><?php echo h($room['room_name']); ?></strong><br><small><?php echo h($room['room_type']); ?></small></td>
            <td><?php echo $total; ?></td>
            <td><?php echo $under; ?></td>
            <td><?php echo $bookable; ?></td>
            <td><span class="badge <?php echo $cls; ?>"><?php echo $label; ?></span></td>
            <td>
                <?php if ($bookable < 1): ?>
                    <span class="mt-full-note">All units are under maintenance.</span>
                <?php else: ?>
                <form method="POST" class="mt-form">
                    <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                    <input type="hidden" name="action" value="start">
                    <input type="hidden" name="room_id" value="<?php echo (int) $rid; ?>">
                    <label>Units
                        <input type="number" name="units" min="1" max="<?php echo $bookable; ?>" value="1" required>
                    </label>
                    <input type="text" name="reason" maxlength="255" placeholder="What is wrong? e.g. Aircon not working" required>
                    <button type="submit" class="act-btn mt-start">Make unavailable</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>

<!-- Table of what is currently under maintenance with a form to mark units as available again -->
<div class="account-box" style="margin-top:26px;">
    <h2>Currently under maintenance <small class="count-note"><?php echo count($active); ?> open</small></h2>
    <?php if (!$active): ?>
        <p class="mt-empty">Nothing is under maintenance. All rooms can be booked.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="booking-table">
        <tr><th>Room</th><th>Units</th><th>Reason</th><th>Since</th><th>Set by</th><th>Action</th></tr>
        <?php foreach ($active as $m): ?>
        <tr>
            <td><?php echo h($rooms[(int) $m['room_id']]['room_name'] ?? ('Room #' . (int) $m['room_id'])); ?></td>
            <td><?php echo (int) $m['units']; ?></td>
            <td><?php echo h($m['reason']); ?></td>
            <td><?php echo h(mt_when($m['started_at'])); ?></td>
            <td><?php echo h($m['started_by']); ?></td>
            <td>
                <form method="POST" class="mt-form mt-release">
                    <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>">
                    <input type="hidden" name="action" value="end">
                    <input type="hidden" name="maintenance_id" value="<?php echo (int) $m['maintenance_id']; ?>">
                    <label>Units ready
                        <input type="number" name="release_units" min="0" max="<?php echo (int) $m['units']; ?>" value="0" required>
                    </label>
                    <span class="mt-of">of <?php echo (int) $m['units']; ?></span>
                    <button type="submit" class="act-btn act-accept">Mark as available</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Recently finished maintenance -->
<?php if ($history): ?>
<div class="account-box" style="margin-top:26px;">
    <h2>Recently finished <small class="count-note">last <?php echo count($history); ?></small></h2>
    <div class="table-wrap">
    <table class="booking-table">
        <tr><th>Room</th><th>Units</th><th>Reason</th><th>Started</th><th>Made available</th></tr>
        <?php foreach ($history as $m): ?>
        <tr>
            <td><?php echo h($rooms[(int) $m['room_id']]['room_name'] ?? ('Room #' . (int) $m['room_id'])); ?></td>
            <td><?php echo (int) $m['units']; ?></td>
            <td><?php echo h($m['reason']); ?></td>
            <td><?php echo h(mt_when($m['started_at'])); ?><br><small>by <?php echo h($m['started_by']); ?></small></td>
            <td><?php echo h(mt_when($m['ended_at'])); ?><br><small>by <?php echo h((string) $m['ended_by']); ?></small></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- Scripts for the page -->
<script>
/* "Mark as available": the box turns red when the number is not valid (no popup, no text) */
document.querySelectorAll('.mt-release').forEach(function (form) {
    var box = form.release_units;
    box.addEventListener('input', function () { box.classList.remove('is-invalid'); });
    form.addEventListener('submit', function (e) {
        var n = parseInt(box.value, 10), max = parseInt(box.max, 10);
        if (!n || n < 1 || n > max) { e.preventDefault(); box.classList.add('is-invalid'); box.focus(); }
    });
});

/* stay at the same place after pressing a button (the page reloads) */
document.addEventListener('submit', function (e) {
    if (!e.defaultPrevented) {
        try { sessionStorage.setItem('mt_scroll', String(window.scrollY)); } catch (x) {}
    }
});
(function () {
    try {
        var y = sessionStorage.getItem('mt_scroll');
        if (y !== null) { sessionStorage.removeItem('mt_scroll'); window.scrollTo(0, parseInt(y, 10) || 0); }
    } catch (x) {}

    var note = document.querySelector('.admin-flash');
    if (note) {
        var hide = function () { note.classList.add('is-hiding'); setTimeout(function () { note.remove(); }, 400); };
        note.addEventListener('click', hide);
        setTimeout(hide, 7000);
    }
})();
</script>

<!-- Page footer -->
<?php admin_footer(); ?>