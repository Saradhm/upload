<?php
$host = 'localhost';
$dbname = 'library_management_system';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Get library settings
function getSetting($key, $pdo) {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    return $stmt->fetchColumn();
}

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Calculate fine for overdue books
function calculateFine($dueDate, $returnDate = null, $dailyFineRate) {
    $returnDate = $returnDate ?: date('Y-m-d');
    $dueDateObj = new DateTime($dueDate);
    $returnDateObj = new DateTime($returnDate);

    if ($returnDateObj > $dueDateObj) {
        $daysLate = $returnDateObj->diff($dueDateObj)->days;
        return $daysLate * $dailyFineRate;
    }
    return 0;
}
?>