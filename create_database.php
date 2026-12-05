<?php
$host = 'localhost';
$username = 'root';
$password = '';

try {
    // Connect to MySQL server without selecting a database
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create the database if it doesn't exist
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `it107_registration` 
                CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    
    echo "<p style='color:green;'>✅ Database 'it107_registration' created successfully!</p>";
    echo "<p>You can now <a href='fix_tables.php'>create the tables</a>.</p>";
    
} catch(PDOException $e) {
    die("<p style='color:red;'>❌ Error: " . $e->getMessage() . "</p>");
}
?>