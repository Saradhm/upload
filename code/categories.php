<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

// Handle category deletion
if (isset($_GET['delete'])) {
    $catId = intval($_GET['delete']);
    try {
        $pdo->beginTransaction();
        
        // Check if the category has books
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM books WHERE cat_id = ?");
        $stmt->execute([$catId]);
        $bookCount = $stmt->fetchColumn();
        
        if ($bookCount > 0) {
            $_SESSION['error_message'] = "Cannot delete category with associated books.";
        } else {
            // Delete the category
            $pdo->prepare("DELETE FROM categories WHERE cat_id = ?")->execute([$catId]);
            $_SESSION['success_message'] = "Category deleted successfully.";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error deleting category: " . $e->getMessage();
    }
    header("Location: categories.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $catId = isset($_POST['cat_id']) ? $_POST['cat_id'] : null;
    $catName = trim($_POST['cat_name']);
    
    // Validation
    $errors = [];
    if (empty($catName)) {
        $errors[] = "Category name is required.";
    }
    
    if (empty($errors)) {
        try {
            if ($catId) {
                // Update existing category (only name can be changed)
                $stmt = $pdo->prepare("UPDATE categories SET cat_name = ? WHERE cat_id = ?");
                $stmt->execute([$catName, $catId]);
                $_SESSION['success_message'] = "Category updated successfully.";
            } else {
                // Add new category with default values (1 day borrowing period)
                $stmt = $pdo->prepare("
                    INSERT INTO categories 
                    (cat_name, borrowing_period, daily_fine) 
                    VALUES (?, 1, 10.00)
                ");
                $stmt->execute([$catName]);
                $_SESSION['success_message'] = "Category added successfully.";
            }
            header("Location: categories.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

// Get category for editing
$editCategory = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE cat_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editCategory = $stmt->fetch();
}

// Get all categories
$search = isset($_GET['search']) ? $_GET['search'] : '';
$query = "SELECT * FROM categories";
if (!empty($search)) {
    $query .= " WHERE cat_name LIKE :search";
}
$query .= " ORDER BY cat_name";
$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%");
}
$stmt->execute();
$categories = $stmt->fetchAll();

$pageTitle = "Manage Categories";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Categories</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5><?= $editCategory ? 'Edit Category' : 'Add New Category' ?></h5>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.location.href='categories.php'">
                    <?= $editCategory ? 'Cancel Edit' : 'Clear Form' ?>
                </button>
            </div>
        </div>
        <div class="card-body">
            <form method="post">
                <?php if ($editCategory): ?>
                    <input type="hidden" name="cat_id" value="<?= htmlspecialchars($editCategory['cat_id']) ?>">
                <?php endif; ?>
                
                <div class="mb-3">
                    <label for="cat_name" class="form-label">Category Name</label>
                    <input type="text" class="form-control" id="cat_name" name="cat_name" 
                           value="<?= $editCategory ? htmlspecialchars($editCategory['cat_name']) : '' ?>" required>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">
                        <?= $editCategory ? 'Update Category' : 'Add Category' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>All Categories</h5>
                <form class="d-flex" method="get" action="categories.php">
                    <input class="form-control me-2" type="search" name="search" placeholder="Search categories..." 
                           value="<?= htmlspecialchars($search) ?>">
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
                            <th>Borrow Days</th>
                            <th>Daily Fine</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($categories)): ?>
                            <tr>
                                <td colspan="6" class="text-center">No categories found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($categories as $category): ?>
                                <tr>
                                    <td><?= htmlspecialchars($category['cat_id']) ?></td>
                                    <td><?= htmlspecialchars($category['cat_name']) ?></td>
                                    <td><?= htmlspecialchars($category['borrowing_period']) ?></td>
                                    <td>Rs. <?= number_format($category['daily_fine'], 2) ?></td>
                                    <td>
                                        <a href="categories.php?edit=<?= htmlspecialchars($category['cat_id']) ?>" class="btn btn-sm btn-primary">Edit</a>
                                        <a href="categories.php?delete=<?= htmlspecialchars($category['cat_id']) ?>" class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this category?')">Delete</a>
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

<?php require_once 'includes_footer.php'; ?>