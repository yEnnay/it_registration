<?php
require_once 'php/header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup</title>
    <link rel="stylesheet" href="css/setup_database.css">
</head>
<body>
<?php
// Database setup script
// Run this once to create the database and tables

$host = 'localhost';
$username = 'root';
$password = '';

try {
    // Connect to MySQL without specifying database
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS it107_registration");
    echo "<div class='success-message'>Database 'it107_registration' created successfully!</div>";
    
    // Connect to the new database
    $pdo = new PDO("mysql:host=$host;dbname=it107_registration", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true
    ]);

    $schemaPath = __DIR__ . '/database.sql';
    $schemaSql = file_get_contents($schemaPath);
    if ($schemaSql === false) {
        throw new RuntimeException('Could not read database.sql.');
    }

    $pdo->exec($schemaSql);
    echo "Users table created successfully!<br>";
    echo "Authentication questions table created successfully!<br>";
    echo "Login attempts table created successfully!<br>";
    echo "Delete requests table created successfully!<br>";

    $existingSuperAdmin = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn();
    if ((int) $existingSuperAdmin === 0) {
        $stmt = $pdo->prepare("INSERT INTO users
            (id_number, first_name, last_name, birthdate, age, gender, username, password,
             purok_street, barangay, municipality_city, province, country, zip_code, role, account_status, can_manage_accounts)
            VALUES (?, 'Super', 'Administrator', '1990-01-01', 36, '', 'superadmin', ?, '', '', '', '', '', '', 'super_admin', 'approved', 1)");
        $stmt->execute([generateIdNumber($pdo), password_hash('Admin@12345', PASSWORD_DEFAULT)]);
        echo "<p><strong>Bootstrap account:</strong> superadmin / Admin@12345 (change this password after login).</p>";
    }
    
    echo "<br><strong>Database setup completed successfully!</strong><br>";
    echo "<a href='index.php'>Go to Home Page</a>";
    
} catch(PDOException $e) {
    die("Database setup failed: " . $e->getMessage());
}
?>
</body>
</html>
