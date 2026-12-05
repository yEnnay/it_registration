<?php
require_once 'config.php';

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$currentUser = getCurrentUser($pdo);
if (!hasRole($currentUser, ['admin'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$pendingStmt = $pdo->prepare('SELECT DISTINCT user_id FROM delete_requests WHERE status = "pending" AND requested_by = ?');
$pendingStmt->execute([(int) $currentUser['id']]);
$pendingUserIds = array_map('intval', $pendingStmt->fetchAll(PDO::FETCH_COLUMN));

$blockedStmt = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "user" AND account_status = "blocked"');
$rejectedStmt = $pdo->prepare('SELECT COUNT(*) FROM delete_requests WHERE status = "rejected" AND requested_by = ?');
$rejectedStmt->execute([(int) $currentUser['id']]);

 echo json_encode([
    'pending_user_ids' => $pendingUserIds,
    'user_management_count' => (int) $blockedStmt->fetchColumn() + (int) $rejectedStmt->fetchColumn(),
]);
