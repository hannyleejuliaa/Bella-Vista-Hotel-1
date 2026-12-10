<?php
// Activity Logs page (super admin only): shows who is online and the login/logout history, updated live.
require_once __DIR__ . "/admin_layout.php";
require_super_admin();

// Optional filters from the URL: event type and admin
$fEvent = in_array($_GET['event'] ?? '', ADMIN_LOG_EVENTS, true) ? $_GET['event'] : '';
$fAdmin = (int) ($_GET['admin'] ?? 0);

// Get the first batch of data (the page then updates itself)
$data = admin_activity_data($conn, $fEvent, $fAdmin);

// Draw the admin header
admin_header('activity', 'Activity Logs');
?>
<!-- Styles for this page -->
<style>
.al-live { display: inline-flex; align-items: center; gap: 8px; font-size: .85rem; font-weight: 700; color: #2f5a2a; }
.al-dot { width: 10px; height: 10px; border-radius: 50%; background: #3fa34d; box-shadow: 0 0 0 0 rgba(63,163,77,.6); animation: al-pulse 1.6s infinite; }
.al-live.is-off { color: #8a2d2d; }
.al-live.is-off .al-dot { background: #c0392b; animation: none; }
@keyframes al-pulse { 70% { box-shadow: 0 0 0 9px rgba(63,163,77,0); } 100% { box-shadow: 0 0 0 0 rgba(63,163,77,0); } }
.al-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; margin: -6px 0 18px; color: var(--muted); font-size: .88rem; }

.al-admins { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; }
.al-admin { display: flex; gap: 12px; align-items: center; padding: 12px 14px; background: #fff; border: 1.5px solid var(--line); border-radius: 14px; }
.al-admin .al-ava { flex: 0 0 38px; height: 38px; display: flex; align-items: center; justify-content: center; font-weight: 800; color: var(--paper); background: var(--sage); border-radius: 50%; position: relative; }
.al-admin.on .al-ava { background: var(--forest); }
.al-admin .al-ava::after { content: ""; position: absolute; right: -1px; bottom: -1px; width: 12px; height: 12px; border-radius: 50%; background: #b8b8b8; border: 2px solid #fff; }
.al-admin.on .al-ava::after { background: #3fa34d; }
.al-admin strong { display: block; color: var(--forest); font-size: .95rem; }
.al-admin small { display: block; color: var(--muted); font-size: .76rem; line-height: 1.35; }
.al-admin.on small.al-state { color: #2f5a2a; font-weight: 700; }
.al-admin small.al-session { color: var(--forest); font-weight: 700; }
.ev-Account { background: #d8ecec; color: #1f5a5a; }

.al-filter { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 14px; }
.al-filter select { padding: 9px 16px; font: inherit; color: var(--forest); background: #fff; border: 1.5px solid var(--line); border-radius: 999px; }

.al-table td { vertical-align: middle; }
.al-table td.al-time { white-space: nowrap; }
.al-table td.al-time small { display: block; color: var(--muted); }
.al-ev { display: inline-block; padding: 4px 14px; font-size: .8rem; font-weight: 700; border-radius: 999px; white-space: nowrap; }
.ev-Login { background: var(--pistachio); color: var(--forest); }
.ev-Logout { background: #d9e6f0; color: #2d5a80; }
.ev-Failed { background: #f6dede; color: #8a2d2d; }
.ev-Reservation { background: #f7e9c0; color: #7a5a00; }
.ev-Maintenance { background: #e6dcef; color: #5a3d80; }
@keyframes al-new { from { background: #fff3b8; } to { background: transparent; } }
.al-table tr.is-new td { animation: al-new 3.5s ease-out; }
.al-empty { padding: 24px 0; color: var(--muted); }
/* Fit all six columns on screen: let long text wrap instead of being cut off */
.admin-wrap .booking-table.al-table th, .admin-wrap .booking-table.al-table td { white-space: normal; padding: 12px 10px; }
.admin-wrap .booking-table.al-table td.al-time { white-space: nowrap; }
.admin-wrap .booking-table.al-table td:nth-child(4) { min-width: 180px; overflow-wrap: anywhere; }
</style>

<!-- Live status line ("Live" / "Connection lost") -->
<div class="al-head">
    <span class="al-live" id="alLive"><span class="al-dot"></span><span id="alLiveText">Live</span></span>
    <span>Updates automatically every few seconds &middot; last update <strong id="alUpdated"><?php echo h($data['server_time']); ?></strong></span>
</div>

<!-- Summary cards: admins online, logins today, failed logins today, total events -->
<div class="admin-stats">
    <div class="admin-stat"><strong id="stOnline"><?php echo (int) $data['stats']['online']; ?></strong><span>Admins online now</span></div>
    <div class="admin-stat"><strong id="stLogins"><?php echo (int) $data['stats']['logins']; ?></strong><span>Logins today</span></div>
    <div class="admin-stat"><strong id="stFailed"><?php echo (int) $data['stats']['failed']; ?></strong><span>Failed logins today</span></div>
    <div class="admin-stat"><strong id="stTotal"><?php echo (int) $data['stats']['total']; ?></strong><span>Total events logged</span></div>
</div>

<!-- Box showing each admin and whether they are online -->
<div class="account-box">
    <h2>Admin accounts <small class="count-note">green = logged in right now</small></h2>
    <div class="al-admins" id="alAdmins"></div>
</div>

<!-- Box with the history table and its filters -->
<div class="account-box" style="margin-top: 26px;">
    <h2>Log in / log out history <small class="count-note" id="alCount"></small></h2>

    <form class="al-filter" id="alFilter" onsubmit="return false;">
        <select id="fEvent" aria-label="Event">
            <option value="">All events</option>
            <?php foreach (ADMIN_LOG_EVENTS as $ev): ?>
                <option value="<?php echo h($ev); ?>" <?php echo $ev === $fEvent ? 'selected' : ''; ?>><?php echo h($ev); ?></option>
            <?php endforeach; ?>
        </select>
        <select id="fAdmin" aria-label="Admin">
            <option value="0">All admins</option>
            <?php foreach ($data['admins'] as $a): ?>
                <option value="<?php echo (int) $a['id']; ?>" <?php echo $a['id'] === $fAdmin ? 'selected' : ''; ?>><?php echo h($a['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <!-- History table (rows are filled in by the script below) -->
    <div class="table-wrap">
    <table class="booking-table al-table">
        <thead>
        <tr><th>Date &amp; time</th><th>Admin</th><th>Event</th><th>Details</th><th>Device</th><th>IP address</th></tr>
        </thead>
        <tbody id="alRows"></tbody>
    </table>
    </div>
    <p class="al-empty" id="alEmpty" style="display:none;">No activity yet.</p>
</div>

<!-- Script that refreshes the page data automatically -->
<script>
(function () {
    // How often to ask the server for new data (milliseconds)
    var POLL_MS = 3000;
    // The first data, put into the page by PHP
    var state = <?php echo json_encode($data); ?>;
    var seen = {};          // log ids already on screen (to highlight only new rows)
    var firstRender = true;
    var failures = 0;

    // Makes text safe to show in HTML
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function evClass(ev) { return 'ev-' + String(ev).split(' ')[0]; }

    // Draws the cards, admin list and history table from the data
    function render(d) {
        document.getElementById('stOnline').textContent = d.stats.online;
        document.getElementById('stLogins').textContent = d.stats.logins;
        document.getElementById('stFailed').textContent = d.stats.failed;
        document.getElementById('stTotal').textContent  = d.stats.total;
        document.getElementById('alUpdated').textContent = d.server_time;

        document.getElementById('alAdmins').innerHTML = d.admins.map(function (a) {
            return '<div class="al-admin' + (a.online ? ' on' : '') + '">' +
                '<span class="al-ava">' + esc(a.name.charAt(0).toUpperCase()) + '</span>' +
                '<span><strong>' + esc(a.name) + '</strong>' +
                '<small class="al-state">' + (a.online ? 'Online &middot; active now' : 'Offline &middot; seen ' + esc(a.last_seen)) + '</small>' +
                '<small>Last login: ' + esc(a.last_login) + '</small>' +
                (a.session ? '<small class="al-session">' + (a.online ? 'Logged in for ' : 'Last session: ') + esc(a.session) + '</small>' : '') +
                '</span></div>';
        }).join('');

        var rows = d.logs.map(function (l) {
            var isNew = !firstRender && !seen[l.id];
            seen[l.id] = true;
            return '<tr' + (isNew ? ' class="is-new"' : '') + '>' +
                '<td class="al-time">' + esc(l.time) + '<small>' + esc(l.ago) + '</small></td>' +
                '<td>' + esc(l.admin) + '</td>' +
                '<td><span class="al-ev ' + evClass(l.event) + '">' + esc(l.event) + '</span></td>' +
                '<td>' + esc(l.details) + '</td>' +
                '<td>' + esc(l.device) + '</td>' +
                '<td>' + esc(l.ip) + '</td></tr>';
        });
        document.getElementById('alRows').innerHTML = rows.join('');
        document.getElementById('alEmpty').style.display = rows.length ? 'none' : 'block';
        document.getElementById('alCount').textContent = rows.length ? 'latest ' + rows.length : '';
        firstRender = false;
    }

    // Shows "Live" when updates work, or a warning when the connection is lost
    function setLive(ok) {
        var el = document.getElementById('alLive');
        el.classList.toggle('is-off', !ok);
        document.getElementById('alLiveText').textContent = ok ? 'Live' : 'Connection lost - retrying...';
    }

    // Asks admin_activity_feed.php for fresh data (skipped while the tab is hidden)
    function poll() {
        if (document.hidden) return;
        var url = 'admin_activity_feed.php?event=' + encodeURIComponent(document.getElementById('fEvent').value) +
                  '&admin=' + encodeURIComponent(document.getElementById('fAdmin').value) + '&_=' + Date.now();
        fetch(url, { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 403) { location.href = 'admin_login.php'; throw new Error('logged out'); }
                return r.json();
            })
            .then(function (d) { if (d && d.ok) { failures = 0; setLive(true); render(d); } })
            .catch(function () { failures++; if (failures >= 2) setLive(false); });
    }

    // Changing a filter updates the table immediately
    // Filters re-query immediately
    ['fEvent', 'fAdmin'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () { firstRender = true; poll(); });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

    // Draw now, then refresh on a timer
    render(state);
    setInterval(poll, POLL_MS);
})();
</script>

<!-- Page footer -->
<?php admin_footer(); ?>