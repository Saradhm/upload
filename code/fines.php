<?php
require_once 'database.php';
require_once 'includes_auth.php';

// Enable error reporting for debugging (comment out in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

redirectIfNotAdmin();

$dailyFineRate = getSetting('daily_fine_rate', $pdo);

// Handle fine payment
if (isset($_GET['pay'])) {
    $fineId = intval($_GET['pay']);
    $amount = isset($_GET['amount']) ? floatval($_GET['amount']) : 0;
    
    try {
        $pdo->beginTransaction();
        
        // 1. Get fine details
        $stmt = $pdo->prepare("SELECT * FROM fines WHERE fine_id = ?");
        $stmt->execute([$fineId]);
        $fine = $stmt->fetch();
        
        if (!$fine) {
            $_SESSION['error_message'] = "Fine record not found";
        } elseif ($amount <= 0) {
            $_SESSION['error_message'] = "Payment amount must be greater than 0";
        } elseif ($amount > ($fine['amount'] - $fine['paid_amount'])) {
            $_SESSION['error_message'] = "Payment amount cannot exceed remaining balance";
        } else {
            $newPaidAmount = $fine['paid_amount'] + $amount;
            $status = ($newPaidAmount >= $fine['amount']) ? 'Paid' : 'Partially Paid';
            
            // 2. Update fine record
            $stmt = $pdo->prepare("
                UPDATE fines SET 
                paid_amount = ?,
                paid_date = CURDATE(),
                status = ?
                WHERE fine_id = ?
            ");
            $stmt->execute([$newPaidAmount, $status, $fineId]);
            
            // 3. Update book issue if fully paid
            if ($status == 'Paid') {
                $stmt = $pdo->prepare("
                    UPDATE book_issues SET status = 'Returned' 
                    WHERE issue_id = ? AND status = 'Overdue'
                ");
                $stmt->execute([$fine['issue_id']]);
            }
            
            $_SESSION['success_message'] = "Payment of Rs. " . number_format($amount, 2) . " recorded successfully";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error recording payment: " . $e->getMessage();
        error_log("Fine Payment Error: " . $e->getMessage());
    }
    
    header("Location: fines.php");
    exit();
}

// Get all fines with filters
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'pending';
$query = "
    SELECT f.*, m.name as member_name, m.membership_number, 
    b.book_name, bi.issue_date, bi.due_date, bi.return_date,
    (f.amount - f.paid_amount) as remaining_amount
    FROM fines f
    JOIN members m ON f.member_id = m.id
    JOIN book_issues bi ON f.issue_id = bi.issue_id
    JOIN books b ON bi.book_id = b.book_id
";

if ($statusFilter == 'pending') {
    $query .= " WHERE f.status IN ('Pending', 'Partially Paid')";
} elseif ($statusFilter == 'paid') {
    $query .= " WHERE f.status = 'Paid'";
} elseif ($statusFilter != 'all') {
    $query .= " WHERE f.status = :status";
}

$query .= " ORDER BY f.fine_date DESC";

$stmt = $pdo->prepare($query);

if ($statusFilter != 'all' && !in_array($statusFilter, ['pending', 'paid'])) {
    $stmt->bindValue(':status', $statusFilter);
}

$stmt->execute();
$fines = $stmt->fetchAll();

$pageTitle = "Manage Fines";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Fines</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?= $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>Fine Records</h5>
                <div class="btn-group">
                    <a href="fines.php?status=all" class="btn btn-sm btn-outline-secondary <?= $statusFilter == 'all' ? 'active' : '' ?>">All</a>
                    <a href="fines.php?status=pending" class="btn btn-sm btn-outline-danger <?= $statusFilter == 'pending' ? 'active' : '' ?>">Pending</a>
                    <a href="fines.php?status=paid" class="btn btn-sm btn-outline-success <?= $statusFilter == 'paid' ? 'active' : '' ?>">Paid</a>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fine ID</th>
                            <th>Member</th>
                            <th>Book</th>
                            <th>Fine Date</th>
                            <th>Amount</th>
                            <th>Paid</th>
                            <th>Remaining</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fines as $fine): 
                            $statusClass = '';
                            if ($fine['status'] == 'Pending') $statusClass = 'bg-danger';
                            elseif ($fine['status'] == 'Partially Paid') $statusClass = 'bg-warning text-dark';
                            elseif ($fine['status'] == 'Paid') $statusClass = 'bg-success';
                        ?>
                            <tr>
                                <td><?= $fine['fine_id'] ?></td>
                                <td>
                                    <?= htmlspecialchars($fine['member_name']) ?>
                                    <small class="text-muted d-block"><?= $fine['membership_number'] ?></small>
                                </td>
                                <td><?= htmlspecialchars($fine['book_name']) ?></td>
                                <td><?= date('M d, Y', strtotime($fine['fine_date'])) ?></td>
                                <td>Rs. <?= number_format($fine['amount'], 2) ?></td>
                                <td>Rs. <?= number_format($fine['paid_amount'], 2) ?></td>
                                <td>Rs. <?= number_format($fine['remaining_amount'], 2) ?></td>
                                <td>
                                    <span class="badge <?= $statusClass ?>">
                                        <?= $fine['status'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($fine['status'] != 'Paid'): ?>
                                        <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#payModal" 
                                                data-fine-id="<?= $fine['fine_id'] ?>" 
                                                data-remaining="<?= $fine['remaining_amount'] ?>">
                                            Record Payment
                                        </button>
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

<!-- Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1" aria-labelledby="payModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="payModalLabel">Record Fine Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="fines.php" method="get">
                <input type="hidden" name="pay" id="payFineId" value="">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="paymentAmount" class="form-label">Payment Amount (Rs.)</label>
                        <input type="number" class="form-control" id="paymentAmount" name="amount" step="0.01" min="0.01" required>
                        <div class="form-text">Remaining amount: Rs. <span id="remainingAmount">0.00</span></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var payModal = document.getElementById('payModal');
    payModal.addEventListener('show.bs.modal', function(event) {
        var button = event.relatedTarget;
        var fineId = button.getAttribute('data-fine-id');
        var remaining = button.getAttribute('data-remaining');
        
        document.getElementById('payFineId').value = fineId;
        document.getElementById('paymentAmount').max = remaining;
        document.getElementById('paymentAmount').value = remaining;
        document.getElementById('remainingAmount').textContent = remaining;
    });
});
</script>

<?php require_once 'includes_footer.php'; ?>