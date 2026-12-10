<?php
// Navigation bar shared by all pages. Start the session if needed.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Is a customer logged in?
$loggedIn = isset($_SESSION['user_id']);
// Find the current page's file name so its menu link can be highlighted
// Highlight the link of the page the guest is on
$currentPage = strtolower(basename(parse_url($_SERVER['PHP_SELF'] ?? '', PHP_URL_PATH)));
// Pages that belong to the booking process (they highlight "Book now")
$bookingPages = ['booking.php', 'guest_info.php', 'payment.php', 'invoice.php', 'cancel_reservation.php'];
// Returns the "active" attribute when the link is for the current page
function nav_active($pages, $current) {
    return in_array($current, (array) $pages, true) ? ' class="active" aria-current="page"' : '';
}
// Icon (SVG drawing of a person) for the account button
$userIcon = '<svg viewBox="0 0 48 48" width="44" height="44" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="24" cy="24" r="22"/><circle cx="24" cy="18" r="7"/><path d="M10.5 38v-3a9 9 0 0 1 9-9h9a9 9 0 0 1 9 9v3"/></svg>';
?>
<!-- Navbar styles (account icon, dropdown menu, highlighted link, small-screen layout) -->
<style>
/* Account icon: far right of the page, on the navbar line, outside the navbar pill */
.nav-row { position: relative; z-index: 50; width: 100%; padding-top: 14px; box-sizing: border-box; }
.nav-row .navbar { margin-top: 0; }
/* the menu box covers the navbar's height, so the icon is centred on the navbar line */
.nav-row .acct-menu { position: absolute; top: 14px; bottom: 0; right: 24px; z-index: 60; display: flex; align-items: center; }
.nav-row .acct-btn {
    display: flex; align-items: center; justify-content: center;
    width: 48px; height: 48px; padding: 0; border-radius: 50%; cursor: pointer;
    background: #fcfaf2; color: #395442; border: 0; text-decoration: none;
    box-shadow: 0 4px 14px rgba(31, 48, 38, .25);
}
.nav-row .acct-btn:hover { background: #fff; color: #2c4235; }
.nav-row .acct-drop {
    position: absolute; right: 0; top: calc(50% + 30px); min-width: 160px;
    background: #fff; border-radius: 12px; padding: 6px;
    box-shadow: 0 6px 24px rgba(0,0,0,.25);
}
.nav-row .acct-drop[hidden] { display: none; }
.nav-row .acct-drop { min-width: 250px; padding: 18px 16px 16px; }
.nav-row .acct-drop .acct-title { margin: 0 8px 2px; font-size: 1.05rem; font-weight: 700; color: #1f2d24; }
.nav-row .acct-drop .acct-name { margin: 0 8px 10px; font-size: .85rem; color: #6b7a70; overflow-wrap: anywhere; }
.nav-row .acct-drop a.acct-link { display: block; padding: 11px 8px; border-radius: 8px; color: #1f2d24; text-decoration: none; font-weight: 600; font-size: .95rem; }
.nav-row .acct-drop a.acct-link:hover { background: #eef3dd; }
.nav-row .acct-drop a.acct-logout {
    display: block; margin-top: 10px; padding: 12px; text-align: center; text-decoration: none;
    border: 1px solid #c9c9c9; border-radius: 999px; background: #fff;
    color: #8a2d2d; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; font-size: .9rem;
}
.nav-row .acct-drop a.acct-logout:hover { background: #8a2d2d; border-color: #8a2d2d; color: #fff; }
/* current page highlight */
.nav-row .nav-links a.active { background: #dfe8c4; color: #2c4235; padding: 6px 14px; border-radius: 999px; border-bottom-color: transparent; }
.nav-row .nav-links a.nav-cta.active { background: #2c4235; color: #fff; padding: 10px 22px; box-shadow: 0 0 0 3px #C6D94C; }
/* leave room for the icon when the screen is not wide enough */
@media (max-width: 1320px) {
    .nav-row .navbar { margin-left: 16px; margin-right: 84px; width: auto; max-width: none; }
}
@media (max-width: 900px) { .nav-row .acct-menu { align-items: flex-start; padding-top: 14px; box-sizing: border-box; } .nav-row .acct-drop { top: 70px; } }
@media (max-width: 700px) {
    .nav-row .acct-menu { right: 12px; }
    .nav-row .acct-btn { width: 40px; height: 40px; }
    .nav-row .acct-btn svg { width: 36px; height: 36px; }
    .nav-row .navbar { margin-left: 10px; margin-right: 62px; }
}
@media print { .acct-menu { display: none; } }
</style>

<!-- Navigation bar with logo and menu links -->
<div class="nav-row">
<header class="navbar">

    <h2 class="logo">Bella Vista</h2>

    <nav class="nav-links">
        <a href="Homepage.php"<?php echo nav_active('homepage.php', $currentPage); ?>>Home</a>
        <a href="aboutus.php"<?php echo nav_active('aboutus.php', $currentPage); ?>>About Us</a>
        <a href="history.php"<?php echo nav_active('history.php', $currentPage); ?>>History</a>
        <a href="hotel_gallery.php"<?php echo nav_active('hotel_gallery.php', $currentPage); ?>>Hotel Gallery</a>
        <a href="rooms.php"<?php echo nav_active('rooms.php', $currentPage); ?>>Rooms</a>
        <a href="track_invoice.php"<?php echo nav_active('track_invoice.php', $currentPage); ?>>Track Invoice</a>
        <a href="booking.php" class="nav-cta<?php echo in_array($currentPage, $bookingPages, true) ? ' active' : ''; ?>">Book now</a>
    </nav>

</header>

<!-- Account button on the far right: dropdown menu if logged in, login link if not -->
<div class="acct-menu" id="acctMenu">
<!-- Logged in: show the account button and dropdown -->
<?php if ($loggedIn): ?>
    <button type="button" class="acct-btn" id="acctBtn" title="My account" aria-haspopup="true" aria-expanded="false"><?php echo $userIcon; ?></button>
    <div class="acct-drop" id="acctDrop" hidden>
        <p class="acct-title">My Account</p>
        <!-- Dropdown shows the user's name (if known) -->
        <?php if (!empty($_SESSION['fullname'])): ?><p class="acct-name"><?php echo htmlspecialchars($_SESSION['fullname'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <a href="user_page.php" class="acct-link">My Reservations</a>
        <a href="account_settings.php" class="acct-link">Change Information</a>
        <a href="booking.php" class="acct-link">Book a Room</a>
        <a href="logout.php" class="acct-logout">Log Out</a>
    </div>
    <!-- Script to open and close the dropdown -->
    <script>
    (function () {
        var btn = document.getElementById('acctBtn'), drop = document.getElementById('acctDrop');
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            drop.hidden = !drop.hidden;
            btn.setAttribute('aria-expanded', drop.hidden ? 'false' : 'true');
        });
        document.addEventListener('click', function () { drop.hidden = true; btn.setAttribute('aria-expanded', 'false'); });
    })();
    </script>
<!-- Not logged in: show a login icon instead -->
<?php else: ?>
    <a href="login.php" class="acct-btn" title="Login"><?php echo $userIcon; ?></a>
<?php endif; ?>
</div>
</div>