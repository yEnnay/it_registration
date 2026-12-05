<?php
// Database configuration
$host = 'localhost';
$dbname = 'it107_registration';
$username = 'root';
$password = '';

try {
    $serverPdo = new PDO("mysql:host=$host", $username, $password);
    $serverPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Login lockout durations (in seconds)
if (!defined('LOCKOUT_DURATION')) {
    define('LOCKOUT_DURATION', 15); // after 3 consecutive failures
}
if (!defined('LOCKOUT_DURATION_LONG')) {
    define('LOCKOUT_DURATION_LONG', 30); // after 6 consecutive failures
}
if (!defined('LOCKOUT_DURATION_LONGER')) {
    define('LOCKOUT_DURATION_LONGER', 60); // after 9 consecutive failures
}

// Create tables if they don't exist
$createUsersTable = "
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_number VARCHAR(20) UNIQUE NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50),
    last_name VARCHAR(50) NOT NULL,
    name_extension VARCHAR(10),
    birthdate DATE NOT NULL,
    age INT NOT NULL,
    gender VARCHAR(20) NOT NULL,
    email VARCHAR(255) NOT NULL,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    purok_street VARCHAR(100) NOT NULL,
    barangay VARCHAR(50) NOT NULL,
    municipality_city VARCHAR(50) NOT NULL,
    province VARCHAR(50) NOT NULL,
    country VARCHAR(50) NOT NULL,
    zip_code VARCHAR(10) NOT NULL,
    role ENUM('super_admin', 'admin', 'user') NOT NULL DEFAULT 'user',
    account_status ENUM('pending', 'approved', 'blocked') NOT NULL DEFAULT 'pending',
    can_manage_accounts BOOLEAN NOT NULL DEFAULT FALSE,
    created_by INT NULL,
    setup_completed BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_users_email (email)
)";

$createAuthQuestionsTable = "
CREATE TABLE IF NOT EXISTS auth_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    question VARCHAR(255) NOT NULL,
    answer VARCHAR(255) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

$createLoginAttemptsTable = "
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    success BOOLEAN DEFAULT FALSE
)";

$createAccountOtpsTable = "
CREATE TABLE IF NOT EXISTS account_otps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

$createLoginLogsTable = "
CREATE TABLE IF NOT EXISTS login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    logout_at DATETIME NULL,
    ip_address VARCHAR(45) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

$createDeleteRequestsTable = "
CREATE TABLE IF NOT EXISTS delete_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    requested_by INT NOT NULL,
    reason TEXT NOT NULL,
    user_snapshot TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

// Archive of deleted accounts (kept after the user row is removed; no foreign key on purpose).
$createDeletedAccountsTable = "
CREATE TABLE IF NOT EXISTS deleted_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    id_number VARCHAR(20) NOT NULL DEFAULT '',
    first_name VARCHAR(50) NOT NULL DEFAULT '',
    last_name VARCHAR(50) NOT NULL DEFAULT '',
    username VARCHAR(50) NOT NULL DEFAULT '',
    role VARCHAR(20) NOT NULL DEFAULT '',
    reason TEXT NOT NULL,
    deleted_by INT NULL,
    deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

try {
    $pdo->exec($createUsersTable);
    $pdo->exec($createAuthQuestionsTable);
    $pdo->exec($createLoginAttemptsTable);
    $pdo->exec($createAccountOtpsTable);
    // Activity logs: what administrators do in the system. The actor's details are copied
    // into the row so the log stays readable even if that account is deleted later.
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        actor_id INT NULL,
        actor_id_number VARCHAR(20) NOT NULL DEFAULT '',
        actor_first_name VARCHAR(100) NOT NULL DEFAULT '',
        actor_last_name VARCHAR(100) NOT NULL DEFAULT '',
        actor_username VARCHAR(100) NOT NULL DEFAULT '',
        actor_role VARCHAR(20) NOT NULL DEFAULT '',
        module VARCHAR(60) NOT NULL,
        action_label VARCHAR(60) NOT NULL,
        details VARCHAR(255) NOT NULL DEFAULT '',
        ip_address VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activity_created (created_at),
        INDEX idx_activity_actor (actor_id)
    )");
    $pdo->exec($createLoginLogsTable);
    $pdo->exec($createDeleteRequestsTable);
    $pdo->exec($createDeletedAccountsTable);
    foreach ([
        "ALTER TABLE users ADD COLUMN gender VARCHAR(20) NOT NULL DEFAULT '' AFTER age",
        "ALTER TABLE users ADD COLUMN email VARCHAR(255) NOT NULL DEFAULT '' AFTER gender",
        "ALTER TABLE users ADD UNIQUE KEY unique_users_email (email)",
        "ALTER TABLE users ADD COLUMN role ENUM('super_admin', 'admin', 'user') NOT NULL DEFAULT 'user' AFTER zip_code",
        "ALTER TABLE users ADD COLUMN account_status ENUM('pending', 'approved', 'blocked') NOT NULL DEFAULT 'pending' AFTER role",
        "ALTER TABLE users ADD COLUMN can_manage_accounts BOOLEAN NOT NULL DEFAULT FALSE AFTER account_status",
        "ALTER TABLE users ADD COLUMN created_by INT NULL AFTER can_manage_accounts",
        "ALTER TABLE users ADD COLUMN setup_completed BOOLEAN NOT NULL DEFAULT TRUE AFTER created_by",
        "ALTER TABLE delete_requests ADD COLUMN rejection_seen_at DATETIME NULL AFTER reviewed_at",
        "ALTER TABLE login_logs ADD COLUMN user_agent VARCHAR(255) NULL AFTER ip_address",
        "ALTER TABLE login_attempts ADD COLUMN user_agent VARCHAR(255) NULL AFTER ip_address",
        "ALTER TABLE users ADD COLUMN admin_privileges TEXT NULL AFTER can_manage_accounts"
    ] as $migration) {
        try { $pdo->exec($migration); } catch (PDOException $e) { }
    }
    // Allow the "rejected" registration status (only altered once, when it is missing).
    try {
        $statusType = (string) $pdo->query("SHOW COLUMNS FROM users LIKE 'account_status'")->fetchColumn(1);
        if ($statusType !== '' && strpos($statusType, "'rejected'") === false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN account_status ENUM('pending', 'approved', 'blocked', 'rejected') NOT NULL DEFAULT 'pending'");
        }
    } catch (PDOException $e) { }
    $pdo->exec("UPDATE users SET can_manage_accounts = (role <> 'user')");
} catch(PDOException $e) {
    die("Table creation failed: " . $e->getMessage());
}

// Session configuration
session_start();

// Fill in the browser info for the current login session if it wasn't recorded yet
// (sessions that started before the Browser / OS column existed).
if (!empty($_SESSION['login_log_id']) && !empty($_SESSION['user_id']) && !empty($_SERVER['HTTP_USER_AGENT'])) {
    try {
        $pdo->prepare('UPDATE login_logs SET user_agent = ? WHERE id = ? AND user_id = ? AND user_agent IS NULL')
            ->execute([substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255), (int) $_SESSION['login_log_id'], (int) $_SESSION['user_id']]);
    } catch (PDOException $e) {
        // ignore: logging must never block the page
    }
}

// Next auto-increment ID number in the format YEAR-#### (e.g. 2026-0001, 2026-0002, ...).
// The sequence restarts each year and never reuses numbers of deleted accounts.
function generateIdNumber(PDO $pdo, ?int $year = null): string {
    $year = $year ?? (int) date('Y');
    $prefix = sprintf('%04d-', $year);
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING(id_number, 6) AS UNSIGNED)), 0) FROM %s WHERE id_number LIKE ?";
    $highest = 0;
    foreach (['users', 'deleted_accounts'] as $table) {
        $stmt = $pdo->prepare(sprintf($sql, $table));
        $stmt->execute([$prefix . '%']);
        $highest = max($highest, (int) $stmt->fetchColumn());
    }
    return $prefix . sprintf('%04d', $highest + 1);
}

// Sidebar notification counts for administrators / super administrators
// (used by php/header.php on page load and by php/nav_counts.php for live updates).
function computeNavCounts(PDO $pdo, $currentUser): array {
    if (!$currentUser || !hasRole($currentUser, ['super_admin', 'admin'])) {
        return [];
    }
    $isSuperAdmin = hasRole($currentUser, ['super_admin']);
    $setupRoles = $isSuperAdmin ? '"admin", "super_admin"' : '"admin"';
    $setupCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ($setupRoles) AND setup_completed = 0")->fetchColumn();
    $pendingRegistrations = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "user" AND account_status = "pending"')->fetchColumn();
    $blockedUsers = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "user" AND account_status = "blocked"')->fetchColumn();
    $rejectedDeleteRequests = 0;
    if (!$isSuperAdmin) {
        $rejectedStmt = $pdo->prepare('SELECT COUNT(*) FROM delete_requests WHERE status = "rejected" AND requested_by = ?');
        $rejectedStmt->execute([(int) $currentUser['id']]);
        $rejectedDeleteRequests = (int) $rejectedStmt->fetchColumn();
    }
    $visibleLogs = $isSuperAdmin
        ? $pdo->query('SELECT COUNT(*) FROM login_logs')->fetchColumn()
        : $pdo->query('SELECT COUNT(*) FROM login_logs l JOIN users u ON u.id = l.user_id WHERE u.role IN ("admin", "user")')->fetchColumn();
    $requestFilter = $isSuperAdmin ? '' : ' AND requested_by = ' . (int) $currentUser['id'];
    $pendingDeleteRequests = $pdo->query('SELECT COUNT(*) FROM delete_requests WHERE status = "pending"' . $requestFilter)->fetchColumn();
    return [
        'administrator-management' => (int) $setupCount,
        'registration-management' => (int) $pendingRegistrations,
        'user-management' => (int) $blockedUsers + $rejectedDeleteRequests,
        'logs-management' => (int) $visibleLogs,
        'delete-request' => (int) $pendingDeleteRequests,
    ];
}

// Extra privileges a super administrator can give an administrator (Privilege Management > Role & Privileges).
const PRIVILEGE_CREATE_ACCOUNTS = 'Create accounts';
const PRIVILEGE_DELETE_DIRECTLY = 'Delete accounts directly (no super admin approval)';
const PRIVILEGE_BLOCK_ALL_ROLES = 'Block/Unblock all account roles';

// True when the account may use that privilege: super administrators always can,
// administrators only when it was ticked for them.
function accountHasPrivilege(?array $account, string $privilege): bool {
    if (!$account) {
        return false;
    }
    if (($account['role'] ?? '') === 'super_admin') {
        return true;
    }
    if (($account['role'] ?? '') !== 'admin') {
        return false;
    }
    $saved = json_decode((string) ($account['admin_privileges'] ?? ''), true);
    return is_array($saved) && in_array($privilege, $saved, true);
}

// Record one activity (shown under Logs > Activity Logs). Never blocks the action itself.
function logActivity(PDO $pdo, ?array $actor, string $module, string $action, string $details): void {
    try {
        $pdo->prepare('INSERT INTO activity_logs (actor_id, actor_id_number, actor_first_name, actor_last_name, actor_username, actor_role, module, action_label, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                isset($actor['id']) ? (int) $actor['id'] : null,
                (string) ($actor['id_number'] ?? ''),
                (string) ($actor['first_name'] ?? ''),
                (string) ($actor['last_name'] ?? ''),
                (string) ($actor['username'] ?? ''),
                (string) ($actor['role'] ?? ''),
                mb_substr($module, 0, 60),
                mb_substr($action, 0, 60),
                mb_substr($details, 0, 255),
                $_SERVER['REMOTE_ADDR'] ?? null,
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            ]);
    } catch (Throwable $e) {
        // logging must never break the page
    }
}

// Save a copy of an account in the deleted_accounts archive (call right before deleting it).
function archiveDeletedAccount(PDO $pdo, int $userId, string $reason, ?int $deletedBy): void {
    $stmt = $pdo->prepare('SELECT id_number, first_name, last_name, username, role FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        return;
    }
    $pdo->prepare('INSERT INTO deleted_accounts (user_id, id_number, first_name, last_name, username, role, reason, deleted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            $userId,
            (string) $account['id_number'],
            (string) $account['first_name'],
            (string) $account['last_name'],
            (string) $account['username'],
            (string) $account['role'],
            $reason !== '' ? $reason : 'Deleted by super administrator',
            $deletedBy,
        ]);
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Function to get current user data
function getCurrentUser($pdo) {
    if (!isLoggedIn()) {
        return null;
    }
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function hasRole($user, $roles) {
    return $user && in_array($user['role'] ?? 'user', (array) $roles, true);
}

// Function to log login attempt
function logLoginAttempt($pdo, $username, $ip, $success = false) {
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $stmt = $pdo->prepare("INSERT INTO login_attempts (username, ip_address, user_agent, success) VALUES (?, ?, ?, ?)");
    $stmt->execute([$username, $ip, $userAgent, $success]);
}

function createLoginLog($pdo, $userId, $ip) {
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $stmt = $pdo->prepare('INSERT INTO login_logs (user_id, ip_address, user_agent) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $ip, $userAgent]);
    return (int) $pdo->lastInsertId();
}

function closeLoginLog($pdo, $userId) {
    $stmt = $pdo->prepare('UPDATE login_logs SET logout_at = NOW() WHERE user_id = ? AND logout_at IS NULL');
    $stmt->execute([$userId]);
}
// Function to check if user is locked out (lockout triggers only when there are
// 3 or more failed attempts within the recent window)
function isUserLockedOut($pdo, $username, $ip) {
    // Count failed attempts in the last hour (matches login.php logic)
    $stmt = $pdo->prepare("\n        SELECT COUNT(*) as count \n        FROM login_attempts \n        WHERE username = ? AND ip_address = ? AND success = 0 \n        AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)\n    ");
    $stmt->execute([$username, $ip]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    // Lockout only applies when there are 3 or more recent failed attempts
    return isset($result['count']) && $result['count'] >= 3;
}

// Function to get lockout time remaining (computed from the 3rd or 6th failed attempt)
function getLockoutTimeRemaining($pdo, $username, $ip) {
    // Count recent failed attempts within the last hour
    $stmt = $pdo->prepare("\n        SELECT COUNT(*) as count \n        FROM login_attempts \n        WHERE username = ? AND ip_address = ? AND success = 0 \n        AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)\n    ");
    $stmt->execute([$username, $ip]);
    $countRes = $stmt->fetch(PDO::FETCH_ASSOC);
    $count = $countRes['count'] ?? 0;

    if ($count < 3) return 0;

    // Determine which lockout applies:
    // - 3..5 failed attempts: short (start at 3rd most recent)
    // - 6..8 failed attempts: long (start at 6th most recent)
    // - 9+ failed attempts: longer (start at 9th most recent)
    if ($count >= 9) {
        $duration = LOCKOUT_DURATION_LONGER;
        $index = 8; // 9th most recent (zero-based)
    } elseif ($count >= 6) {
        $duration = LOCKOUT_DURATION_LONG;
        $index = 5; // 6th most recent
    } else {
        $duration = LOCKOUT_DURATION;
        $index = 2; // 3rd most recent
    }

    $stmt = $pdo->prepare("\n        SELECT attempt_time \n        FROM login_attempts \n        WHERE username = ? AND ip_address = ? AND success = 0 \n        AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)\n        ORDER BY attempt_time DESC \n        LIMIT " . $index . ",1\n    ");
    $stmt->execute([$username, $ip]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$result || empty($result['attempt_time'])) return 0;

    $startTime = strtotime($result['attempt_time']);
    $elapsed = time() - $startTime;
    $remaining = $duration - $elapsed;

    return $remaining > 0 ? (int)$remaining : 0;
}
?>