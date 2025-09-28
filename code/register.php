<?php
require_once 'database.php';
require_once 'includes_auth.php';

if (isLoggedIn()) {
    header("Location: index.php");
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
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE membership_number = ?");
        $stmt->execute([$membershipNumber]);
        if ($stmt->fetchColumn() == 0) {
            $found = true;
        }
        $attempts++;
    }
    
    return $membershipNumber;
}

// Check and add missing columns to members table
function verifyMembersTableStructure($pdo) {
    $requiredColumns = [
        'membership_type' => "ALTER TABLE members ADD COLUMN membership_type VARCHAR(50) DEFAULT 'Public'",
        'membership_date' => "ALTER TABLE members ADD COLUMN membership_date DATE DEFAULT CURRENT_DATE",
        'status' => "ALTER TABLE members ADD COLUMN status TINYINT(1) DEFAULT 1",
        'max_borrow_limit' => "ALTER TABLE members ADD COLUMN max_borrow_limit INT DEFAULT 5"
    ];
    
    foreach ($requiredColumns as $column => $sql) {
        try {
            $pdo->query("SELECT $column FROM members LIMIT 1");
        } catch (PDOException $e) {
            $pdo->exec($sql);
        }
    }
}

// Verify table structure before processing
verifyMembersTableStructure($pdo);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $confirmPassword = trim($_POST['confirm_password']);
    $mobile = trim($_POST['mobile']);
    $address = trim($_POST['address']);
    
    // Validation
    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
    if (empty($password)) $errors[] = "Password is required";
    if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters";
    if ($password !== $confirmPassword) $errors[] = "Passwords do not match";
    if (empty($mobile)) $errors[] = "Mobile is required";
    if (empty($address)) $errors[] = "Address is required";
    
    // Check if email exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Email already registered";
    }
    
    if (empty($errors)) {
        // Hash password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $membershipNumber = generateMembershipNumber($pdo);
        
        $stmt = $pdo->prepare("INSERT INTO members 
            (name, email, password, mobile, address, membership_number, membership_type, membership_date, status, max_borrow_limit) 
            VALUES (?, ?, ?, ?, ?, ?, 'Public', CURDATE(), 1, 5)");
        
        if ($stmt->execute([$name, $email, $hashedPassword, $mobile, $address, $membershipNumber])) {
            $_SESSION['success_message'] = "Registration successful! Please login.";
            header("Location: login.php");
            exit();
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
    }
}

$pageTitle = "Register";
require_once 'includes_header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow">
                <div class="card-body p-4">
                    <h2 class="card-title text-center mb-4">Register</h2>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <form action="register.php" method="post">
                        <div class="mb-3">
                            <label for="name" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="name" name="name" required 
                                   value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>">
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email" required
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="mobile" class="form-label">Mobile</label>
                            <input type="tel" class="form-control" id="mobile" name="mobile" required
                                   value="<?php echo isset($_POST['mobile']) ? htmlspecialchars($_POST['mobile']) : '' ?>">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Address</label>
                            <textarea class="form-control" id="address" name="address" rows="3" required><?php 
                                echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : '' 
                            ?></textarea>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Register</button>
                        </div>
                    </form>
                    
                    <div class="mt-3 text-center">
                        <p>Already have an account? <a href="login.php">Login here</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>