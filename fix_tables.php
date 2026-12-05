<?php
require_once 'php/config.php';

try {
    echo "<h2>Fixing database tables...</h2>";
    
    // Remove dependent tables before dropping users.
    $pdo->exec("DROP TABLE IF EXISTS delete_requests");
    $pdo->exec("DROP TABLE IF EXISTS auth_questions");
    $pdo->exec("DROP TABLE IF EXISTS users");
    
    echo "<p>✅ Dropped existing tables</p>";
    
    // Recreate users table
    $createUsersTable = "
    CREATE TABLE users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_number VARCHAR(20) UNIQUE NOT NULL,
        first_name VARCHAR(50) NOT NULL,
        middle_name VARCHAR(50),
        last_name VARCHAR(50) NOT NULL,
        name_extension VARCHAR(10),
        birthdate DATE NOT NULL,
        age INT NOT NULL,
        gender VARCHAR(20) NOT NULL,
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
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($createUsersTable);
    echo "<p>✅ Recreated users table</p>";
    
    // Recreate auth_questions table
    $createAuthQuestionsTable = "
    CREATE TABLE auth_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        question1 VARCHAR(255) NOT NULL,
        answer1 VARCHAR(255) NOT NULL,
        question2 VARCHAR(255) NOT NULL,
        answer2 VARCHAR(255) NOT NULL,
        question3 VARCHAR(255) NOT NULL,
        answer3 VARCHAR(255) NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $pdo->exec($createAuthQuestionsTable);
    echo "<p>✅ Recreated auth_questions table</p>";

    $pdo->exec("CREATE TABLE delete_requests (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, requested_by INT NOT NULL,
        reason TEXT NOT NULL, user_snapshot TEXT NOT NULL,
        status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
        reviewed_by INT NULL, reviewed_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    
    echo "<h3>✅ Database tables have been reset successfully!</h3>";
    echo "<p>You can now <a href='register.php'>go to the registration page</a>.</p>";
    
} catch (PDOException $e) {
    die("<p style='color:red;'>❌ Error: " . $e->getMessage() . "</p>");
}
?>