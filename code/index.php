<?php
require_once 'database.php';
require_once 'includes_auth.php';

$pageTitle = "Library Management System";
require_once 'includes_header.php';
?>

<div class="hero-section text-center py-5 bg-light mb-5">
    <div class="container">
        <h1 class="display-4">Welcome to Our Library</h1>
        <p class="lead">Discover, Learn, and Grow with Our Collection</p>
        <div class="mt-4">
            <?php if (!isLoggedIn()): ?>
                <a href="login.php" class="btn btn-primary btn-lg">Login</a>
            <?php else: ?>
                <a href="<?php echo isAdmin() ? 'admin_dashboard.php' : 'member_dashboard.php'; ?>" class="btn btn-primary btn-lg me-2">Dashboard</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="container">
    <div class="row">
        <div class="col-md-4 mb-4">
            <div class="card h-100">
                <div class="card-body text-center">
                    <i class="bi bi-book fs-1 text-primary"></i>
                    <h3 class="card-title mt-3">Book Collection</h3>
                    <p class="card-text">Access our extensive collection of books.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card h-100">
                <div class="card-body text-center">
                    <i class="bi bi-search fs-1 text-primary"></i>
                    <h3 class="card-title mt-3">Easy Search</h3>
                    <p class="card-text">Find books quickly with our search system.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card h-100">
                <div class="card-body text-center">
                    <i class="bi bi-clock-history fs-1 text-primary"></i>
                    <h3 class="card-title mt-3">24/7 Access</h3>
                    <p class="card-text">Manage your account anytime, anywhere.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>