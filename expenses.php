<?php
require_once 'auth.php';
requireLogin();
require_once 'db.php';

$userId = currentUserId();
$errors = array();
$success = '';

$categories = array('Food', 'Travel', 'Bills', 'Study', 'Shopping', 'Other');

// Handle POST Actions (Create, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $expenseId = isset($_POST['expense_id']) ? (int)$_POST['expense_id'] : 0;
        $title = isset($_POST['title']) ? trim($_POST['title']) : '';
        $amountRaw = isset($_POST['amount']) ? trim($_POST['amount']) : '';
        $category = isset($_POST['category']) ? trim($_POST['category']) : 'Other';
        $expenseDate = isset($_POST['expense_date']) ? trim($_POST['expense_date']) : '';
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

        if ($title === '' || strlen($title) < 2) {
            $errors[] = "Expense title must be at least 2 characters long.";
        }

        if ($amountRaw === '' || !is_numeric($amountRaw) || (float)$amountRaw <= 0) {
            $errors[] = "Please enter a valid amount greater than 0.";
        }

        if ($category === '' || strlen($category) > 50) {
            $category = 'Other';
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $expenseDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $expenseDate) {
            $errors[] = "Please provide a valid expense date.";
        }

        if (empty($errors)) {
            $amount = round((float)$amountRaw, 2);

            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    "INSERT INTO expenses (user_id, title, amount, category, expense_date, notes)
                     VALUES (:user_id, :title, :amount, :category, :expense_date, :notes)"
                );
                $stmt->execute(array(
                    'user_id' => $userId,
                    'title' => $title,
                    'amount' => $amount,
                    'category' => $category,
                    'expense_date' => $expenseDate,
                    'notes' => $notes,
                ));
                $success = "Expense added successfully.";
            } elseif ($action === 'update' && $expenseId > 0) {
                $stmt = $pdo->prepare(
                    "UPDATE expenses
                     SET title = :title,
                         amount = :amount,
                         category = :category,
                         expense_date = :expense_date,
                         notes = :notes
                     WHERE id = :id AND user_id = :user_id"
                );
                $stmt->execute(array(
                    'title' => $title,
                    'amount' => $amount,
                    'category' => $category,
                    'expense_date' => $expenseDate,
                    'notes' => $notes,
                    'id' => $expenseId,
                    'user_id' => $userId,
                ));
                $success = "Expense updated successfully.";
            }
        }
    } elseif ($action === 'delete') {
        $expenseId = isset($_POST['expense_id']) ? (int)$_POST['expense_id'] : 0;
        if ($expenseId > 0) {
            $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id AND user_id = :user_id");
            $stmt->execute(array(
                'id' => $expenseId,
                'user_id' => $userId,
            ));
            $success = "Expense deleted successfully.";
        }
    }
}

// Search & Filter Inputs
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$categoryFilter = isset($_GET['category']) ? trim($_GET['category']) : 'All';
$fromDate = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$toDate = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';

// Validate optional dates so invalid filter strings don't break SQL
if ($fromDate !== '') {
    $fromObj = DateTime::createFromFormat('Y-m-d', $fromDate);
    if (!$fromObj || $fromObj->format('Y-m-d') !== $fromDate) {
        $fromDate = '';
    }
}
if ($toDate !== '') {
    $toObj = DateTime::createFromFormat('Y-m-d', $toDate);
    if (!$toObj || $toObj->format('Y-m-d') !== $toDate) {
        $toDate = '';
    }
}

// Build Filtered Query
$whereSql = " WHERE user_id = :user_id";
$params = array('user_id' => $userId);

if ($categoryFilter !== '' && $categoryFilter !== 'All') {
    $whereSql .= " AND category = :category";
    $params['category'] = $categoryFilter;
}

if ($fromDate !== '') {
    $whereSql .= " AND expense_date >= :from_date";
    $params['from_date'] = $fromDate;
}

if ($toDate !== '') {
    $whereSql .= " AND expense_date <= :to_date";
    $params['to_date'] = $toDate;
}

if ($search !== '') {
    $whereSql .= " AND (title LIKE :search_title OR notes LIKE :search_notes OR category LIKE :search_cat)";
    $params['search_title'] = '%' . $search . '%';
    $params['search_notes'] = '%' . $search . '%';
    $params['search_cat'] = '%' . $search . '%';
}

// Filtered Total Amount
$sumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) AS filtered_total FROM expenses" . $whereSql);
$sumStmt->execute($params);
$sumRow = $sumStmt->fetch();
$filteredTotal = isset($sumRow['filtered_total']) ? (float)$sumRow['filtered_total'] : 0.00;

// Fetch Filtered Expenses
$listStmt = $pdo->prepare(
    "SELECT id, title, amount, category, expense_date, notes, created_at
     FROM expenses"
     . $whereSql .
     " ORDER BY expense_date DESC, id DESC"
);
$listStmt->execute($params);
$expenses = $listStmt->fetchAll();

// Check if Editing an Expense via ?edit=ID
$editExpense = null;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
if ($editId > 0) {
    $editStmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id AND user_id = :user_id LIMIT 1");
    $editStmt->execute(array(
        'id' => $editId,
        'user_id' => $userId,
    ));
    $editExpense = $editStmt->fetch();
}

// Collect distinct categories for filter dropdown
$catStmt = $pdo->prepare("SELECT DISTINCT category FROM expenses WHERE user_id = :user_id ORDER BY category ASC");
$catStmt->execute(array('user_id' => $userId));
$dbCategories = $catStmt->fetchAll(PDO::FETCH_COLUMN);
$allFilterCategories = array_unique(array_merge($categories, is_array($dbCategories) ? $dbCategories : array()));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expenses - Smart Task &amp; Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .expenses-layout {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 20px;
            align-items: start;
        }
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }
        .filter-bar input,
        .filter-bar select {
            padding: 9px 12px;
            border: 1px solid #e1e6ef;
            border-radius: 8px;
            font-size: 0.9rem;
            background: #ffffff;
        }
        .filter-bar input[type="text"] {
            flex: 1;
            min-width: 170px;
        }
        .filter-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #e1e6ef;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 0.92rem;
        }
        .btn-sm {
            padding: 6px 10px;
            font-size: 0.8rem;
            border-radius: 6px;
        }
        .btn-secondary {
            background: #e2e8f0;
            color: #1e293b;
        }
        .btn-danger {
            background: #dc2626;
            color: #ffffff;
        }
        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .inline-form {
            display: inline;
        }
        .expense-notes {
            display: block;
            font-size: 0.8rem;
            color: #5c687a;
            margin-top: 3px;
        }
        .badge-cat {
            background: #e0e7ff;
            color: #1e40af;
        }
        @media (max-width: 960px) {
            .expenses-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>

    <div class="app-layout">
        <main class="main-content">
            <div class="page-header">
                <div>
                    <h1>Expense Management</h1>
                    <p>Track spending, filter by category or date range, and manage entries.</p>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="expenses-layout">
                <!-- Left Column: Add / Edit Expense Form -->
                <section class="panel">
                    <div class="panel-header">
                        <h2><?php echo $editExpense ? 'Edit Expense' : 'Add Expense'; ?></h2>
                        <?php if ($editExpense): ?>
                            <a href="expenses.php" class="btn btn-secondary btn-sm">Cancel</a>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="expenses.php<?php echo $editExpense ? '?edit=' . (int)$editExpense['id'] : ''; ?>" id="expenseForm">
                        <input type="hidden" name="action" value="<?php echo $editExpense ? 'update' : 'create'; ?>">
                        <?php if ($editExpense): ?>
                            <input type="hidden" name="expense_id" value="<?php echo (int)$editExpense['id']; ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title">Expense Title *</label>
                            <input
                                type="text"
                                id="title"
                                name="title"
                                required
                                value="<?php echo htmlspecialchars($editExpense ? $editExpense['title'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="amount">Amount (&#8377;) *</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                id="amount"
                                name="amount"
                                required
                                value="<?php echo htmlspecialchars($editExpense ? $editExpense['amount'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="category">Category *</label>
                            <?php $currentCat = $editExpense ? $editExpense['category'] : 'Food'; ?>
                            <select id="category" name="category">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"<?php echo ($currentCat === $cat) ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="expense_date">Date *</label>
                            <input
                                type="date"
                                id="expense_date"
                                name="expense_date"
                                required
                                value="<?php echo htmlspecialchars($editExpense ? $editExpense['expense_date'] : date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($editExpense ? $editExpense['notes'] : '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-full">
                            <?php echo $editExpense ? 'Update Expense' : 'Save Expense'; ?>
                        </button>
                    </form>
                </section>

                <!-- Right Column: Search, Filters & Expense List -->
                <section class="panel">
                    <div class="panel-header">
                        <h2>Expense Records (<?php echo count($expenses); ?>)</h2>
                    </div>

                    <form method="GET" action="expenses.php" class="filter-bar">
                        <input
                            type="text"
                            name="search"
                            placeholder="Search title, category, or notes..."
                            value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                        <select name="category">
                            <option value="All"<?php echo ($categoryFilter === 'All') ? ' selected' : ''; ?>>All Categories</option>
                            <?php foreach ($allFilterCategories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"<?php echo ($categoryFilter === $cat) ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <input
                            type="date"
                            name="from_date"
                            title="From Date"
                            value="<?php echo htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                        <input
                            type="date"
                            name="to_date"
                            title="To Date"
                            value="<?php echo htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                        <?php if ($search !== '' || $categoryFilter !== 'All' || $fromDate !== '' || $toDate !== ''): ?>
                            <a href="expenses.php" class="btn btn-secondary btn-sm">Reset</a>
                        <?php endif; ?>
                    </form>

                    <div class="filter-summary">
                        <span>Showing <strong><?php echo count($expenses); ?></strong> expense(s)</span>
                        <span>Filtered Total: <strong>&#8377;<?php echo number_format($filteredTotal, 2); ?></strong></span>
                    </div>

                    <?php if (empty($expenses)): ?>
                        <p class="empty-state">No expenses match your current filters.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Category</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($expenses as $expense): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($expense['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <?php if (!empty($expense['notes'])): ?>
                                                    <span class="expense-notes">
                                                        <?php echo htmlspecialchars($expense['notes'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-cat">
                                                    <?php echo htmlspecialchars($expense['category'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($expense['expense_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><strong>&#8377;<?php echo number_format((float)$expense['amount'], 2); ?></strong></td>
                                            <td>
                                                <div class="action-group">
                                                    <a href="expenses.php?edit=<?php echo (int)$expense['id']; ?>" class="btn btn-secondary btn-sm">Edit</a>

                                                    <form method="POST" action="expenses.php" class="inline-form" onsubmit="return confirm('Delete this expense?');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="expense_id" value="<?php echo (int)$expense['id']; ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

    <script>
        (function () {
            var menuToggle = document.getElementById('menuToggle');
            var sidebar = document.getElementById('sidebar');
            var backdrop = document.getElementById('sidebarBackdrop');

            function closeSidebar() {
                if (sidebar) sidebar.classList.remove('open');
                if (backdrop) backdrop.classList.remove('show');
            }

            if (menuToggle) {
                menuToggle.addEventListener('click', function () {
                    if (sidebar) sidebar.classList.toggle('open');
                    if (backdrop) backdrop.classList.toggle('show');
                });
            }

            if (backdrop) {
                backdrop.addEventListener('click', closeSidebar);
            }
        })();
    </script>
</body>
</html>