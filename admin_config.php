<?php
/* ADMIN ACCOUNTS */
/*    Starter admin list: [full name, email, hashed password]. Only used to fill the database the first time. */
/*
 * ADMIN ACCOUNTS
 * The list below only SEEDS the database the very first time (starter accounts).
 * After that the database is the source of truth: the super admin creates,
 * suspends and deletes admin accounts from the "Admin Accounts" page, and
 * changes made there are never overwritten by this file.
 * Passwords are stored as hashes (not readable).
 */
const ADMIN_ACCOUNTS = [
    ["Russel Hirang", "russelhirang@admin.com", '$2y$12$56c2NXm0Q3l5YDKWWuXL5uijFf.n7HmtJoU33FCDGACUrHPVNae3K'],
    ["Hanny Talan", "hannytalan@admin.com", '$2y$12$F/JRv5ja1TZcu04kJznYNe8gtrG47jWFJlPNqXDiKB02u7yoSSKjK'],
    ["Dave Villapando", "davevillapando@admin.com", '$2y$12$DkSLZftXxLVut8dbo.gPAeeH344.a135HH9L11kWh91kU4tARgOKO'],
    ["Steven Villanueva", "stevenvillanueva@admin.com", '$2y$12$5ssskmBEN2VdZ2ghkHADuePgSYSeyrqIEpvrk063KWXc2RbORTtLK'],
    ["Riell Mendoza", "riellmendoza@admin.com", '$2y$12$W08bJKoSJbkzAoiqsq0zq.FofPLGIyFqLqzxuqXZCcQIIqqBQVj4a'],
    ["Renz Sandoval", "renzsandoval@admin.com", '$2y$12$byj2h9VXuMtikfHPVe8qlegM8dCgyRepLQRdxNGBEPoLockvr9yKi'],
];

// Setup function: creates the admins table, adds the "suspended" column if missing, and adds the starter accounts once
// Creates the admins table, adds the "suspended" column if missing, and seeds the starter accounts once
function setup_admins(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    // Create the admins table
    $conn->query(
        "CREATE TABLE IF NOT EXISTS admins (
            admin_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fullname VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            suspended TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Older databases may not have the suspended column yet: add it
    // Older databases do not have the suspended column yet
    $col = $conn->query("SHOW COLUMNS FROM admins LIKE 'suspended'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE admins ADD COLUMN suspended TINYINT(1) NOT NULL DEFAULT 0");
    }

    // Small table that remembers one-time actions (e.g. "admins already seeded")
    $conn->query(
        "CREATE TABLE IF NOT EXISTS app_flags (
            flag_name VARCHAR(60) NOT NULL PRIMARY KEY
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Add the starter admins only once, so deleted accounts never come back
    // Seed the starter admins only once, so deleted accounts never come back
    $seeded = $conn->query("SELECT 1 FROM app_flags WHERE flag_name = 'admins_seeded'");
    if ($seeded && $seeded->num_rows === 0) {
        $stmt = $conn->prepare("INSERT IGNORE INTO admins (fullname, email, password) VALUES (?, ?, ?)");
        foreach (ADMIN_ACCOUNTS as [$name, $email, $hash]) {
            $stmt->bind_param("sss", $name, $email, $hash);
            $stmt->execute();
        }
        $conn->query("INSERT IGNORE INTO app_flags (flag_name) VALUES ('admins_seeded')");
    }
}

/* SUPER ADMIN ACCOUNTS */
/*    Hidden login page and account for the super admin */
/*
 * SUPER ADMIN ACCOUNTS
 * The super admin signs in ONLY through the hidden page named below.
 * That page is not linked anywhere on the website - it can only be opened
 * by typing its address. Regular admins and guests can not use it, and the
 * super admin can not use the normal admin login (separate table).
 * Once signed in, the super admin sees every admin page, plus the pages only the super admin may open
 * (Admin Accounts and Activity Logs), and can create, suspend and delete admin accounts.
 *
 * To change the password, make a new hash (e.g. with PHP:
 *   php -r "echo password_hash('NewPassword', PASSWORD_DEFAULT);"
 * ) and paste it below. To move the hidden page, rename the file and
 * change SUPERADMIN_LOGIN_URL to the new file name.
 */
// File name of the hidden super admin login page
const SUPERADMIN_LOGIN_URL = 'super-admin-login.php';

// Super admin account: [full name, email, hashed password]
const SUPERADMIN_ACCOUNTS = [
    ["Super Admin", "francisanciado@superadmin.com", '$2y$12$VtYOiw0tGwWZDIG1n9Ewt.pJSVyzpsuI3A4GCD0pOa9QlBuylcPUC'],
];

// Setup function: creates the super_admins and login-attempts tables and keeps them in sync with the list above
// Creates the super_admins table (kept apart from admins) and syncs it with SUPERADMIN_ACCOUNTS
function setup_super_admins(mysqli $conn): void
{
    // Table for super admin accounts
    $conn->query(
        "CREATE TABLE IF NOT EXISTS super_admins (
            super_admin_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fullname VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    // Table that records failed login attempts (for the lockout)
    $conn->query(
        "CREATE TABLE IF NOT EXISTS super_admin_attempts (
            attempt_id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_ip_time (ip_address, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Insert/update the super admin accounts from the list
    $stmt = $conn->prepare(
        "INSERT INTO super_admins (fullname, email, password) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE fullname = VALUES(fullname), password = VALUES(password)"
    );
    $emails = [];
    foreach (SUPERADMIN_ACCOUNTS as [$name, $email, $hash]) {
        $stmt->bind_param("sss", $name, $email, $hash);
        $stmt->execute();
        $emails[] = $conn->real_escape_string($email);
    }
    // Remove any super admin that is no longer in the list
    $list = "'" . implode("','", $emails) . "'";
    $conn->query("DELETE FROM super_admins WHERE email NOT IN ($list)");
}