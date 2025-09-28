<?php
require_once 'database.php';
require_once 'includes_auth.php';

// Set default page title
$pageTitle = "Book Requests";

// Handle admin actions (approve/reject/cancel)
if (isAdmin() && isset($_GET['action'])) {
    redirectIfNotAdmin();
    
    $requestId = intval($_GET['id']);
    $action = $_GET['action'];
    $maxBorrowDays = getSetting('max_borrow_days', $pdo);
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM book_requests WHERE request_id = ?");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch();
        
        if (!$request) {
            $_SESSION['error_message'] = "Request not found";
        } else {
            if ($action == 'approve') {
                // Check if member already has this book issued (prevent duplicates)
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM book_issues 
                    WHERE book_id = ? AND member_id = ? AND status = 'Issued'
                ");
                $stmt->execute([$request['book_id'], $request['member_id']]);
                $alreadyIssued = $stmt->fetchColumn();
                
                if ($alreadyIssued > 0) {
                    $_SESSION['error_message'] = "Member already has this book issued";
                    $pdo->prepare("UPDATE book_requests SET status = 'Rejected', cancel_reason = 'Already issued' WHERE request_id = ?")->execute([$requestId]);
                    $pdo->prepare("UPDATE books SET status = 1 WHERE book_id = ?")->execute([$request['book_id']]);
                } else {
                    // Approve request and create book issue
                    $stmt = $pdo->prepare("
                        INSERT INTO book_issues (
                            book_id, member_id, issue_date, due_date, status
                        ) VALUES (?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY), 'Issued')
                    ");
                    $stmt->execute([
                        $request['book_id'],
                        $request['member_id'],
                        $maxBorrowDays
                    ]);
                    
                    // Update request status
                    $pdo->prepare("UPDATE book_requests SET status = 'Approved' WHERE request_id = ?")->execute([$requestId]);
                    
                    $_SESSION['success_message'] = "Request approved successfully";
                }
            } elseif ($action == 'reject') {
                // Reject request and make book available again
                $reason = 'Rejected by admin';
                
                $pdo->prepare("
                    UPDATE book_requests 
                    SET status = 'Rejected', cancel_reason = ?
                    WHERE request_id = ?
                ")->execute([$reason, $requestId]);
                
                $pdo->prepare("UPDATE books SET status = 1 WHERE book_id = ?")->execute([$request['book_id']]);
                
                // Get member details to store in session for showing message
                $stmt = $pdo->prepare("SELECT name, email FROM members WHERE id = ?");
                $stmt->execute([$request['member_id']]);
                $member = $stmt->fetch();
                
                if ($member) {
                    // Get book name by joining with books table
                    $stmt = $pdo->prepare("SELECT book_name FROM books WHERE book_id = ?");
                    $stmt->execute([$request['book_id']]);
                    $book = $stmt->fetch();
                    
                    $_SESSION['rejection_message'] = [
                        'member_name' => $member['name'],
                        'book_name' => $book ? $book['book_name'] : 'Unknown Book',
                        'reason' => $reason
                    ];
                }
                
                $_SESSION['success_message'] = "Request rejected successfully";
            }
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error processing request: " . $e->getMessage();
    }
    header("Location: request.php");
    exit();
}

// Handle member book request submission
if (isMember() && isset($_GET['book_id'])) {
    redirectIfNotMember();
    
    $memberId = $_SESSION['user_id'];
    $bookId = intval($_GET['book_id']);
    
    // Check if member has unpaid fines
    $stmt = $pdo->prepare("
        SELECT SUM(amount) as total_fines 
        FROM fines 
        WHERE member_id = ? AND status = 'Unpaid'
    ");
    $stmt->execute([$memberId]);
    $fines = $stmt->fetch();
    
    if ($fines['total_fines'] > 0) {
        $_SESSION['error_message'] = "You have unpaid fines. Please pay your fines before borrowing books.";
        header("Location: books.php");
        exit();
    }
    
    // Check if member has overdue books
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as overdue_count 
        FROM book_issues 
        WHERE member_id = ? AND status = 'Issued' AND due_date < CURDATE()
    ");
    $stmt->execute([$memberId]);
    $overdue = $stmt->fetch();
    
    if ($overdue['overdue_count'] > 0) {
        $_SESSION['error_message'] = "You have overdue books. Please return them before borrowing new books.";
        header("Location: books.php");
        exit();
    }
    
    // Check how many books member currently has issued (limit 5)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as issued_count 
        FROM book_issues 
        WHERE member_id = ? AND status = 'Issued'
    ");
    $stmt->execute([$memberId]);
    $issued = $stmt->fetch();
    
    if ($issued['issued_count'] >= 5) {
        $_SESSION['error_message'] = "You have reached the maximum limit of 5 issued books. Please return some books before borrowing more.";
        header("Location: books.php");
        exit();
    }
    
    // Check how many pending requests the member has (limit 5)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as pending_requests 
        FROM book_requests 
        WHERE member_id = ? AND status = 'Pending'
    ");
    $stmt->execute([$memberId]);
    $pendingRequests = $stmt->fetch();
    
    if ($pendingRequests['pending_requests'] >= 5) {
        $_SESSION['error_message'] = "You have reached the maximum limit of 5 pending book requests. Please wait for some requests to be processed before making new ones.";
        header("Location: books.php");
        exit();
    }
    
    // Check if member already has pending requests for this book
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM book_requests 
        WHERE member_id = ? AND book_id = ? AND status = 'Pending'
    ");
    $stmt->execute([$memberId, $bookId]);
    if ($stmt->fetchColumn() > 0) {
        $_SESSION['error_message'] = "You already have a pending request for this book";
        header("Location: books.php");
        exit();
    }

    // Get book details
    $stmt = $pdo->prepare("
        SELECT b.*, a.author_name, c.cat_name
        FROM books b
        JOIN authors a ON b.author_id = a.author_id
        JOIN categories c ON b.cat_id = c.cat_id
        WHERE b.book_id = ? AND b.status = 1
    ");
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();

    if (!$book) {
        $_SESSION['error_message'] = "Book not available for request";
        header("Location: books.php");
        exit();
    }

    // Handle request submission
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        try {
            $pdo->beginTransaction();
            
            // Calculate expiry date (2 days from now)
            $expiryDate = date('Y-m-d H:i:s', strtotime('+2 days'));
            
            // Create book request (removed book_name from insert)
            $stmt = $pdo->prepare("
                INSERT INTO book_requests (
                    book_id, member_id, request_date, status, expiry_date
                ) VALUES (?, ?, NOW(), 'Pending', ?)
            ");
            $stmt->execute([$bookId, $memberId, $expiryDate]);
            
            // Mark book as unavailable
            $pdo->prepare("UPDATE books SET status = 0 WHERE book_id = ?")->execute([$bookId]);
            
            $pdo->commit();
            
            $_SESSION['success_message'] = "Book request submitted successfully. Please visit the library within 2 days to collect the book.";
            header("Location: books.php");
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error_message'] = "Error submitting request: " . $e->getMessage();
            header("Location: books.php");
            exit();
        }
    }
}

// Handle member request cancellation
if (isMember() && isset($_GET['cancel'])) {
    redirectIfNotMember();
    
    $requestId = intval($_GET['cancel']);
    $memberId = $_SESSION['user_id'];
    
    try {
        $pdo->beginTransaction();
        
        // Get the request details
        $stmt = $pdo->prepare("
            SELECT r.*, b.book_name 
            FROM book_requests r
            JOIN books b ON r.book_id = b.book_id
            WHERE r.request_id = ? AND r.member_id = ? AND r.status = 'Pending'
        ");
        $stmt->execute([$requestId, $memberId]);
        $request = $stmt->fetch();
        
        if (!$request) {
            $_SESSION['error_message'] = "Request not found or already processed";
        } else {
            // Update the request status to Rejected
            $stmt = $pdo->prepare("
                UPDATE book_requests 
                SET status = 'Rejected', cancel_reason = 'Canceled by member'
                WHERE request_id = ?
            ");
            $stmt->execute([$requestId]);
            
            // Make the book available again
            $stmt = $pdo->prepare("UPDATE books SET status = 1 WHERE book_id = ?");
            $stmt->execute([$request['book_id']]);
            
            $_SESSION['success_message'] = "Your request for '{$request['book_name']}' has been canceled successfully";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error canceling request: " . $e->getMessage();
    }
    header("Location: books.php");
    exit();
}

// For admin: Get all pending requests
if (isAdmin()) {
    $stmt = $pdo->query("
        SELECT r.*, b.book_name, m.name as member_name, m.membership_number,
        TIMESTAMPDIFF(HOUR, NOW(), r.expiry_date) as hours_remaining,
        (SELECT COUNT(*) FROM book_issues WHERE member_id = r.member_id AND status = 'Issued') as books_issued,
        (SELECT COUNT(*) FROM book_requests WHERE member_id = r.member_id AND status = 'Pending') as pending_requests,
        (SELECT COUNT(*) FROM book_issues WHERE member_id = r.member_id AND status = 'Issued' AND due_date < CURDATE()) as overdue_books,
        (SELECT SUM(amount) FROM fines WHERE member_id = r.member_id AND status = 'Unpaid') as unpaid_fines
        FROM book_requests r
        JOIN books b ON r.book_id = b.book_id
        JOIN members m ON r.member_id = m.id
        WHERE r.status = 'Pending'
        ORDER BY r.request_date ASC
    ");
    $requests = $stmt->fetchAll();

    // Check for expired requests
    $expiredRequests = $pdo->query("
        SELECT request_id FROM book_requests 
        WHERE status = 'Pending' AND expiry_date < NOW()
    ")->fetchAll();

    if (!empty($expiredRequests)) {
        $expiredIds = array_column($expiredRequests, 'request_id');
        $placeholders = implode(',', array_fill(0, count($expiredIds), '?'));
        
        $pdo->prepare("
            UPDATE book_requests SET status = 'Expired', cancel_reason = 'Expired - Not collected in time' 
            WHERE request_id IN ($placeholders)
        ")->execute($expiredIds);
        
        // Make books available again
        $pdo->prepare("
            UPDATE books b
            JOIN book_requests r ON b.book_id = r.book_id
            SET b.status = 1
            WHERE r.request_id IN ($placeholders)
        ")->execute($expiredIds);
    }
}

require_once 'includes_header.php';
?>

<div class="container mt-4">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isMember() && isset($_SESSION['rejection_message'])): ?>
        <div class="alert alert-warning">
            <h5>Request Rejected</h5>
            <p>Dear <?= htmlspecialchars($_SESSION['rejection_message']['member_name']) ?>,</p>
            <p>Your request for the book "<?= htmlspecialchars($_SESSION['rejection_message']['book_name']) ?>" has been rejected.</p>
            <p>Reason: <?= htmlspecialchars($_SESSION['rejection_message']['reason']) ?></p>
        </div>
        <?php unset($_SESSION['rejection_message']); ?>
    <?php endif; ?>

    <?php if (isAdmin()): ?>
        <!-- Admin View - List of pending requests -->
        <h2 class="mb-4">Manage Book Requests</h2>
        
        <div class="card">
            <div class="card-header">
                <h5>Pending Book Requests</h5>
            </div>
            <div class="card-body">
                <?php if (empty($requests)): ?>
                    <div class="alert alert-info">No pending book requests</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Request ID</th>
                                    <th>Book</th>
                                    <th>Member</th>
                                    <th>Request Date</th>
                                    <th>Expires In</th>
                                    <th>Member Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $request): ?>
                                    <tr class="<?= ($request['unpaid_fines'] > 0 || $request['overdue_books'] > 0) ? 'table-warning' : '' ?>">
                                        <td><?= $request['request_id'] ?></td>
                                        <td><?= htmlspecialchars($request['book_name']) ?></td>
                                        <td>
                                            <?= htmlspecialchars($request['member_name']) ?>
                                            <small class="text-muted d-block"><?= $request['membership_number'] ?></small>
                                        </td>
                                        <td><?= date('M d, Y H:i', strtotime($request['request_date'])) ?></td>
                                        <td>
                                            <?php if ($request['hours_remaining'] > 0): ?>
                                                <?= floor($request['hours_remaining'] / 24) ?> days, 
                                                <?= $request['hours_remaining'] % 24 ?> hours
                                            <?php else: ?>
                                                <span class="text-danger">Expired</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small>
                                                Books Issued: <?= $request['books_issued'] ?>/5<br>
                                                Pending Requests: <?= $request['pending_requests'] ?>/5<br>
                                                <?php if ($request['overdue_books'] > 0): ?>
                                                    <span class="text-danger">Overdue: <?= $request['overdue_books'] ?></span><br>
                                                <?php endif; ?>
                                                <?php if ($request['unpaid_fines'] > 0): ?>
                                                    <span class="text-danger">Fines: <?= number_format($request['unpaid_fines'], 2) ?></span>
                                                <?php endif; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if ($request['unpaid_fines'] > 0 || $request['overdue_books'] > 0): ?>
                                                <button class="btn btn-sm btn-secondary" disabled 
                                                    title="Member has <?= $request['unpaid_fines'] > 0 ? 'unpaid fines' : '' ?><?= $request['unpaid_fines'] > 0 && $request['overdue_books'] > 0 ? ' and ' : '' ?><?= $request['overdue_books'] > 0 ? 'overdue books' : '' ?>">
                                                    Approve
                                                </button>
                                            <?php else: ?>
                                                <a href="request.php?action=approve&id=<?= $request['request_id'] ?>" 
                                                   class="btn btn-sm btn-success">Approve</a>
                                            <?php endif; ?>
                                            <a href="request.php?action=reject&id=<?= $request['request_id'] ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to reject this request?')">
                                                Reject
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif (isMember() && isset($book)): ?>
        <!-- Member View - Book Request Form -->
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5>Book Request</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            You are requesting to borrow this book. Please visit the library within 2 days to collect it.
                        </div>
                        
                        <div class="row mb-4">
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <i class="bi bi-book fs-1 text-primary"></i>
                                        <h6 class="card-title mt-2"><?= htmlspecialchars($book['book_name']) ?></h6>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <ul class="list-group">
                                    <li class="list-group-item">
                                        <strong>Author:</strong> <?= htmlspecialchars($book['author_name']) ?>
                                    </li>
                                    <li class="list-group-item">
                                        <strong>Category:</strong> <?= htmlspecialchars($book['cat_name']) ?>
                                    </li>
                                    <li class="list-group-item">
                                        <strong>ISBN:</strong> <?= htmlspecialchars($book['isbn']) ?>
                                    </li>
                                    <li class="list-group-item">
                                        <strong>Publisher:</strong> <?= htmlspecialchars($book['publisher']) ?>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        
                        <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) . '?book_id=' . $bookId ?>">
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">Confirm Request</button>
                                <a href="books.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-danger">
            You don't have permission to access this page.
        </div>
    <?php endif; ?>
</div>

<?php require_once 'includes_footer.php'; ?>