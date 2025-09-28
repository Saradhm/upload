<?php
require_once 'database.php';
require_once 'includes_auth.php';

redirectIfNotMember();

$memberId = $_SESSION['user_id'];

// Search functionality
$search = isset($_GET['search']) ? $_GET['search'] : '';
$categoryFilter = isset($_GET['category']) ? intval($_GET['category']) : 0;
$authorFilter = isset($_GET['author']) ? intval($_GET['author']) : 0;

$query = "SELECT b.*, a.author_name, c.cat_name, c.borrowing_period, c.daily_fine 
          FROM books b 
          JOIN authors a ON b.author_id = a.author_id 
          JOIN categories c ON b.cat_id = c.cat_id
          WHERE b.status = 1";

$params = [];

if (!empty($search)) {
    $query .= " AND (b.book_name LIKE ? OR a.author_name LIKE ? OR b.isbn LIKE ? OR b.publisher LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

if ($categoryFilter > 0) {
    $query .= " AND b.cat_id = ?";
    $params[] = $categoryFilter;
}

if ($authorFilter > 0) {
    $query .= " AND b.author_id = ?";
    $params[] = $authorFilter;
}

$query .= " ORDER BY b.book_name";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Get all categories and authors for filters
$categories = $pdo->query("SELECT * FROM categories ORDER BY cat_name")->fetchAll();
$authors = $pdo->query("SELECT * FROM authors ORDER BY author_name")->fetchAll();

// Check if member can borrow more books
$canBorrow = canBorrowMoreBooks($memberId, $pdo);
$hasOverdue = hasOverdueBooks($memberId, $pdo);
$hasUnpaidFines = hasUnpaidFines($memberId, $pdo);

$pageTitle = "Browse Books";
require_once 'includes_header.php';
?>

<div class="container mt-4">
    <h2 class="mb-4">Browse Books</h2>
    
    <?php if (!$canBorrow): ?>
        <div class="alert alert-warning">
            You have reached your maximum borrowing limit. Please return some books to borrow more.
        </div>
    <?php endif; ?>
    
    <?php if ($hasOverdue): ?>
        <div class="alert alert-danger">
            You have overdue books. Please return them as soon as possible to avoid additional fines.
        </div>
    <?php endif; ?>
    
    <?php if ($hasUnpaidFines): ?>
        <div class="alert alert-danger">
            You have unpaid fines. Please pay them at the library counter to continue borrowing books.
        </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-body">
            <form method="get" action="books.php" class="row g-3">
                <div class="col-md-4">
                    <input type="text" class="form-control" name="search" placeholder="Search books..." 
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-3">
                    <select class="form-select" name="category">
                        <option value="0">All Categories</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= $category['cat_id'] ?>" 
                                <?= $categoryFilter == $category['cat_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($category['cat_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select class="form-select" name="author">
                        <option value="0">All Authors</option>
                        <?php foreach ($authors as $author): ?>
                            <option value="<?= $author['author_id'] ?>" 
                                <?= $authorFilter == $author['author_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($author['author_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Search</button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            <h5>Available Books</h5>
        </div>
        <div class="card-body">
            <?php if (empty($books)): ?>
                <div class="alert alert-info">No books found matching your criteria.</div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-md-3 g-4">
                    <?php foreach ($books as $book): ?>
                        <div class="col">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h5 class="card-title"><?= htmlspecialchars($book['book_name']) ?></h5>
                                    <h6 class="card-subtitle mb-2 text-muted"><?= htmlspecialchars($book['author_name']) ?></h6>
                                    <p class="card-text">
                                        <span class="badge bg-secondary"><?= htmlspecialchars($book['cat_name']) ?></span>
                                    </p>
                                    <ul class="list-group list-group-flush mb-3">
                                        <li class="list-group-item">
                                            <strong>ISBN:</strong> <?= htmlspecialchars($book['isbn']) ?>
                                        </li>
                                        <li class="list-group-item">
                                            <strong>Publisher:</strong> <?= htmlspecialchars($book['publisher']) ?>
                                        </li>
                                        <li class="list-group-item">
                                            <strong>Borrow Period:</strong> <?= $book['borrowing_period'] ?> days
                                        </li>
                                        <li class="list-group-item">
                                            <strong>Daily Fine:</strong> Rs. <?= number_format($book['daily_fine'], 2) ?>
                                        </li>
                                    </ul>
                                </div>
                                <div class="card-footer bg-transparent">
                                    <?php if ($canBorrow && !$hasOverdue && !$hasUnpaidFines): ?>
                                        <a href="request.php?book_id=<?= $book['book_id'] ?>" class="btn btn-primary w-100">
                                            Request Book
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-secondary w-100" disabled>
                                            <?php if (!$canBorrow): ?>
                                                Borrowing Limit Reached
                                            <?php elseif ($hasOverdue): ?>
                                                Overdue Books Exist
                                            <?php elseif ($hasUnpaidFines): ?>
                                                Unpaid Fines Exist
                                            <?php endif; ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once 'includes_footer.php'; ?>