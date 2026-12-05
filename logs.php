<?php
require_once 'php/config.php';
if (!isLoggedIn()) { header('Location: login.php'); exit; }
$currentUser = getCurrentUser($pdo);
$role = $currentUser['role'] ?? 'user';
// Same visibility as before: super admin sees everyone, admin sees admins & users, a user sees only their own logs.
$logOptions = [
    'roles' => $role === 'super_admin' ? ['super_admin', 'admin', 'user'] : ($role === 'admin' ? ['admin', 'user'] : ['user']),
    'user_id' => $role === 'user' ? (int) $currentUser['id'] : null,
    'base' => 'logs.php',
    'fragment' => '',
    'show_role_filter' => $role !== 'user',
    'title' => $role === 'user' ? 'My Logs' : 'Logs',
    'subtitle' => $role === 'user'
        ? 'Review your login and security records.'
        : 'Review login and security records, and account activity.',
];
require_once 'php/logs_view.php';
$logsPanelHtml = renderLogsPanel($pdo, $logOptions);
require_once 'php/header.php';
?>
<?php if ($role === 'user'): ?>
<div class="seller-shell logs-shell"><aside class="seller-sidebar"><div class="seller-brand"><span class="brand-mark">B</span><span>BookSellers</span></div><p class="sidebar-caption">Seller workspace</p><nav class="seller-nav" aria-label="Seller navigation"><a href="index.php#overview">Dashboard</a><a href="index.php#books">My Books</a><a href="index.php#add-book">Add New Book</a><a href="index.php#orders">Orders <span class="nav-count">4</span></a><a href="index.php#inventory">Inventory</a><a href="index.php#analytics">Sales &amp; Analytics</a><a href="index.php#reviews">Customer Reviews</a><a href="index.php#store-profile">Store Profile</a><a href="index.php#promotions">Promotions</a><a href="index.php#messages">Messages <span class="nav-count">3</span></a><a class="active" href="logs.php">Logs</a></nav></aside><div class="seller-main dashboard-workspace logs-dashboard-main"><header class="seller-topbar"><div><p class="eyebrow"><?php echo htmlspecialchars(date('l, F j, Y')); ?></p><h2>Good morning, <?php echo htmlspecialchars($currentUser['first_name']); ?>.</h2></div><details class="seller-user"><summary><span class="avatar"><?php echo htmlspecialchars(strtoupper(substr($currentUser['first_name'], 0, 1))); ?></span><span><?php echo htmlspecialchars($currentUser['first_name'] . ' ' . $currentUser['last_name']); ?></span><span class="user-menu-arrow">&#9662;</span></summary><div class="user-menu"><a href="logout.php" onclick="return confirmLogout();">Sign out</a></div></details></header>
<?php endif; ?>
<main class="admin-page<?php echo $role === 'user' ? ' user-logs-page' : ''; ?>">
    <section class="panel logs-panel logs-v2-panel">
        <?php echo $logsPanelHtml; ?>
    </section>
</main>
<?php if ($role === 'user'): ?></div></div><?php endif; ?>
<?php require_once 'php/footer.php'; ?>
