<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotMember();

$memberId = $_SESSION['user_id'];
$errors = [];

// Get member details first
$stmt = $pdo->prepare("SELECT * FROM members WHERE id = ?");
$stmt->execute([$memberId]);
$member = $stmt->fetch();

if (!$member) {
    die("Member not found");
}

// Handle profile update form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['name'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $mobile = trim($_POST['mobile']);
    $address = trim($_POST['address']);
    
    // Validation
    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
    if (empty($mobile)) $errors[] = "Mobile is required";
    if (empty($address)) $errors[] = "Address is required";
    
    // Check if email exists (if changed)
    if ($email != $_POST['current_email']) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE email = ? AND id != ?");
        $stmt->execute([$email, $memberId]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = "Email already registered";
        }
    }
    
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                UPDATE members SET 
                name = ?, email = ?, mobile = ?, address = ?
                WHERE id = ?
            ");
            $stmt->execute([$name, $email, $mobile, $address, $memberId]);
            
            // Update session data
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            
            $_SESSION['success_message'] = "Profile updated successfully";
            header("Location: profile.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

// Handle password change form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['password'])) {
    $password = trim($_POST['password']);
    $confirmPassword = trim($_POST['confirm_password']);
    
    // Validation
    if (empty($password)) $errors[] = "Password is required";
    if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters";
    if ($password !== $confirmPassword) $errors[] = "Passwords do not match";
    
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("UPDATE members SET password = ? WHERE id = ?");
            $stmt->execute([$password, $memberId]);
            
            $_SESSION['success_message'] = "Password changed successfully";
            header("Location: profile.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

$pageTitle = "My Profile";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">My Profile</h2>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $error): ?>
                <p><?= htmlspecialchars($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Profile Information</h5>
                </div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="current_email" value="<?= htmlspecialchars($member['email']) ?>">
                        
                        <div class="mb-3">
                            <label for="name" class="form-label">Full Name*</label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?= htmlspecialchars($member['name']) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="email" class="form-label">Email*</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?= htmlspecialchars($member['email']) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="mobile" class="form-label">Mobile*</label>
                            <input type="tel" class="form-control" id="mobile" name="mobile" 
                                   value="<?= htmlspecialchars($member['mobile']) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="address" class="form-label">Address*</label>
                            <textarea class="form-control" id="address" name="address" rows="3" required><?= 
                                htmlspecialchars($member['address']) 
                            ?></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Membership Number</label>
                            <p class="form-control-static"><?= htmlspecialchars($member['membership_number']) ?></p>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Membership Date</label>
                            <p class="form-control-static"><?= date('M d, Y', strtotime($member['membership_date'])) ?></p>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Update Profile</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Change Password</h5>
                </div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="current_email" value="<?= htmlspecialchars($member['email']) ?>">
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">New Password*</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password*</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Change Password</button>
                        </div>
                    </form>
                </div>
            </div>
            
            <div class="card mt-4">
                <div class="card-header">
                    <h5>Account Status</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <p class="form-control-static">
                            <span class="badge bg-<?= $member['status'] ? 'success' : 'danger' ?>">
                                <?= $member['status'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </p>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Borrowing Limit</label>
                        <p class="form-control-static">
                            <?= $member['max_books_per_member'] ?> books at a time
                        </p>
                    </div>
                    
                    <?php if (!hasUnpaidFines($memberId, $pdo) && !hasOverdueBooks($memberId, $pdo)): ?>
                        <div class="alert alert-success">
                            Your account is in good standing
                        </div>
                    <?php else: ?>
                        <div class="alert alert-danger">
                            <?php if (hasUnpaidFines($memberId, $pdo)): ?>
                                You have unpaid fines. Please pay them at the library counter.
                            <?php endif; ?>
                            <?php if (hasOverdueBooks($memberId, $pdo)): ?>
                                You have overdue books. Please return them as soon as possible.
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>