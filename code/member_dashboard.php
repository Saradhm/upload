<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotMember();

$memberId = $_SESSION['user_id'];
$dailyFineRate = getSetting('daily_fine_rate', $pdo);

// Get member details
$stmt = $pdo->prepare("SELECT * FROM members WHERE id = ?");
$stmt->execute([$memberId]);
$member = $stmt->fetch();

// Get active book issues
$activeIssues = $pdo->prepare("
    SELECT bi.*, b.book_name, a.author_name,
    DATEDIFF(bi.due_date, CURDATE()) as days_remaining
    FROM book_issues bi
    JOIN books b ON bi.book_id = b.book_id
    JOIN authors a ON b.author_id = a.author_id
    WHERE bi.member_id = ? AND bi.status IN ('Issued', 'Overdue')
    ORDER BY bi.due_date ASC
");
$activeIssues->execute([$memberId]);

// Get issue history
$issueHistory = $pdo->prepare("
    SELECT bi.*, b.book_name, a.author_name
    FROM book_issues bi
    JOIN books b ON bi.book_id = b.book_id
    JOIN authors a ON b.author_id = a.author_id
    WHERE bi.member_id = ? AND bi.status = 'Returned'
    ORDER BY bi.return_date DESC
    LIMIT 5
");
$issueHistory->execute([$memberId]);

// Get unpaid fines
$unpaidFines = $pdo->prepare("
    SELECT f.*, b.book_name, (f.amount - f.paid_amount) as remaining_amount
    FROM fines f
    JOIN book_issues bi ON f.issue_id = bi.issue_id
    JOIN books b ON bi.book_id = b.book_id
    WHERE f.member_id = ? AND f.status != 'Paid'
    ORDER BY f.fine_date DESC
");
$unpaidFines->execute([$memberId]);
$unpaidFinesData = $unpaidFines->fetchAll();
$totalDue = array_sum(array_column($unpaidFinesData, 'remaining_amount'));

$pageTitle = "Member Dashboard";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Member Dashboard</h2>
    
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>My Profile</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Name</label>
                        <p class="form-control-static"><?= htmlspecialchars($member['name']) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Membership Number</label>
                        <p class="form-control-static"><?= htmlspecialchars($member['membership_number']) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Member Since</label>
                        <p class="form-control-static"><?= date('M d, Y', strtotime($member['membership_date'])) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <p class="form-control-static"><?= htmlspecialchars($member['email']) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mobile</label>
                        <p class="form-control-static"><?= htmlspecialchars($member['mobile']) ?></p>
                    </div>
                    <a href="profile.php" class="btn btn-primary">Edit Profile</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Currently Borrowed Books</h5>
                </div>
                <div class="card-body">
                    <?php if ($activeIssues->rowCount() == 0): ?>
                        <p>You don't have any books issued currently.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($issue = $activeIssues->fetch()): 
                                        $statusClass = $issue['days_remaining'] <= 3 ? 'bg-warning text-dark' : 'bg-primary';
                                        if ($issue['status'] == 'Overdue') $statusClass = 'bg-danger';
                                    ?>
                                        <tr>
                                            <td><?= htmlspecialchars($issue['book_name']) ?></td>
                                            <td>
                                                <?= date('M d, Y', strtotime($issue['due_date'])) ?>
                                                <small class="d-block <?= $issue['days_remaining'] <= 3 ? 'text-danger' : 'text-muted' ?>">
                                                    <?php if ($issue['status'] == 'Overdue'): ?>
                                                        Overdue by <?= abs($issue['days_remaining']) ?> days
                                                    <?php else: ?>
                                                        <?= $issue['days_remaining'] > 0 ? "$issue[days_remaining] days left" : "Due today" ?>
                                                    <?php endif; ?>
                                                </small>
                                            </td>
                                            <td>
                                                <span class="badge <?= $statusClass ?>">
                                                    <?= $issue['status'] ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    <a href="books.php" class="btn btn-outline-primary">Browse Books</a>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Unpaid Fines</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($unpaidFinesData)): ?>
                        <p>You don't have any unpaid fines.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book</th>
                                        <th>Fine Date</th>
                                        <th>Amount Due</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unpaidFinesData as $fine): 
                                        $statusClass = $fine['status'] == 'Pending' ? 'bg-danger' : 'bg-warning text-dark';
                                    ?>
                                        <tr>
                                            <td><?= htmlspecialchars($fine['book_name']) ?></td>
                                            <td><?= date('M d, Y', strtotime($fine['fine_date'])) ?></td>
                                            <td>Rs. <?= number_format($fine['remaining_amount'], 2) ?></td>
                                            <td><span class="badge <?= $statusClass ?>"><?= $fine['status'] ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="alert alert-warning">
                            <strong>Total Due:</strong> Rs. <?= number_format($totalDue, 2) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Recently Returned Books</h5>
                </div>
                <div class="card-body">
                    <?php if ($issueHistory->rowCount() == 0): ?>
                        <p>You haven't borrowed any books yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book</th>
                                        <th>Return Date</th>
                                        <th>Fine</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($issue = $issueHistory->fetch()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($issue['book_name']) ?></td>
                                            <td><?= date('M d, Y', strtotime($issue['return_date'])) ?></td>
                                            <td>
                                                <?php if ($issue['fine_amount'] > 0): ?>
                                                    Rs. <?= number_format($issue['fine_amount'], 2) ?>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>