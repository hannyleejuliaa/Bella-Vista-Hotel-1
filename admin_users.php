<?php
// Admin page listing all registered customers. Load admin layout (login check, helpers).
require_once __DIR__ . "/admin_layout.php";

// Get every user plus how many reservations each has made
$users = $conn->query(
    "SELECT u.user_id, u.fullname, u.email, u.user_type,
            COUNT(r.reservation_id) AS bookings
     FROM users u
     LEFT JOIN reservations r ON r.user_id = u.user_id
     GROUP BY u.user_id, u.fullname, u.email, u.user_type
     ORDER BY u.user_id DESC"
);

// Draw the admin page header with the title
admin_header('users', 'Registered Users');
?>

<!-- Users table box -->
<div class="account-box">
    <h2>Registered Users <small class="count-note"><?php echo $users->num_rows; ?> found</small></h2>
    <!-- Show a message if there are no users, otherwise the table -->
    <?php if ($users->num_rows === 0): ?>
        <p>No registered users yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="booking-table">
        <tr><th>ID</th><th>Name</th><th>Email</th><th>Type</th><th>Reservations</th></tr>
        <!-- Loop through each user and show one table row -->
        <?php while ($u = $users->fetch_assoc()): ?>
        <tr>
            <td><?php echo (int) $u['user_id']; ?></td>
            <td><?php echo h($u['fullname']); ?></td>
            <td><?php echo h($u['email']); ?></td>
            <td><?php echo h(ucfirst($u['user_type'])); ?></td>
            <td><?php echo (int) $u['bookings']; ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Draw the page footer -->
<?php admin_footer(); ?>
