<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

$pageTitle = "Manage Members";
include 'includes_header.php';

// Handle member deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $memberId = $_GET['delete'];
    try {
        $pdo->beginTransaction();
        
        // Check if the member has active book issues
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ? AND status = 'Issued'");
        $stmt->execute([$memberId]);
        $activeIssues = $stmt->fetchColumn();
        
        if ($activeIssues > 0) {
            $_SESSION['error_message'] = "Cannot delete member with active book issues.";
        } else {
            // Delete member's book issue history
            $pdo->prepare("DELETE FROM book_issues WHERE member_id = ?")->execute([$memberId]);
            // Delete the member
            $pdo->prepare("DELETE FROM members WHERE id = ?")->execute([$memberId]);
            $_SESSION['success_message'] = "Member deleted successfully.";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error deleting member: " . $e->getMessage();
    }
    header("Location: members.php");
    exit();
}

// Function to generate unique membership number
function generateMembershipNumber($pdo) {
    $prefix = 'LIB';
    $year = date('Y');
    $found = false;
    $attempts = 0;
    
    while (!$found && $attempts < 10) {
        $random = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $membershipNumber = $prefix . $year . $random;
        
        // Check if this number already exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE membership_number = ?");
        $stmt->execute([$membershipNumber]);
        if ($stmt->fetchColumn() == 0) {
            $found = true;
        }
        
        $attempts++;
    }
    
    return $membershipNumber;
}

// Handle form submission for adding/editing members
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $memberId = isset($_POST['member_id']) ? $_POST['member_id'] : null;
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $mobile = trim($_POST['mobile']);
    $address = trim($_POST['address']);
    $password = trim($_POST['password']);
    $confirmPassword = trim($_POST['confirm_password']);
    
    // Validate inputs
    $errors = [];
    if (empty($name)) $errors[] = "Name is required.";
    if (empty($email)) $errors[] = "Email is required.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format.";
    if (empty($mobile)) $errors[] = "Mobile number is required.";
    if (empty($address)) $errors[] = "Address is required.";
    
    // Only validate password if adding new member or changing password
    if (!$memberId || !empty($password)) {
        if (empty($password)) $errors[] = "Password is required.";
        if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters.";
        if ($password !== $confirmPassword) $errors[] = "Passwords do not match.";
    }
    
    // Check if email already exists (for new members or when changing email)
    if (!$memberId || ($memberId && $email != $_POST['current_email'])) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = "Email already registered.";
        }
    }
    
    if (empty($errors)) {
        try {
            if ($memberId) {
                // Update existing member
                if (!empty($password)) {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        UPDATE members SET 
                        name = ?, email = ?, mobile = ?, address = ?, password = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $name, $email, $mobile, $address, $hashedPassword, $memberId
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE members SET 
                        name = ?, email = ?, mobile = ?, address = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $name, $email, $mobile, $address, $memberId
                    ]);
                }
                $_SESSION['success_message'] = "Member updated successfully.";
            } else {
                // Add new member - generate membership number automatically
                $membershipNumber = generateMembershipNumber($pdo);
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO members 
                    (name, email, password, mobile, address, membership_number, membership_date) 
                    VALUES (?, ?, ?, ?, ?, ?, CURDATE())
                ");
                $stmt->execute([
                    $name, $email, $hashedPassword, $mobile, $address, 
                    $membershipNumber
                ]);
                $_SESSION['success_message'] = "Member added successfully with membership number: $membershipNumber";
            }
            header("Location: members.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

// Get member details for editing
$editMember = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM members WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $editMember = $stmt->fetch();
}

// Get all members for listing
$search = isset($_GET['search']) ? $_GET['search'] : '';
$query = "SELECT * FROM members";
if (!empty($search)) {
    $query .= " WHERE name LIKE :search OR email LIKE :search OR mobile LIKE :search OR membership_number LIKE :search";
}
$query .= " ORDER BY name";
$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%");
}
$stmt->execute();
$members = $stmt->fetchAll();
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Members</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5><?php echo $editMember ? 'Edit Member' : 'Add New Member'; ?></h5>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.location.href='members.php'">
                    <?php echo $editMember ? 'Cancel Edit' : 'Clear Form'; ?>
                </button>
            </div>
        </div>
        <div class="card-body">
            <form action="members.php" method="post">
                <?php if ($editMember): ?>
                    <input type="hidden" name="member_id" value="<?php echo htmlspecialchars($editMember['id']); ?>">
                    <input type="hidden" name="current_email" value="<?php echo htmlspecialchars($editMember['email']); ?>">
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="name" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="name" name="name" 
                               value="<?php echo $editMember ? htmlspecialchars($editMember['name']) : ''; ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?php echo $editMember ? htmlspecialchars($editMember['email']) : ''; ?>" required>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="mobile" class="form-label">Mobile Number</label>
                        <input type="tel" class="form-control" id="mobile" name="mobile" 
                               value="<?php echo $editMember ? htmlspecialchars($editMember['mobile']) : ''; ?>" required>
                    </div>
                
                <div class="mb-3">
                    <label for="address" class="form-label">Address</label>
                    <textarea class="form-control" id="address" name="address" rows="2" required><?php 
                        echo $editMember ? htmlspecialchars($editMember['address']) : ''; 
                    ?></textarea>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="password" class="form-label"><?php echo $editMember ? 'New ' : ''; ?>Password</label>
                        <input type="password" class="form-control" id="password" name="password" 
                               <?php echo !$editMember ? 'required' : ''; ?>>
                        <?php if ($editMember): ?>
                            <div class="form-text">Leave blank to keep current password</div>
                        <?php else: ?>
                            <div class="form-text">Minimum 6 characters</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="confirm_password" class="form-label">Confirm Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                               <?php echo !$editMember ? 'required' : ''; ?>>
                    </div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editMember ? 'Update Member' : 'Add Member'; ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>All Members</h5>
                <form class="d-flex" method="get" action="members.php">
                    <input class="form-control me-2" type="search" name="search" placeholder="Search members..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button class="btn btn-outline-success" type="submit">Search</button>
                </form>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Mobile</th>
                            <th>Membership No.</th>
                            <th>Joined Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($members)): ?>
                            <tr>
                                <td colspan="7" class="text-center">No members found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($members as $member): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($member['id']); ?></td>
                                    <td><?php echo htmlspecialchars($member['name']); ?></td>
                                    <td><?php echo htmlspecialchars($member['email']); ?></td>
                                    <td><?php echo htmlspecialchars($member['mobile']); ?></td>
                                    <td><?php echo htmlspecialchars($member['membership_number']); ?></td>
                                    <td><?php echo htmlspecialchars($member['membership_date']); ?></td>
                                    <td>
                                        <a href="members.php?edit=<?php echo htmlspecialchars($member['id']); ?>" class="btn btn-sm btn-primary">Edit</a>
                                        <a href="members.php?delete=<?php echo htmlspecialchars($member['id']); ?>" class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this member?')">Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes_footer.php'; ?>