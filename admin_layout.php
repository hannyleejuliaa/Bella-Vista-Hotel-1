<?php
/* =========================================================
   Shared by every admin page.
   - checks the admin is logged in
   - connects to the database
   - prints the top bar + page tabs (admin_header / admin_footer)
   ========================================================= */

// Start the session if it is not started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Not logged in as admin: go to the admin login page
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

// Load the database, admin settings and the activity log helpers
require_once __DIR__ . "/database.php";
require_once __DIR__ . "/admin_config.php";
require_once __DIR__ . "/admin_log.php";

// Make sure the admins table exists
setup_admins($conn);

// A regular admin who was suspended or deleted by the super admin is signed out right away
// A regular admin who was suspended or deleted by the super admin is signed out right away
if (empty($_SESSION['super_admin'])) {
    $chk = $conn->prepare("SELECT suspended FROM admins WHERE admin_id = ?");
    $chkId = (int) $_SESSION['admin_id'];
    $chk->bind_param("i", $chkId);
    $chk->execute();
    $chkRow = $chk->get_result()->fetch_assoc();

    if (!$chkRow || (int) $chkRow['suspended'] === 1) {
        if ($chkRow) {
            admin_presence($conn, $chkId, false);
        }
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['super_admin'], $_SESSION['csrf']);
        header("Location: admin_login.php?notice=" . ($chkRow ? 'suspended' : 'removed'));
        exit;
    }
}

// Tell the activity log this admin is online (refreshed on every admin page)
// Tell the activity log this admin is online (refreshed on every admin page)
admin_presence($conn, (int) $_SESSION['admin_id'], true);

// Security token (CSRF) used by the admin forms
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

// Short helper: safely show text in HTML
function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// Short helper: show an amount with the peso sign
function peso_html($n): string
{
    return '&#8369;' . number_format((float) $n, 2);
}

// True only when the super admin is signed in
function is_super_admin(): bool
{
    return !empty($_SESSION['super_admin']);
}

// Call at the top of a page that only the super admin may open
function require_super_admin(): void
{
    if (!is_super_admin()) {
        header("Location: admin_dashboard.php");
        exit;
    }
}

// Tabs that regular admins must not see (super admin only)
const SUPER_ONLY_PAGES = ['admins', 'activity'];

// Pages shown as tabs under the top bar
const ADMIN_PAGES = [
    'dashboard'    => ['Dashboard',      'admin_dashboard.php'],
    'reservations' => ['Reservations',   'admin_reservations.php'],
    'availability' => ['Availability',   'admin_availability.php'],
    'users'        => ['Registered Users', 'admin_users.php'],
    'admins'       => ['Admin Accounts', 'admin_accounts.php'],
    'rooms'        => ['Rooms',          'admin_rooms.php'],
    'maintenance'  => ['Maintenance',    'admin_maintenance.php'],
    'activity'     => ['Activity Logs',  'admin_activity.php'],
];

// Prints the top of every admin page: header bar, tabs and page title ($active = highlighted tab)
function admin_header(string $active, string $title): void
{
    global $conn;

    // Number of pending reservations (shown as a badge on the Reservations tab)
    $pending = (int) $conn->query(
        "SELECT COUNT(*) AS c FROM reservations WHERE COALESCE(status, 'Pending') = 'Pending'"
    )->fetch_assoc()['c'];
    ?>
<!-- Page layout -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($title); ?> | Bella Vista Admin</title>
    <!-- Main stylesheet (version number reloads it when the file changes) -->
    <link rel="stylesheet" href="Design.css?v=<?php echo @filemtime(__DIR__ . '/Design.css'); ?>">

<!-- Styles for all admin pages -->
<style>
/* ===== Admin pages (self-contained so they never depend on a cached Design.css) ===== */
/* Top bar and page tabs */
.admin-bar { box-shadow: 0 2px 10px rgba(0,0,0,.12); }
.admin-tabs { display: flex; gap: 6px; flex-wrap: wrap; padding: 12px 5%; background: var(--card); border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 5; }
.admin-tabs a { display: inline-flex; align-items: center; gap: 8px; padding: 9px 20px; font-weight: 700; font-size: .95rem; color: var(--forest); text-decoration: none; border-radius: 999px; transition: background .15s; }
.admin-tabs a:hover { background: var(--mist); }
.admin-tabs a.active { color: var(--paper); background: var(--forest); }
.tab-count { min-width: 22px; padding: 1px 8px; font-size: .75rem; text-align: center; color: #5a3d00; background: var(--gold); border-radius: 999px; }

.admin-wrap { max-width: 1280px; }
.admin-flash { margin-bottom: 22px; padding: 14px 20px; color: var(--forest); background: var(--mist); border: 1px solid var(--pistachio); border-left: 5px solid var(--forest); border-radius: 14px; font-weight: 600; }
.admin-flash a { color: var(--forest); margin-left: 10px; font-weight: 700; }

/* Stat cards */
/* stat cards: never let a long number run outside its card */
.admin-stats { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
.admin-stat { min-width: 0; padding: 20px 18px; }
.admin-stat strong { overflow-wrap: anywhere; }
.admin-stat strong.stat-money { font-size: clamp(1.2rem, 1.5vw, 1.5rem); line-height: 1.25; padding: 4px 0; }
.admin-wrap a.admin-stat { text-decoration: none; color: inherit; display: block; transition: transform .12s, box-shadow .12s; }
.admin-wrap a.admin-stat strong { color: var(--forest); }
.admin-wrap a.admin-stat:hover { transform: translateY(-3px); }
.admin-wrap a.admin-stat.on { background: var(--forest); border-color: var(--forest); }
.admin-wrap a.admin-stat.on strong, .admin-wrap a.admin-stat.on span { color: var(--paper); }

/* Small count text next to headings */
.count-note { margin-left: 10px; font-size: .85rem; font-weight: 400; color: var(--muted); font-family: var(--font-body); }

/* Search / filter bar */
.admin-filter { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 24px; padding: 16px 20px; background: var(--card); border: 1px solid var(--line); border-radius: var(--radius-md); box-shadow: var(--shadow); }
.admin-filter input, .admin-filter select { padding: 10px 16px; font: inherit; font-size: .92rem; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; outline: none; }
.admin-filter input:focus, .admin-filter select:focus { border-color: var(--sage); box-shadow: 0 0 0 3px rgba(135,155,116,.25); }
.admin-filter input[type="text"] { flex: 1 1 240px; min-width: 200px; }
.admin-filter label { display: flex; align-items: center; gap: 8px; font-size: .85rem; font-weight: 600; color: var(--muted); }
.admin-filter button { padding: 10px 26px; font: inherit; font-weight: 700; color: var(--paper); background: var(--forest); border: 0; border-radius: 999px; cursor: pointer; }
.admin-filter button:hover { background: #2b4033; }
.filter-clear { padding: 10px 6px; font-weight: 700; color: var(--muted); text-decoration: none; }
.filter-clear:hover { color: var(--forest); text-decoration: underline; }

/* Tables */
.admin-wrap .booking-table tr:hover td { background: rgba(228,234,203,.35); }
.admin-wrap .booking-table td { vertical-align: middle; }
.admin-wrap .booking-table td small { color: var(--muted); }
.admin-wrap .account-box h2 { display: flex; align-items: baseline; }

/* Status badges (Pending, Confirmed, Cancelled, Completed) */
.badge { display: inline-block; padding: 4px 14px; font-size: .8rem; font-weight: 700; border-radius: 999px; background: var(--mist); }
.badge-Pending   { background: #f7e9c0; color: #7a5a00; }
.badge-Confirmed { background: var(--pistachio); color: var(--forest); }
.badge-Cancelled { background: #f6dede; color: #8a2d2d; }
.badge-Completed { background: #d9e6f0; color: #2d5a80; }

/* Action buttons (Accept, Cancel, Complete) and inline confirmations */
.act-group { display: flex; gap: 8px; align-items: center; }
.act-form { margin: 0; }
.act-btn { padding: 7px 18px; font: inherit; font-size: .85rem; font-weight: 700; border-radius: 999px; border: 1.5px solid transparent; cursor: pointer; transition: background .15s; }
.act-accept   { color: #fff; background: var(--forest); }
.act-accept:hover { background: #2b4033; }
.act-cancel   { color: #8a2d2d; background: #fff; border-color: #e3b5b5; }
.act-cancel:hover { background: #f6dede; }
.act-complete { color: var(--forest); background: #fff; border-color: var(--sage); }
.act-complete:hover { background: var(--mist); }

/* guest e-mail / phone may wrap, so the table is narrower and Actions stays in view */
.admin-wrap .booking-table td small { display: block; white-space: normal; max-width: 190px; overflow-wrap: anywhere; }

/* inline confirmation inside the Actions cell */
.act-group.is-confirming .act-form { display: none; }
.act-confirm { display: flex; flex-direction: column; gap: 8px; min-width: 215px; max-width: 235px; white-space: normal; padding: 10px 14px; border-radius: 16px; background: #fffaf0; border: 1.5px solid #ecd9a4; }
.act-confirm-cancel { background: #fdf3f3; border-color: #e3b5b5; }
.act-confirm-msg { font-size: .85rem; line-height: 1.35; color: var(--forest); font-weight: 600; }
.act-confirm-cancel .act-confirm-msg { color: #8a2d2d; }
.act-confirm-btns { display: flex; gap: 8px; flex-wrap: nowrap; }
.act-confirm-btns .act-btn { padding: 7px 14px; white-space: nowrap; }
.act-confirm .act-cancel { color: #fff; background: #b43c3c; border-color: #b43c3c; }
.act-confirm .act-cancel:hover { background: #962f2f; }
.act-back { color: var(--forest); background: #fff; border-color: var(--sage); }
.act-back:hover { background: var(--mist); }
/* Delete reservation */
.act-delete { color: #8a2d2d; background: #fff; border-color: #e3b5b5; }
.act-delete:hover { background: #f6dede; }
.act-confirm-delete { background: #fdf3f3; border-color: #e3b5b5; }
.act-confirm-delete .act-confirm-msg { color: #8a2d2d; }
.act-confirm .act-delete { color: #fff; background: #b43c3c; border-color: #b43c3c; }
.act-confirm .act-delete:hover { background: #962f2f; }
.act-btn:focus-visible { outline: 3px solid var(--gold, #EBBA4A); outline-offset: 2px; }

/* ===== Reservations table: use the full screen width so nothing needs a sideways scroll ===== */
.admin-wrap { max-width: 1760px; padding: 0 2.5%; }
.res-table { font-size: .86rem; }
.res-table th { padding: 11px 8px; font-size: .78rem; white-space: normal; line-height: 1.25; vertical-align: middle; }
.res-table td { padding: 12px 8px; }
.res-table td.num { white-space: nowrap; }
.res-table td small { max-width: 200px; }
.res-table .stay { white-space: nowrap; line-height: 1.55; }
.res-table .stay small { display: inline; max-width: none; color: var(--muted); font-weight: 700; margin-right: 4px; }
.res-table .act-group { flex-direction: column; align-items: stretch; gap: 6px; min-width: 150px; }
.res-table .act-form .act-btn { width: 100%; padding: 7px 12px; white-space: nowrap; }
.res-table .dep-note { max-width: 130px; }

/* ===== Dashboard: Completed Payments section ===== */
.pay-section-title { margin: 38px 0 6px; padding-top: 26px; border-top: 2px solid var(--line); font-size: 1.5rem; color: var(--forest); }
.pay-section-note { margin: 0 0 20px; max-width: 900px; color: var(--muted); line-height: 1.5; }
.pay-mini { width: 100%; font-size: .92rem; }
.pay-mini td { padding: 9px 4px; border-bottom: 1px solid var(--line); }
.pay-mini td.num { text-align: right; white-space: nowrap; font-weight: 700; }
.pay-mini tr:last-child td { border-bottom: 0; }
.pay-mini .pay-mini-total td { border-top: 2px solid var(--forest); color: var(--forest); font-weight: 800; }
.chart-card .pay-sub { margin: 22px 0 6px; font-size: 1rem; color: var(--muted); }
.chart-card .hbar-num { flex-basis: 56px; white-space: nowrap; }
.dep-note { display: block; font-size: .75rem; font-weight: 700; }
.dep-Held { color: #7a5a00; }
.dep-Refunded { color: #2d5a80; }
.dep-Withheld { color: #8a2d2d; }

/* ===== Dashboard layout fixes ===== */
.admin-wrap .chart-grid > * { min-width: 0; }                          /* cards can never push the page wider */
.admin-wrap .pay-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: stretch; }
.admin-wrap .pay-stats { grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
.admin-wrap .pay-grid .chart-svg { max-height: 340px; }
.chart-card .hbar-label { flex-basis: 150px; }
.chart-card .hbar-track { min-width: 40px; }
/* the breakdown tables may wrap (the global admin table rule forces nowrap, which made them overflow the card) */
.admin-wrap .pay-mini { table-layout: auto; }
.admin-wrap .pay-mini td { white-space: normal; padding: 10px 6px; }
.admin-wrap .pay-mini td.num { white-space: nowrap; text-align: right; width: 1%; }
.admin-wrap .pay-mini tr:hover td { background: transparent; }
@media (max-width: 900px) {
    .admin-wrap .pay-grid { grid-template-columns: minmax(0, 1fr); }
}

/* live clock in the admin bar */
.admin-clock { display: inline-block; margin-right: 18px; padding: 5px 14px; font-size: .85rem; font-weight: 700; letter-spacing: .02em; color: var(--paper); background: rgba(255,255,255,.14); border-radius: 999px; white-space: nowrap; }
</style>
</head>
<body>

<!-- Top bar: logo, clock, signed-in name, log out link -->
<div class="admin-bar">
    <h2 class="logo">Bella Vista Admin</h2>
    <div>
        <span class="admin-clock" id="adminClock" title="Philippine time">--:--:--</span>
        <span>Signed in as <?php echo h($_SESSION['admin_name']); ?><?php if (!empty($_SESSION['super_admin'])): ?> <span class="badge badge-Confirmed">Super Admin</span><?php endif; ?></span>
        <a href="admin_logout.php">Log Out</a>
    </div>
</div>

<!-- Tabs: one link per admin page (super-admin-only tabs are hidden from regular admins) -->
<nav class="admin-tabs">
    <?php foreach (ADMIN_PAGES as $key => [$label, $file]): ?>
        <?php if (in_array($key, SUPER_ONLY_PAGES, true) && !is_super_admin()) continue; ?>
        <a href="<?php echo $file; ?>" class="<?php echo $key === $active ? 'active' : ''; ?>">
            <?php echo h($label); ?>
            <?php if ($key === 'reservations' && $pending > 0): ?>
                <span class="tab-count"><?php echo $pending; ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<!-- Main page content starts here (page title); each page adds its own content after this -->
<main class="admin-wrap">
    <h1><?php echo h($title); ?></h1>
<!-- (back to PHP: end of admin_header) -->
<?php
}

// Prints the bottom of every admin page: closes the content, adds the clock script
function admin_footer(): void
{
    ?>
</main>

<!-- Script: live clock and "online" heartbeat -->
<script>
/* Live clock (Philippine time, based on the server's time) + keeps this admin shown as "online" */
(function () {
    // Server time in milliseconds, compared with the browser time so the clock shows the server's time
    var offset = <?php echo (int) (time() * 1000); ?> - Date.now();
    var clock = document.getElementById('adminClock');
    var fmt;
    try {
        fmt = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var dfmt = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) { fmt = null; }
    // Update the clock text
    function tick() {
        var now = new Date(Date.now() + offset);
        clock.textContent = fmt ? fmt.format(now) + ' | ' + dfmt.format(now) : now.toLocaleString();
    }
    tick(); setInterval(tick, 1000);

    // Every 30 seconds tell the server this admin is still online
    setInterval(function () {
        if (!document.hidden) fetch('admin_activity_feed.php?ping=1', { cache: 'no-store', credentials: 'same-origin' }).catch(function () {});
    }, 30000);
})();
</script>
</body>
</html>
<?php
}