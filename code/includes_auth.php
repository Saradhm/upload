<?php
require_once 'database.php';

function isLoggedIn() {
    return isset($_SESSION['user_id']) || isset($_SESSION['admin_id']);
}

function isAdmin() {
    return isset($_SESSION['admin_id']);
}

function isMember() {
    return isset($_SESSION['user_id']);
}

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}

function redirectIfNotAdmin() {
    redirectIfNotLoggedIn();
    if (!isAdmin()) {
        header("Location: member_dashboard.php");
        exit();
    }
}

function redirectIfNotMember() {
    redirectIfNotLoggedIn();
    if (!isMember()) {
        header("Location: admin_dashboard.php");
        exit();
    }
}

// Check if member can borrow more books
function canBorrowMoreBooks($memberId, $pdo) {
    $maxLimit = getSetting('max_books_per_member', $pdo);
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ? AND status IN ('Issued', 'Overdue')");
    $stmt->execute([$memberId]);
    $currentBorrowed = $stmt->fetchColumn();
    
    return $currentBorrowed < $maxLimit;
}

// Check if member has overdue books
function hasOverdueBooks($memberId, $pdo) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ? AND due_date < CURDATE() AND status = 'Issued'");
    $stmt->execute([$memberId]);
    return $stmt->fetchColumn() > 0;
}

// Check if member has unpaid fines
function hasUnpaidFines($memberId, $pdo) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM fines WHERE member_id = ? AND status != 'Paid'");
    $stmt->execute([$memberId]);
    return $stmt->fetchColumn() > 0;
}

// Check if member has pending requests
function hasPendingRequests($memberId, $pdo) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_requests WHERE member_id = ? AND status = 'Pending'");
    $stmt->execute([$memberId]);
    return $stmt->fetchColumn() > 0;
}
?>