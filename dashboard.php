<?php
require_once 'auth.php';
requireLogin();
require_once 'db.php';

$userId = currentUserId();
$userName = currentUserName();

// Total & Completed Tasks Count
$taskStatsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_tasks,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks
     FROM tasks
     WHERE user_id = :user_id"
);
$taskStatsStmt->execute(array('user_id' => $userId));
$taskStats = $taskStatsStmt->fetch();

$totalTasks = isset($taskStats['total_tasks']) ? (int)$taskStats['total_tasks'] : 0;
$completedTasks = isset($taskStats['completed_tasks']) ? (int)$taskStats['completed_tasks'] : 0;
$pendingTasks = max(0, $totalTasks - $completedTasks);

// Total Expenses
$expenseSumStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) AS total_expenses
     FROM expenses
     WHERE user_id = :user_id"
);
$expenseSumStmt->execute(array('user_id' => $userId));
$expenseRow = $expenseSumStmt->fetch();
$totalExpenses = isset($expenseRow['total_expenses']) ? (float)$expenseRow['total_expenses'] : 0.00;

// Recent Tasks (Latest 5)
$recentTasksStmt = $pdo->prepare(
    "SELECT id, title, priority, due_date, status
     FROM tasks
     WHERE user_id = :user_id
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
);
$recentTasksStmt->execute(array('user_id' => $userId));
$recentTasks = $recentTasksStmt->fetchAll();

// Recent Expenses (Latest 5)
$recentExpensesStmt = $pdo->prepare(
    "SELECT id, title, amount, category, expense_date
     FROM expenses
     WHERE user_id = :user_id
     ORDER BY expense_date DESC, id DESC
     LIMIT 5"
);
$recentExpensesStmt->execute(array('user_id' => $userId));
$recentExpenses = $recentExpensesStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Smart Task &amp; Expense Manager</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'sidebar.php'; ?>

    <div class="app-layout">
        <main class="main-content">
            <div class="page-header">
                <div>
                    <h1>Welcome back, <?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?>!</h1>
                    <p>Here is a quick overview of your tasks, completion progress, and spending.</p>
                </div>
                <div>
                    <a href="tasks.php" class="btn btn-primary">+ Manage Tasks</a>
                </div>
            </div>

            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total Tasks</div>
                    <div class="stat-value"><?php echo $totalTasks; ?></div>
                    <div class="stat-note"><?php echo $pendingTasks; ?> pending</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Completed Tasks</div>
                    <div class="stat-value"><?php echo $completedTasks; ?></div>
                    <div class="stat-note">Marked as completed</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Total Expenses</div>
                    <div class="stat-value">&#8377;<?php echo number_format($totalExpenses, 2); ?></div>
                    <div class="stat-note">All recorded expenses</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Recent Activity</div>
                    <div class="stat-value"><?php echo count($recentTasks) + count($recentExpenses); ?></div>
                    <div class="stat-note">Latest task &amp; expense items</div>
                </div>
            </section>

            <section class="dashboard-grid">
                <div class="panel">
                    <div class="panel-header">
                        <h2>Recent Tasks</h2>
                        <a href="tasks.php">View All</a>
                    </div>
                    <?php if (empty($recentTasks)): ?>
                        <p class="empty-state">No tasks added yet. Start by creating a task.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Priority</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentTasks as $task): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($task['priority'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($task['due_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <span class="badge <?php echo ($task['status'] === 'Completed') ? 'badge-completed' : 'badge-pending'; ?>">
                                                    <?php echo htmlspecialchars($task['status'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="panel-header">
                        <h2>Recent Expenses</h2>
                        <a href="expenses.php">View All</a>
                    </div>
                    <?php if (empty($recentExpenses)): ?>
                        <p class="empty-state">No expenses recorded yet. Add your first expense.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Category</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentExpenses as $expense): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($expense['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($expense['category'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($expense['expense_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><strong>&#8377;<?php echo number_format((float)$expense['amount'], 2); ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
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