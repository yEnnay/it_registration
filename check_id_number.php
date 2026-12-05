<?php
require_once 'php/config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['id_number'])) {
    try {
        $id_number = trim($_POST['id_number']);
        
        // Check if ID number exists in the database
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE id_number = ?");
        $stmt->execute([$id_number]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode(['exists' => ($result['count'] > 0)]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
}
?>
