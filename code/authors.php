<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

$pageTitle = "Manage Authors";
include 'includes_header.php';

// Handle author deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $authorId = $_GET['delete'];
    try {
        $pdo->beginTransaction();
        
        // Check if the author has books
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM books WHERE author_id = ?");
        $stmt->execute([$authorId]);
        $bookCount = $stmt->fetchColumn();
        
        if ($bookCount > 0) {
            $_SESSION['error_message'] = "Cannot delete author with associated books.";
        } else {
            // Delete the author
            $pdo->prepare("DELETE FROM authors WHERE author_id = ?")->execute([$authorId]);
            $_SESSION['success_message'] = "Author deleted successfully.";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error deleting author: " . $e->getMessage();
    }
    header("Location: authors.php");
    exit();
}

// Handle form submission for adding/editing authors
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $authorId = isset($_POST['author_id']) ? $_POST['author_id'] : null;
    $authorName = trim($_POST['author_name']);
    
    // Validate inputs
    $errors = [];
    if (empty($authorName)) $errors[] = "Author name is required.";
    
    if (empty($errors)) {
        try {
            if ($authorId) {
                // Update existing author
                $stmt = $pdo->prepare("UPDATE authors SET author_name = ? WHERE author_id = ?");
                $stmt->execute([$authorName, $authorId]);
                $_SESSION['success_message'] = "Author updated successfully.";
            } else {
                // Add new author
                $stmt = $pdo->prepare("INSERT INTO authors (author_name) VALUES (?)");
                $stmt->execute([$authorName]);
                $_SESSION['success_message'] = "Author added successfully.";
            }
            header("Location: authors.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

// Get author details for editing
$editAuthor = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM authors WHERE author_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editAuthor = $stmt->fetch();
}

// Get all authors for listing
$search = isset($_GET['search']) ? $_GET['search'] : '';
$query = "SELECT * FROM authors";
if (!empty($search)) {
    $query .= " WHERE author_name LIKE :search";
}
$query .= " ORDER BY author_name";
$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%");
}
$stmt->execute();
$authors = $stmt->fetchAll();
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Authors</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5><?php echo $editAuthor ? 'Edit Author' : 'Add New Author'; ?></h5>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.location.href='authors.php'">
                    <?php echo $editAuthor ? 'Cancel Edit' : 'Clear Form'; ?>
                </button>
            </div>
        </div>
        <div class="card-body">
            <form action="authors.php" method="post">
                <?php if ($editAuthor): ?>
                    <input type="hidden" name="author_id" value="<?php echo $editAuthor['author_id']; ?>">
                <?php endif; ?>
                
                <div class="mb-3">
                    <label for="author_name" class="form-label">Author Name</label>
                    <input type="text" class="form-control" id="author_name" name="author_name" 
                           value="<?php echo $editAuthor ? htmlspecialchars($editAuthor['author_name']) : ''; ?>" required>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editAuthor ? 'Update Author' : 'Add Author'; ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>All Authors</h5>
                <form class="d-flex" method="get" action="authors.php">
                    <input class="form-control me-2" type="search" name="search" placeholder="Search authors..." 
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
                            <th>Author Name</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($authors)): ?>
                            <tr>
                                <td colspan="3" class="text-center">No authors found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($authors as $author): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($author['author_id']); ?></td>
                                    <td><?php echo htmlspecialchars($author['author_name']); ?></td>
                                    <td>
                                        <a href="authors.php?edit=<?php echo $author['author_id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                                        <a href="authors.php?delete=<?php echo $author['author_id']; ?>" class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this author?')">Delete</a>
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