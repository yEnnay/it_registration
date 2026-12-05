<?php
// Live sidebar notification counts for administrators / super administrators (JSON).
require_once 'config.php';

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$currentUser = getCurrentUser($pdo);
if (!hasRole($currentUser, ['super_admin', 'admin'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

echo json_encode(['counts' => computeNavCounts($pdo, $currentUser)]);
