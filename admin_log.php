<?php
/* =========================================================
   Admin activity log helpers
   - admin_activity_logs : one row per event (Login, Logout, Failed login, Reservation)
   - admin_presence      : who is logged in right now (updated while a page is open)
   Both tables are created automatically.
   ========================================================= */

// All admin times are shown in Philippine time
// All admin times are shown in Philippine time
date_default_timezone_set('Asia/Manila');

// After this many seconds without activity an admin is shown as offline
const ADMIN_ONLINE_SECONDS = 90;   // no sign of life for this long = shown as offline
// Types of events that can be recorded in the log
const ADMIN_LOG_EVENTS = ['Login', 'Logout', 'Failed login', 'Reservation', 'Maintenance', 'Account'];

// Creates the two log tables (activity events and who is online) once per request
function admin_log_setup(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS admin_activity_logs (
            log_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            admin_id INT(11) DEFAULT NULL,
            admin_name VARCHAR(120) NOT NULL,
            event VARCHAR(40) NOT NULL,
            details VARCHAR(255) NOT NULL DEFAULT '',
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            device VARCHAR(80) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            INDEX idx_created (created_at),
            INDEX idx_admin (admin_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS admin_presence (
            admin_id INT(11) NOT NULL PRIMARY KEY,
            logged_in TINYINT(1) NOT NULL DEFAULT 0,
            last_seen DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

// The visitor's IP address ("localhost" for local testing)
function admin_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return ($ip === '::1' || $ip === '127.0.0.1') ? 'localhost' : $ip;
}

// Works out a short device description (browser + operating system) from the browser info
function admin_device(): string
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if ($ua === '') return 'Unknown';

    // Detect the browser
    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false)                                  $browser = 'Edge';
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) $browser = 'Opera';
    elseif (stripos($ua, 'Firefox/') !== false)                          $browser = 'Firefox';
    elseif (stripos($ua, 'Chrome/') !== false)                           $browser = 'Chrome';
    elseif (stripos($ua, 'Safari/') !== false)                           $browser = 'Safari';

    // Detect the operating system
    $os = 'Unknown OS';
    if (stripos($ua, 'Windows') !== false)                               $os = 'Windows';
    elseif (stripos($ua, 'Android') !== false)                           $os = 'Android';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
    elseif (stripos($ua, 'Mac OS') !== false)                            $os = 'macOS';
    elseif (stripos($ua, 'Linux') !== false)                             $os = 'Linux';

    return "$browser on $os";
}

// Writes one line to the activity log
function admin_log(mysqli $conn, ?int $adminId, string $name, string $event, string $details = ''): void
{
    admin_log_setup($conn);

    // Current time, IP, device and shortened text
    $now = date('Y-m-d H:i:s');
    $ip  = admin_ip();
    $dev = admin_device();
    $name    = mb_substr($name, 0, 120);
    $details = mb_substr($details, 0, 255);

    // Save the log entry
    $stmt = $conn->prepare(
        "INSERT INTO admin_activity_logs (admin_id, admin_name, event, details, ip_address, device, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("issssss", $adminId, $name, $event, $details, $ip, $dev, $now);
    $stmt->execute();
}

// Marks an admin as online (loggedIn = true) or offline, and refreshes "last seen"
function admin_presence(mysqli $conn, int $adminId, bool $loggedIn = true): void
{
    admin_log_setup($conn);

    // Save the online/offline status and the time last seen
    $now = date('Y-m-d H:i:s');
    $li  = $loggedIn ? 1 : 0;
    $stmt = $conn->prepare(
        "INSERT INTO admin_presence (admin_id, logged_in, last_seen) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE logged_in = VALUES(logged_in), last_seen = VALUES(last_seen)"
    );
    $stmt->bind_param("iis", $adminId, $li, $now);
    $stmt->execute();
}

// Turns a number of seconds into "2 hr 5 min"
function admin_duration(int $seconds): string
{
    if ($seconds < 60) return 'less than 1 min';
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($d) $parts[] = $d . ' day' . ($d > 1 ? 's' : '');
    if ($h) $parts[] = $h . ' hr';
    if ($m) $parts[] = $m . ' min';
    return implode(' ', $parts);
}

// Turns a time into text like "5 min ago"
function admin_ago(?string $datetime): string
{
    if (!$datetime) return 'never';
    $diff = time() - strtotime($datetime);
    if ($diff < 5)      return 'just now';
    if ($diff < 60)     return $diff . ' sec ago';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' hr ago';
    return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
}

// Everything the Activity Logs page needs (used for the first page load and the live updates)
function admin_activity_data(mysqli $conn, string $event = '', int $adminId = 0, int $limit = 100): array
{
    admin_log_setup($conn);

    // Start of today and the time before which an admin counts as offline
    $today  = date('Y-m-d 00:00:00');
    $cutoff = date('Y-m-d H:i:s', time() - ADMIN_ONLINE_SECONDS);

    // Admins + whether they are online right now
    // Admins + whether they are online right now
    $admins = [];
    $sql = "SELECT a.admin_id, a.fullname, a.email, p.logged_in, p.last_seen,
                   (SELECT MAX(l.created_at) FROM admin_activity_logs l
                     WHERE l.admin_id = a.admin_id AND l.event = 'Login') AS last_login,
                   (SELECT MAX(o.created_at) FROM admin_activity_logs o
                     WHERE o.admin_id = a.admin_id AND o.event = 'Logout') AS last_logout
            FROM admins a
            LEFT JOIN admin_presence p ON p.admin_id = a.admin_id
            ORDER BY a.fullname";
    $res = $conn->query($sql);
    $online = 0;
    while ($a = $res->fetch_assoc()) {
        $isOn = (int) $a['logged_in'] === 1 && $a['last_seen'] && $a['last_seen'] >= $cutoff;
        if ($isOn) $online++;
        // How long the current session (or the last one) lasted
        // How long the current session (or the last one) lasted
        $session = '';
        if ($a['last_login']) {
            $start = strtotime($a['last_login']);
            if ($isOn) {
                $end = time();
            } elseif ($a['last_logout'] && $a['last_logout'] >= $a['last_login']) {
                $end = strtotime($a['last_logout']);
            } else {
                // Closed the browser without logging out: count up to the last sign of life
                $end = $a['last_seen'] ? strtotime($a['last_seen']) : $start;
            }
            $session = admin_duration(max(0, $end - $start));
        }

        // Information about each admin for the page
        $admins[] = [
            'session'    => $session,
            'id'         => (int) $a['admin_id'],
            'name'       => $a['fullname'],
            'email'      => $a['email'],
            'online'     => $isOn,
            'last_login' => $a['last_login'] ? date('M j, g:i A', strtotime($a['last_login'])) : 'never',
            'last_seen'  => $isOn ? 'active now' : admin_ago($a['last_seen']),
        ];
    }

    // Counters: logins and failed logins today, and total log entries
    // Counters
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(event = 'Login'), 0) AS logins,
                COALESCE(SUM(event = 'Failed login'), 0) AS failed
         FROM admin_activity_logs WHERE created_at >= ?"
    );
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc();
    $total = (int) $conn->query("SELECT COUNT(*) AS c FROM admin_activity_logs")->fetch_assoc()['c'];

    // Log rows (newest first), optionally filtered by event type or admin
    // Log rows (newest first)
    $where = [];
    $types = '';
    $params = [];
    if ($event !== '' && in_array($event, ADMIN_LOG_EVENTS, true)) {
        $where[] = "event = ?";
        $types .= 's'; $params[] = $event;
    }
    if ($adminId > 0) {
        $where[] = "admin_id = ?";
        $types .= 'i'; $params[] = $adminId;
    }
    $sql = "SELECT log_id, admin_name, event, details, ip_address, device, created_at,
                   (SELECT MAX(s.created_at) FROM admin_activity_logs s
                     WHERE s.admin_id = l.admin_id AND s.event = 'Login' AND s.log_id < l.log_id) AS session_start
            FROM admin_activity_logs l"
         . ($where ? " WHERE " . implode(" AND ", $where) : "")
         . " ORDER BY log_id DESC LIMIT " . (int) $limit;
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $q = $stmt->get_result();

    // Convert each log row into display text (logout rows also show how long the admin was logged in)
    $logs = [];
    while ($r = $q->fetch_assoc()) {
        $ts = strtotime($r['created_at']);
        $details = $r['details'];
        if ($r['event'] === 'Logout' && $r['session_start']) {
            $details .= ' (logged in for ' . admin_duration(max(0, $ts - strtotime($r['session_start']))) . ')';
        }
        $logs[] = [
            'id'      => (int) $r['log_id'],
            'time'    => date('M j, Y  g:i:s A', $ts),
            'ago'     => admin_ago($r['created_at']),
            'admin'   => $r['admin_name'],
            'event'   => $r['event'],
            'details' => $details,
            'ip'      => $r['ip_address'],
            'device'  => $r['device'],
        ];
    }

    // Everything the page needs, returned as one array
    return [
        'server_time' => date('g:i:s A'),
        'stats'  => ['online' => $online, 'admins' => count($admins), 'logins' => (int) $c['logins'],
                     'failed' => (int) $c['failed'], 'total' => $total],
        'admins' => $admins,
        'logs'   => $logs,
    ];
}