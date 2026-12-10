<?php
// Admin page listing every room type with its units and bookings. Load admin layout and booking helpers.
require_once __DIR__ . "/admin_layout.php";
require_once __DIR__ . "/booking_lib.php";

// How many units of each room are still free tonight (today to tomorrow)
// Units free tonight (today -> tomorrow)
$leftTonight = rooms_left($conn, date('Y-m-d'), date('Y-m-d', strtotime('+1 day')));
// Units currently under maintenance
$maint       = maintenance_units($conn);

// Get each room with how many active (not cancelled) bookings it has
$rooms = $conn->query(
    "SELECT rm.room_id, rm.room_name, rm.room_type, rm.price, rm.base_capacity, rm.max_capacity,
            rm.extra_after, rm.extra_fee,
            COUNT(r.reservation_id) AS bookings
     FROM rooms rm
     LEFT JOIN reservations r
            ON r.room_id = rm.room_id AND COALESCE(r.status, 'Pending') <> 'Cancelled'
     GROUP BY rm.room_id, rm.room_name, rm.room_type, rm.price, rm.base_capacity,
              rm.max_capacity, rm.extra_after, rm.extra_fee
     ORDER BY rm.room_id"
);

// Draw the admin page header
admin_header('rooms', 'Rooms');
?>

<!-- Rooms table -->
<div class="account-box">
    <h2>Rooms <small class="count-note"><?php echo $rooms->num_rows; ?> found</small></h2>
    <div class="table-wrap">
    <table class="booking-table">
        <tr>
            <th>ID</th><th>Room</th><th>Type</th><th>Price / night</th>
            <th>Base capacity</th><th>Max capacity</th><th>Extra fee</th><th>Total units</th><th>Under maintenance</th><th>Left tonight</th><th>Active bookings</th>
        </tr>
        <!-- One table row per room -->
        <?php while ($rm = $rooms->fetch_assoc()): ?>
        <tr>
            <td><?php echo (int) $rm['room_id']; ?></td>
            <td><?php echo h($rm['room_name']); ?></td>
            <td><?php echo h($rm['room_type']); ?></td>
            <td><?php echo peso_html($rm['price']); ?></td>
            <td><?php echo (int) $rm['base_capacity']; ?></td>
            <td><?php echo max_guests($rm); ?></td>
            <!-- Show the extra-guest fee rule if the room has one (otherwise a dash) -->
            <td><?php $rule = extra_rule($rm);
                echo $rule
                    ? peso_html($rule['fee']) . ' <small>per extra guest above ' . (int) $rule['after'] . ' (max ' . max_guests($rm) . ')</small>'
                    : '&mdash;'; ?></td>
            <!-- Total units of this room and how many are free tonight -->
            <?php
                $units = room_units((int) $rm['room_id']);
                $free  = $leftTonight[(int) $rm['room_id']] ?? $units;
            ?>
            <td><?php echo $units; ?></td>
            <!-- Units under maintenance (never more than the total) -->
            <td><?php $mu = min($units, $maint[(int) $rm['room_id']] ?? 0);
                echo $mu > 0 ? '<span class="badge badge-Pending">' . $mu . '</span>' : '&mdash;'; ?></td>
            <!-- Free-tonight badge: red when none are left, green otherwise -->
            <td><span class="badge <?php echo $free < 1 ? 'badge-Cancelled' : 'badge-Confirmed'; ?>"><?php echo $free . ' / ' . $units; ?></span></td>
            <td><?php echo (int) $rm['bookings']; ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
    </div>
</div>

<!-- Draw the page footer -->
<?php admin_footer(); ?>