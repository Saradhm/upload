<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

$dailyFineRate = getSetting('daily_fine_rate', $pdo);
$maxBorrowDays = getSetting('max_borrow_days', $pdo);

// Handle book return
if (isset($_GET['return'])) {
    $issueId = intval($_GET['return']);
    try {
        $pdo->beginTransaction();

        // Get issue details
        $stmt = $pdo->prepare("SELECT * FROM book_issues WHERE issue_id = ?");
        $stmt->execute([$issueId]);
        $issue = $stmt->fetch();

        if (!$issue) {
            $_SESSION['error_message'] = "Issue record not found";
        } else {
            $returnDate = date('Y-m-d');
            $fineAmount = calculateFine($issue['due_date'], $returnDate, $dailyFineRate);

            // Update issue record
            $stmt = $pdo->prepare("
                UPDATE book_issues SET 
                return_date = ?,
                status = ?,
                fine_amount = ?
                WHERE issue_id = ?
            ");
            $status = $fineAmount > 0 ? 'Overdue' : 'Returned';
            $stmt->execute([$returnDate, $status, $fineAmount, $issueId]);

            // Update book status
            $stmt = $pdo->prepare("UPDATE books SET status = 1 WHERE book_id = ?");
            $stmt->execute([$issue['book_id']]);

            // Add fine record if applicable and not already added
            if ($fineAmount > 0) {
                // Check if fine already exists for this issue
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM fines WHERE issue_id = ?");
                $stmt->execute([$issueId]);
                if ($stmt->fetchColumn() == 0) {
                    $stmt = $pdo->prepare("
                        INSERT INTO fines (issue_id, member_id, amount, fine_date, status)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $issueId,
                        $issue['member_id'],
                        $fineAmount,
                        $returnDate,
                        'Pending'
                    ]);
                }
            }

            $_SESSION['success_message'] = "Book returned successfully" . ($fineAmount > 0 ? " with Rs. $fineAmount fine" : "");
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error returning book: " . $e->getMessage();
    }
    header("Location: issues.php");
    exit();
}
// Handle new book issue
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['issue_book'])) {
    $bookId = intval($_POST['book_id']);
    $memberId = intval($_POST['member_id']);
    $dueDate = date('Y-m-d', strtotime("+$maxBorrowDays days"));
    
    // Validation
    $errors = [];
    if ($bookId <= 0) $errors[] = "Book is required";
    if ($memberId <= 0) $errors[] = "Member is required";
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Check if book is available
            $stmt = $pdo->prepare("SELECT status FROM books WHERE book_id = ?");
            $stmt->execute([$bookId]);
            $book = $stmt->fetch();
            
            if (!$book) {
                $errors[] = "Book not found";
            } elseif ($book['status'] != 1) {
                $errors[] = "Book is not available for issue";
            } else {
                // Check if member can borrow more books
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM book_issues 
                    WHERE member_id = ? AND status IN ('Issued', 'Overdue')
                ");
                $stmt->execute([$memberId]);
                $currentBorrowed = $stmt->fetchColumn();
                
                $maxBooks = getSetting('max_books_per_member', $pdo);
                if ($currentBorrowed >= $maxBooks) {
                    $errors[] = "Member has reached maximum borrowing limit ($maxBooks books)";
                } else {
                    // Get member and book details
                    $stmt = $pdo->prepare("
                        SELECT b.book_name, a.author_name, m.name as member_name 
                        FROM books b
                        JOIN authors a ON b.author_id = a.author_id
                        JOIN members m ON m.id = ?
                        WHERE b.book_id = ?
                    ");
                    $stmt->execute([$memberId, $bookId]);
                    $details = $stmt->fetch();
                    
                    if (!$details) {
                        $errors[] = "Error retrieving details";
                    } else {
                        // Issue the book
                        $stmt = $pdo->prepare("
                            INSERT INTO book_issues (
                                book_id, member_id, issue_date, due_date, status
                            ) VALUES (?, ?, CURDATE(), ?, 'Issued')
                        ");
                        $stmt->execute([$bookId, $memberId, $dueDate]);
                        
                        // Update book status
                        $stmt = $pdo->prepare("UPDATE books SET status = 0 WHERE book_id = ?");
                        $stmt->execute([$bookId]);
                        
                        $_SESSION['success_message'] = "Book '{$details['book_name']}' issued successfully to {$details['member_name']}. Due date: " . date('M d, Y', strtotime($dueDate));
                    }
                }
            }
            
            if (empty($errors)) {
                $pdo->commit();
                header("Location: issues.php");
                exit();
            } else {
                $pdo->rollBack();
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Error issuing book: " . $e->getMessage();
        }
    }
}

// Get all book issues with filters
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'all';
$query = "
    SELECT bi.*, b.book_name, a.author_name, m.name as member_name, m.membership_number,
    DATEDIFF(bi.due_date, CURDATE()) as days_remaining,
    CASE 
        WHEN bi.status = 'Issued' AND bi.due_date < CURDATE() THEN 'Overdue'
        ELSE bi.status
    END as display_status
    FROM book_issues bi
    JOIN books b ON bi.book_id = b.book_id
    JOIN authors a ON b.author_id = a.author_id
    JOIN members m ON bi.member_id = m.id
";

if ($statusFilter == 'active') {
    $query .= " WHERE bi.status IN ('Issued', 'Overdue')";
} elseif ($statusFilter == 'overdue') {
    $query .= " WHERE bi.status = 'Issued' AND bi.due_date < CURDATE()";
} elseif ($statusFilter == 'returned') {
    $query .= " WHERE bi.status = 'Returned'";
} elseif ($statusFilter != 'all') {
    $query .= " WHERE bi.status = :status";
}

$query .= " ORDER BY bi.issue_date DESC";

$stmt = $pdo->prepare($query);

if ($statusFilter != 'all' && !in_array($statusFilter, ['active', 'overdue', 'returned'])) {
    $stmt->bindValue(':status', $statusFilter);
}

$stmt->execute();
$issues = $stmt->fetchAll();

// Get all available books for dropdown
$availableBooks = $pdo->query("
    SELECT b.book_id, b.book_name, a.author_name 
    FROM books b
    JOIN authors a ON b.author_id = a.author_id
    WHERE b.status = 1
    ORDER BY b.book_name
")->fetchAll();

// Get all active members for dropdown
$activeMembers = $pdo->query("
    SELECT id, name, membership_number 
    FROM members 
    WHERE status = 1
    ORDER BY name
")->fetchAll();

$pageTitle = "Manage Book Issues";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Book Issues</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?= $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= $error ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <h5>Issue New Book</h5>
        </div>
        <div class="card-body">
            <form method="post">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="book_id" class="form-label">Book*</label>
                        <select class="form-select" id="book_id" name="book_id" required>
                            <option value="">Select Book</option>
                            <?php foreach ($availableBooks as $book): ?>
                                <option value="<?= $book['book_id'] ?>">
                                    <?= htmlspecialchars($book['book_name']) ?> by <?= htmlspecialchars($book['author_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="member_id" class="form-label">Member*</label>
                        <select class="form-select" id="member_id" name="member_id" required>
                            <option value="">Select Member</option>
                            <?php foreach ($activeMembers as $member): ?>
                                <option value="<?= $member['id'] ?>">
                                    <?= htmlspecialchars($member['name']) ?> (<?= $member['membership_number'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Due Date</label>
                        <p class="form-control-static">
                            <?= date('M d, Y', strtotime("+$maxBorrowDays days")) ?>
                            <small class="text-muted">(<?= $maxBorrowDays ?> days from today)</small>
                        </p>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Daily Fine Rate</label>
                        <p class="form-control-static">Rs. <?= number_format($dailyFineRate, 2) ?></p>
                    </div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" name="issue_book" class="btn btn-primary">Issue Book</button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>Book Issue Records</h5>
                <div class="btn-group">
                    <a href="issues.php?status=all" class="btn btn-sm btn-outline-secondary <?= $statusFilter == 'all' ? 'active' : '' ?>">All</a>
                    <a href="issues.php?status=active" class="btn btn-sm btn-outline-secondary <?= $statusFilter == 'active' ? 'active' : '' ?>">Active</a>
                    <a href="issues.php?status=overdue" class="btn btn-sm btn-outline-danger <?= $statusFilter == 'overdue' ? 'active' : '' ?>">Overdue</a>
                    <a href="issues.php?status=returned" class="btn btn-sm btn-outline-success <?= $statusFilter == 'returned' ? 'active' : '' ?>">Returned</a>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Issue ID</th>
                            <th>Book</th>
                            <th>Member</th>
                            <th>Issue Date</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Fine</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($issues as $issue): 
                            $statusClass = '';
                            if ($issue['display_status'] == 'Overdue') $statusClass = 'bg-danger';
                            elseif ($issue['display_status'] == 'Issued') $statusClass = 'bg-primary';
                            elseif ($issue['display_status'] == 'Returned') $statusClass = 'bg-success';
                            
                            $daysRemaining = $issue['days_remaining'];
                        ?>
                            <tr>
                                <td><?= $issue['issue_id'] ?></td>
                                <td><?= htmlspecialchars($issue['book_name']) ?></td>
                                <td>
                                    <?= htmlspecialchars($issue['member_name']) ?>
                                    <small class="text-muted d-block"><?= $issue['membership_number'] ?></small>
                                </td>
                                <td><?= date('M d, Y', strtotime($issue['issue_date'])) ?></td>
                                <td>
                                    <?= date('M d, Y', strtotime($issue['due_date'])) ?>
                                    <?php if ($issue['display_status'] == 'Issued'): ?>
                                        <small class="d-block <?= $daysRemaining <= 3 ? 'text-danger' : 'text-muted' ?>">
                                            <?= $daysRemaining > 0 ? "$daysRemaining days left" : "Due today" ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $statusClass ?>">
                                        <?= $issue['display_status'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($issue['fine_amount'] > 0): ?>
                                        Rs. <?= number_format($issue['fine_amount'], 2) ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($issue['display_status'] == 'Issued' || $issue['display_status'] == 'Overdue'): ?>
                                        <a href="issues.php?return=<?= $issue['issue_id'] ?>" class="btn btn-sm btn-warning">Return</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>