<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

// Get counts for dashboard
$bookCount = $pdo->query("SELECT COUNT(*) FROM books")->fetchColumn();
$activeMemberCount = $pdo->query("SELECT COUNT(*) FROM members WHERE status = 1")->fetchColumn();
$authorCount = $pdo->query("SELECT COUNT(*) FROM authors")->fetchColumn();
$categoryCount = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
$activeIssues = $pdo->query("SELECT COUNT(*) FROM book_issues WHERE status IN ('Issued', 'Overdue')")->fetchColumn();
$overdueIssues = $pdo->query("SELECT COUNT(*) FROM book_issues WHERE due_date < CURDATE() AND status = 'Issued'")->fetchColumn();
$pendingRequests = $pdo->query("SELECT COUNT(*) FROM book_requests WHERE status = 'Pending'")->fetchColumn();

// Get pending fines total
$finesQuery = $pdo->query("
    SELECT COALESCE(SUM(amount - paid_amount), 0) as total 
    FROM fines 
    WHERE status IN ('Pending', 'Partially Paid')
");
$totalFines = $finesQuery->fetchColumn();

// Get members with maximum pending requests (5/5)
$maxRequestsMembers = $pdo->query("
    SELECT m.name, COUNT(r.request_id) as pending_count
    FROM members m
    JOIN book_requests r ON m.id = r.member_id
    WHERE r.status = 'Pending'
    GROUP BY m.id
    HAVING pending_count >= 5
")->fetchAll();

$pageTitle = "Admin Dashboard";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Admin Dashboard</h2>
    
    <?php if (!empty($maxRequestsMembers)): ?>
        <div class="alert alert-warning mb-4">
            <h5><i class="bi bi-exclamation-triangle-fill"></i> Members with Maximum Pending Requests (5/5)</h5>
            <ul class="mb-0">
                <?php foreach ($maxRequestsMembers as $member): ?>
                    <li><?= htmlspecialchars($member['name']) ?> (<?= $member['pending_count'] ?> pending requests)</li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="row mb-4">
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Books</h5>
                    <p class="card-text display-6"><?= $bookCount ?></p>
                    <a href="admin_books.php" class="text-white">View Books</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Active Members</h5>
                    <p class="card-text display-6"><?= $activeMemberCount ?></p>
                    <a href="members.php" class="text-white">View Members</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Active Issues</h5>
                    <p class="card-text display-6"><?= $activeIssues ?></p>
                    <a href="issues.php" class="text-white">View Issues</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-danger text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Overdue</h5>
                    <p class="card-text display-6"><?= $overdueIssues ?></p>
                    <a href="issues.php?status=Overdue" class="text-white">View Overdue</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-warning text-dark">
                <div class="card-body text-center">
                    <h5 class="card-title">Categories</h5>
                    <p class="card-text display-6"><?= $categoryCount ?></p>
                    <a href="categories.php" class="text-dark">View Categories</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-secondary text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Pending Fines</h5>
                    <p class="card-text display-6">Rs. <?= number_format($totalFines, 2) ?></p>
                    <a href="fines.php" class="text-white">View Fines</a>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2 mb-3">
            <div class="card bg-dark text-white">
                <div class="card-body text-center">
                    <h5 class="card-title">Pending Requests</h5>
                    <p class="card-text display-6"><?= $pendingRequests ?></p>
                    <a href="request.php" class="text-white">View Requests</a>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Recent Book Issues</h5>
                    <a href="issues.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Book</th>
                                    <th>Member</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $pdo->query("
                                    SELECT bi.*, b.book_name, m.name as member_name 
                                    FROM book_issues bi
                                    JOIN books b ON bi.book_id = b.book_id
                                    JOIN members m ON bi.member_id = m.id
                                    ORDER BY bi.issue_date DESC LIMIT 5
                                ");
                                while ($issue = $stmt->fetch()): 
                                    $statusClass = '';
                                    if ($issue['status'] == 'Overdue') $statusClass = 'bg-danger';
                                    elseif ($issue['status'] == 'Issued') $statusClass = 'bg-primary';
                                    elseif ($issue['status'] == 'Returned') $statusClass = 'bg-success';
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($issue['book_name']) ?></td>
                                        <td><?= htmlspecialchars($issue['member_name']) ?></td>
                                        <td><?= date('M d, Y', strtotime($issue['due_date'])) ?></td>
                                        <td><span class="badge <?= $statusClass ?>"><?= $issue['status'] ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Pending Book Requests</h5>
                    <a href="request.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Book</th>
                                    <th>Member</th>
                                    <th>Request Date</th>
                                    <th>Expires In</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $pdo->query("
                                    SELECT r.*, b.book_name, m.name as member_name,
                                    TIMESTAMPDIFF(HOUR, NOW(), r.expiry_date) as hours_remaining,
                                    (SELECT COUNT(*) FROM book_issues WHERE member_id = r.member_id AND status = 'Issued') as books_issued,
                                    (SELECT COUNT(*) FROM book_requests WHERE member_id = r.member_id AND status = 'Pending') as pending_requests
                                    FROM book_requests r
                                    JOIN books b ON r.book_id = b.book_id
                                    JOIN members m ON r.member_id = m.id
                                    WHERE r.status = 'Pending'
                                    ORDER BY r.request_date ASC LIMIT 5
                                ");
                                while ($request = $stmt->fetch()): 
                                    $statusBadge = '';
                                    if ($request['books_issued'] >= 5) {
                                        $statusBadge = '<span class="badge bg-danger" title="Member has maximum issued books (5/5)">Max Issued</span>';
                                    } elseif ($request['pending_requests'] >= 5) {
                                        $statusBadge = '<span class="badge bg-warning" title="Member has maximum pending requests (5/5)">Max Requests</span>';
                                    }
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($request['book_name']) ?></td>
                                        <td><?= htmlspecialchars($request['member_name']) ?></td>
                                        <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                                        <td>
                                            <?php if ($request['hours_remaining'] > 0): ?>
                                                <?= floor($request['hours_remaining'] / 24) ?> days, 
                                                <?= $request['hours_remaining'] % 24 ?> hours
                                            <?php else: ?>
                                                <span class="text-danger">Expired</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $statusBadge ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>