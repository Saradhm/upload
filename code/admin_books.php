<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotAdmin();

// Handle filter selection
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Handle book deletion
if (isset($_GET['delete'])) {
    $bookId = intval($_GET['delete']);
    try {
        $pdo->beginTransaction();
        
        // Check if book has active issues
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE book_id = ? AND status IN ('Issued', 'Overdue')");
        $stmt->execute([$bookId]);
        $activeIssues = $stmt->fetchColumn();
        
        if ($activeIssues > 0) {
            $_SESSION['error_message'] = "Cannot delete book with active issues";
        } else {
            // Delete book
            $pdo->prepare("DELETE FROM books WHERE book_id = ?")->execute([$bookId]);
            $_SESSION['success_message'] = "Book deleted successfully";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error deleting book: " . $e->getMessage();
    }
    header("Location: admin_books.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $bookId = isset($_POST['book_id']) ? intval($_POST['book_id']) : null;
    $bookName = trim($_POST['book_name']);
    $authorId = intval($_POST['author_id']);
    $catId = intval($_POST['cat_id']);
    $isbn = trim($_POST['isbn']);
    $publisher = trim($_POST['publisher']);
    $shelfLocation = trim($_POST['shelf_location']);
    
    // Validation
    $errors = [];
    if (empty($bookName)) $errors[] = "Book name is required";
    if ($authorId <= 0) $errors[] = "Author is required";
    if ($catId <= 0) $errors[] = "Category is required";
    if (empty($isbn)) $errors[] = "ISBN is required";
    if (empty($publisher)) $errors[] = "Publisher is required";
    if (empty($shelfLocation)) $errors[] = "Shelf location is required";
    
    if (empty($errors)) {
        try {
            // Check for duplicate book (same title and author)
            $checkStmt = $pdo->prepare("
                SELECT COUNT(*) FROM books 
                WHERE book_name = ? AND author_id = ? 
                " . ($bookId ? "AND book_id != ?" : "")
            );
            
            if ($bookId) {
                $checkStmt->execute([$bookName, $authorId, $bookId]);
            } else {
                $checkStmt->execute([$bookName, $authorId]);
            }
            
            $duplicateCount = $checkStmt->fetchColumn();
            
            if ($duplicateCount > 0) {
                $errors[] = "A book with this title and author already exists";
            } else {
                if ($bookId) {
                    // Update book
                    $stmt = $pdo->prepare("
                        UPDATE books SET 
                        book_name = ?, author_id = ?, cat_id = ?, isbn = ?, 
                        publisher = ?, shelf_location = ?
                        WHERE book_id = ?
                    ");
                    $stmt->execute([
                        $bookName, $authorId, $catId, $isbn, 
                        $publisher, $shelfLocation, $bookId
                    ]);
                    $_SESSION['success_message'] = "Book updated successfully";
                } else {
                    // Add new book
                    $stmt = $pdo->prepare("
                        INSERT INTO books (
                            book_name, author_id, cat_id, isbn, 
                            publisher, shelf_location, status
                        ) VALUES (?, ?, ?, ?, ?, ?, 1)
                    ");
                    $stmt->execute([
                        $bookName, $authorId, $catId, $isbn, 
                        $publisher, $shelfLocation
                    ]);
                    $_SESSION['success_message'] = "Book added successfully";
                }
                header("Location: admin_books.php");
                exit();
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $errors[] = "ISBN already exists";
            } else {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Get book for editing
$editBook = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM books WHERE book_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editBook = $stmt->fetch();
}

// Get all authors and categories
$authors = $pdo->query("SELECT * FROM authors ORDER BY author_name")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY cat_name")->fetchAll();

// Base query for books
$query = "
    SELECT b.*, a.author_name, c.cat_name,
    (SELECT COUNT(*) FROM book_issues WHERE book_id = b.book_id AND status IN ('Issued', 'Overdue')) as issued_count
    FROM books b
    JOIN authors a ON b.author_id = a.author_id
    JOIN categories c ON b.cat_id = c.cat_id
";

// Add filter conditions based on selection
switch ($filter) {
    case 'available':
        $query .= " WHERE b.status = 1 AND (SELECT COUNT(*) FROM book_issues WHERE book_id = b.book_id AND status IN ('Issued', 'Overdue')) = 0";
        break;
    case 'issued':
        $query .= " WHERE (SELECT COUNT(*) FROM book_issues WHERE book_id = b.book_id AND status IN ('Issued', 'Overdue')) > 0";
        break;
    // 'all' case doesn't need any additional conditions
}

$query .= " ORDER BY b.book_name";

// Get all books with additional details
$books = $pdo->query($query)->fetchAll();

$pageTitle = "Manage Books";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Manage Books</h2>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger"><?= $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= $error ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-header">
            <h5><?= $editBook ? 'Edit Book' : 'Add New Book' ?></h5>
        </div>
        <div class="card-body">
            <form method="post">
                <?php if ($editBook): ?>
                    <input type="hidden" name="book_id" value="<?= $editBook['book_id'] ?>">
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="book_name" class="form-label">Book Title*</label>
                        <input type="text" class="form-control" id="book_name" name="book_name" 
                               value="<?= $editBook ? htmlspecialchars($editBook['book_name']) : '' ?>" required>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="isbn" class="form-label">ISBN*</label>
                        <input type="text" class="form-control" id="isbn" name="isbn" 
                               value="<?= $editBook ? htmlspecialchars($editBook['isbn']) : '' ?>" required>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="author_id" class="form-label">Author*</label>
                        <select class="form-select" id="author_id" name="author_id" required>
                            <option value="">Select Author</option>
                            <?php foreach ($authors as $author): ?>
                                <option value="<?= $author['author_id'] ?>" 
                                    <?= ($editBook && $editBook['author_id'] == $author['author_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($author['author_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="cat_id" class="form-label">Category*</label>
                        <select class="form-select" id="cat_id" name="cat_id" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= $category['cat_id'] ?>" 
                                    <?= ($editBook && $editBook['cat_id'] == $category['cat_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($category['cat_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="publisher" class="form-label">Publisher*</label>
                        <input type="text" class="form-control" id="publisher" name="publisher" 
                               value="<?= $editBook ? htmlspecialchars($editBook['publisher']) : '' ?>" required>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="shelf_location" class="form-label">Shelf Location*</label>
                        <input type="text" class="form-control" id="shelf_location" name="shelf_location" 
                               value="<?= $editBook ? htmlspecialchars($editBook['shelf_location']) : '' ?>" required>
                    </div>
                </div>
                
                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                    <button type="submit" class="btn btn-primary me-md-2">
                        <?= $editBook ? 'Update Book' : 'Add Book' ?>
                    </button>
                    <?php if ($editBook): ?>
                        <a href="admin_books.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5>All Books</h5>
                <div>
                    <a href="admin_books.php?filter=all" class="btn btn-sm <?= $filter == 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">All Books</a>
                    <a href="admin_books.php?filter=available" class="btn btn-sm <?= $filter == 'available' ? 'btn-success' : 'btn-outline-success' ?>">Available</a>
                    <a href="admin_books.php?filter=issued" class="btn btn-sm <?= $filter == 'issued' ? 'btn-danger' : 'btn-outline-danger' ?>">Issued</a>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Category</th>
                            <th>ISBN</th>
                            <th>Shelf Location</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($books as $book): ?>
                            <tr>
                                <td><?= $book['book_id'] ?></td>
                                <td><?= htmlspecialchars($book['book_name']) ?></td>
                                <td><?= htmlspecialchars($book['author_name']) ?></td>
                                <td><?= htmlspecialchars($book['cat_name']) ?></td>
                                <td><?= htmlspecialchars($book['isbn']) ?></td>
                                <td><?= htmlspecialchars($book['shelf_location']) ?></td>
                                <td>
                                    <?php if ($book['status'] == 1 && $book['issued_count'] == 0): ?>
                                        <span class="badge bg-success">Available</span>
                                    <?php elseif ($book['status'] == 1 && $book['issued_count'] > 0): ?>
                                        <span class="badge bg-warning text-dark">Issued (<?= $book['issued_count'] ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Unavailable</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="admin_books.php?edit=<?= $book['book_id'] ?>" class="btn btn-sm btn-primary">Edit</a>
                                    <a href="admin_books.php?delete=<?= $book['book_id'] ?>" class="btn btn-sm btn-danger delete-btn" onclick="return confirm('Are you sure you want to delete this book?')">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    // Add confirmation for delete action
    document.querySelectorAll('.delete-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
           