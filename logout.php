<?php
session_start();
if (isset($_SESSION['user_id'])) {
	require_once 'php/config.php';
	closeLoginLog($pdo, (int) $_SESSION['user_id']);
}
session_destroy();
header('Location: index.php');
exit;
?>
