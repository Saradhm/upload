    </div>
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5>Library Management System</h5>
                    <p>A complete solution for managing library operations.</p>
                </div>
                <div class="col-md-3">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="index.php" class="text-white">Home</a></li>
                        <?php if (isLoggedIn()): ?>
                            <li><a href="<?php echo isAdmin() ? 'admin_dashboard.php' : 'member_dashboard.php'; ?>" class="text-white">Dashboard</a></li>
                        <?php else: ?>
                            <li><a href="login.php" class="text-white">Login</a></li>
                            <li><a href="register.php" class="text-white">Register</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h5>Contact Us</h5>
                    <address>
                        Polgahawela<br>
                        Kegalle Hwy, Sri Lanka<br>
                        <i class="bi bi-telephone"></i> +94 11 2345678<br>
                        <i class="bi bi-envelope"></i> info@library.lk
                    </address>
                </div>
            </div>
            <hr>
            <div class="text-center">
                <p>&copy; <?php echo date('Y'); ?> Library Management System</p>
            </div>
        </div>
    </footer>
    <script src="script.js"></script>
</body>
</html>