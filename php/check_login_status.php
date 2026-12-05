<?php
// Check login status endpoint
session_start();

// Set content type to JSON
header('Content-Type: application/json');

// Prevent caching
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Check if user is logged in
$logged_in = isset($_SESSION['user_id']);

// Return JSON response
echo json_encode([
    'logged_in' => $logged_in,
    'user_id' => $logged_in ? $_SESSION['user_id'] : null,
    'username' => $logged_in ? $_SESSION['username'] : null
]);
?>
