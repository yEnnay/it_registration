<?php
require_once 'config.php';
$currentUser = getCurrentUser($pdo);
$currentPage = basename($_SERVER['PHP_SELF']);

// A signed-in account that gets blocked (or deleted) is signed out right away.
if (isLoggedIn() && (!$currentUser || ($currentUser['account_status'] ?? '') === 'blocked')) {
    if ($currentUser) {
        closeLoginLog($pdo, (int) $currentUser['id']);
    }
    $_SESSION = [];
    session_destroy();
    header('Location: login.php' . ($currentUser ? '?blocked=1' : ''));
    exit;
}

$__navCounts = computeNavCounts($pdo, $currentUser);
$__navBadge = static function ($target) use ($__navCounts) {
    $count = $__navCounts[$target] ?? 0;
    return $count > 0 ? '<span class="nav-badge" data-notification-count="' . $count . '" aria-label="' . $count . ' notification' . ($count === 1 ? '' : 's') . '">' . $count . '</span>' : '';
};

if ($currentUser
    && in_array($currentUser['role'] ?? 'user', ['admin', 'super_admin'], true)
    && !(bool) ($currentUser['setup_completed'] ?? true)
    && $currentPage !== 'complete_account_setup.php'
    && $currentPage !== 'logout.php') {
    header('Location: complete_account_setup.php');
    exit;
}

// Compute remaining lockout time (shared for header rendering)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$__lockoutRemaining = 0;
if (isset($_SESSION['lockout_start'])) {
    $elapsed = time() - (int)$_SESSION['lockout_start'];
    $sessionDuration = isset($_SESSION['lockout_duration'])
        ? (int)$_SESSION['lockout_duration']
        : (defined('LOCKOUT_DURATION') ? LOCKOUT_DURATION : 0);
    $__lockoutRemaining = max(0, $sessionDuration - $elapsed);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BookSellers</title>
    <script>
    // Opened inside the Home page side panel: hide the page header/footer (see site_chrome.css).
    try { if (window.self !== window.top) document.documentElement.classList.add('is-embedded'); } catch (e) { document.documentElement.classList.add('is-embedded'); }
    </script>
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/footer.css">
    <?php if ($currentPage == 'login.php'): ?>
        <link rel="stylesheet" href="css/login.css?v=<?php echo filemtime(__DIR__ . '/../css/login.css'); ?>">
    <?php elseif ($currentPage == 'register.php'): ?>
        <link rel="stylesheet" href="css/register.css?v=<?php echo filemtime(__DIR__ . '/../css/register.css'); ?>">
    <?php elseif ($currentPage == 'index.php'): ?>
        <link rel="stylesheet" href="css/index.css?v=<?php echo filemtime(__DIR__ . '/../css/index.css'); ?>">
    <?php elseif ($currentPage == 'forgot_password.php'): ?>
        <link rel="stylesheet" href="css/forgot_password.css?v=<?php echo filemtime(__DIR__ . '/../css/forgot_password.css'); ?>">
        <link rel="stylesheet" href="css/login.css?v=<?php echo filemtime(__DIR__ . '/../css/login.css'); ?>">
        <link rel="stylesheet" href="css/site_chrome.css?v=<?php echo filemtime(__DIR__ . '/../css/site_chrome.css'); ?>">
        <link rel="stylesheet" href="css/reset_flow.css?v=<?php echo filemtime(__DIR__ . '/../css/reset_flow.css'); ?>">
    <?php elseif ($currentPage == 'change_password.php'): ?>
        <link rel="stylesheet" href="css/change_password.css?v=<?php echo filemtime(__DIR__ . '/../css/change_password.css'); ?>">
        <link rel="stylesheet" href="css/login.css?v=<?php echo filemtime(__DIR__ . '/../css/login.css'); ?>">
        <link rel="stylesheet" href="css/site_chrome.css?v=<?php echo filemtime(__DIR__ . '/../css/site_chrome.css'); ?>">
        <link rel="stylesheet" href="css/reset_flow.css?v=<?php echo filemtime(__DIR__ . '/../css/reset_flow.css'); ?>">
    <?php elseif ($currentPage == 'complete_account_setup.php'): ?>
        <link rel="stylesheet" href="css/complete_account_setup.css?v=<?php echo filemtime(__DIR__ . '/../css/complete_account_setup.css'); ?>">
    <?php elseif ($currentPage == 'setup_database.php'): ?>
        <link rel="stylesheet" href="css/setup_database.css">
    <?php elseif ($currentPage == 'set_security_questions.php'): ?>
        <link rel="stylesheet" href="css/login.css?v=<?php echo filemtime(__DIR__ . '/../css/login.css'); ?>">
    <?php elseif ($currentPage == 'admin.php' || $currentPage == 'logs.php'): ?>
        <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . '/../css/admin.css'); ?>">
        <?php if ($currentPage == 'logs.php' && hasRole($currentUser, ['user'])): ?><link rel="stylesheet" href="css/index.css?v=<?php echo filemtime(__DIR__ . '/../css/index.css'); ?>"><?php endif; ?>
        <script src="js/admin.js?v=<?php echo filemtime(__DIR__ . '/../js/admin.js'); ?>" defer></script>
    <?php endif; ?>
    <?php if ($currentPage == 'login.php' || $currentPage == 'register.php'): ?>
        <link rel="stylesheet" href="css/site_chrome.css?v=<?php echo filemtime(__DIR__ . '/../css/site_chrome.css'); ?>">
    <?php endif; ?>
    <?php if (in_array($currentPage, ['admin.php', 'index.php'], true) && $currentUser): ?>
        <link rel="stylesheet" href="css/action_menu.css?v=<?php echo filemtime(__DIR__ . '/../css/action_menu.css'); ?>">
        <script src="js/action_menu.js?v=<?php echo filemtime(__DIR__ . '/../js/action_menu.js'); ?>" defer></script>
    <?php endif; ?>
    <link rel="stylesheet" href="css/form_validation.css?v=<?php echo filemtime(__DIR__ . '/../css/form_validation.css'); ?>">
    <script src="js/form_validation.js?v=<?php echo filemtime(__DIR__ . '/../js/form_validation.js'); ?>" defer></script>
    <link rel="stylesheet" href="css/password_toggle.css">
    <script src="js/password_toggle.js" defer></script>
</head>
<body>
    <header class="main-header<?php echo $currentPage === 'admin.php' && hasRole($currentUser, ['super_admin', 'admin']) ? ' admin-header' : (in_array($currentPage, ['index.php', 'logs.php'], true) && hasRole($currentUser, ['user']) ? ' user-header' : ''); ?>">
    <div class="header-container">
        <div class="logo">
            <img src="images/logoyen.png" alt="IT107 Logo">
            <h1>BookSellers</h1>
        </div>
        <?php if ($currentPage !== 'complete_account_setup.php'): ?>
        <nav class="nav-menu" data-notification-user="<?php echo (int) ($currentUser['id'] ?? 0); ?>">
            <ul>
                <?php if (hasRole($currentUser, ['super_admin', 'admin'])): ?>
                    <li><a data-management-target="dashboard" href="admin.php#dashboard">Dashboard</a></li>
                <?php endif; ?>
                <?php if (hasRole($currentUser, ['super_admin'])): ?>
                    <li><a data-management-target="administrator-management" href="admin.php#administrator-management">Administrator Management<?php echo $__navBadge('administrator-management'); ?></a></li>
                    <li><a data-management-target="privilege-management" href="admin.php#privilege-management">Privilege Management</a></li>
                    <li><a data-management-target="registration-management" href="admin.php#registration-management">Registration Management<?php echo $__navBadge('registration-management'); ?></a></li>
                    <li><a data-management-target="user-management" href="admin.php#user-management">User Management<?php echo $__navBadge('user-management'); ?></a></li>
                    <li><a data-management-target="logs-management" href="admin.php#logs-management">Logs<?php echo $__navBadge('logs-management'); ?></a></li>
                    <li><a data-management-target="delete-request" href="admin.php#delete-request">Delete Request<?php echo $__navBadge('delete-request'); ?></a></li>
                <?php elseif (hasRole($currentUser, ['admin'])): ?>
                    <?php if (accountHasPrivilege($currentUser, PRIVILEGE_CREATE_ACCOUNTS) || accountHasPrivilege($currentUser, PRIVILEGE_BLOCK_ALL_ROLES)): ?>
                    <li><a data-management-target="administrator-management" href="admin.php#administrator-management">Administrator Management</a></li>
                    <?php endif; ?>
                    <li><a data-management-target="registration-management" href="admin.php#registration-management">Registration Management<?php echo $__navBadge('registration-management'); ?></a></li>
                    <li><a data-management-target="user-management" href="admin.php#user-management">User Management<?php echo $__navBadge('user-management'); ?></a></li>
                    <li><a data-management-target="logs-management" href="admin.php#logs-management">Logs<?php echo $__navBadge('logs-management'); ?></a></li>
                <?php else: ?>
                    <li><a href="index.php">Home</a></li>
                <?php endif; ?>
                <?php if ($currentPage == 'login.php'): ?>
                    <li>
                        <?php if ($__lockoutRemaining > 0): ?>
                            <a id="navRegister" aria-disabled="true" tabindex="-1" style="pointer-events:none; opacity:0.5; cursor:not-allowed;" onclick="return false;">Register</a>
                        <?php else: ?>
                            <a id="navRegister" href="register.php">Register</a>
                        <?php endif; ?>
                    </li>
                <?php elseif ($currentPage == 'register.php'): ?>
                    <li><a href="login.php">Log-in</a></li>
                <?php elseif (isLoggedIn()): ?>
                    <li class="logout-link">
                        <?php if ($currentUser && hasRole($currentUser, ['super_admin', 'admin'])):
                            $__accountName = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')) ?: ($currentUser['username'] ?? '');
                            $__accountRole = ['super_admin' => 'Super Administrator', 'admin' => 'Administrator', 'user' => 'User'][$currentUser['role']] ?? ucfirst((string) $currentUser['role']); ?>
                            <div class="sidebar-account" title="Signed in as <?php echo htmlspecialchars($currentUser['username'] ?? ''); ?>">
                                <span class="sidebar-account-avatar"><?php echo htmlspecialchars(strtoupper(substr($__accountName, 0, 1))); ?></span>
                                <span class="sidebar-account-text">
                                    <span class="sidebar-account-name"><?php echo htmlspecialchars($__accountName); ?></span>
                                    <span class="sidebar-account-role"><?php echo htmlspecialchars($__accountRole); ?></span>
                                </span>
                            </div>
                        <?php endif; ?>
                        <a href="logout.php" onclick="return confirmLogout();">Sign out</a>
                    </li>
                <?php else: ?>
                    <li>
                        <?php if ($__lockoutRemaining > 0): ?>
                            <a aria-disabled="true" tabindex="-1" style="pointer-events:none; opacity:0.5; cursor:not-allowed;" onclick="return false;">Register</a>
                        <?php else: ?>
                            <a href="register.php">Register</a>
                        <?php endif; ?>
                    </li>
                    <li><a href="login.php">Log-in</a></li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</header>

