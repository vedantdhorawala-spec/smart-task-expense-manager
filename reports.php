<?php
require_once 'auth.php';
requireLogin();
require_once 'db.php';

$userId = currentUserId();

// Optional Date Range Filter for Expenses
$fromDate = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$toDate = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';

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

// Build Expense Filter Clause
$expWhere = " WHERE user_id = :user_id";
$expParams = array('user_id' => $userId);

if ($fromDate !== '') {
    $expWhere .= " AND expense_date >= :from_date";
    $expParams['from_date'] = $fromDate;
}

if ($toDate !== '') {
    $expWhere .= " AND expense_date <= :to_date";
    $expParams['to_date'] = $toDate;
}

// Handle CSV Export (?export=csv) before any HTML output
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csvStmt = $pdo->prepare(
        "SELECT id, title, category, expense_date, amount, notes
         FROM expenses"
         . $expWhere .
         " ORDER BY expense_date DESC, id DESC"
    );
    $csvStmt->execute($expParams);
    $csvRows = $csvStmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="expenses-report-' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    if ($output !== false) {
        fputcsv($output, array('ID', 'Title', 'Category', 'Date', 'Amount', 'Notes'));
        foreach ($csvRows as $row) {
            fputcsv($output, array(
                $row['id'],
                $row['title'],
                $row['category'],
                $row['expense_date'],
                number_format((float)$row['amount'], 2, '.', ''),
                $row['notes'],
            ));
        }
        fclose($output);
    }
    exit;
}

// Task Summary Counts
$taskStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_tasks,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_tasks
     FROM tasks
     WHERE user_id = :user_id"
);
$taskStmt->execute(array('user_id' => $userId));
$taskSummary = $taskStmt->fetch();

$totalTasks = isset($taskSummary['total_tasks']) ? (int)$taskSummary['total_tasks'] : 0;
$completedTasks = isset($taskSummary['completed_tasks']) ? (int)$taskSummary['completed_tasks'] : 0;
$pendingTasks = isset($taskSummary['pending_tasks']) ? (int)$taskSummary['pending_tasks'] : 0;
$completionRate = ($totalTasks > 0) ? round(($completedTasks / $totalTasks) * 100) : 0;

// Overall & Filtered Expense Totals
$totalExpStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) AS total_amount, COUNT(*) AS entry_count
     FROM expenses"
     . $expWhere
);
$totalExpStmt->execute($expParams);
$expSummary = $totalExpStmt->fetch();

$totalExpenseAmount = isset($expSummary['total_amount']) ? (float)$expSummary['total_amount'] : 0.00;
$totalExpenseCount = isset($expSummary['entry_count']) ? (int)$expSummary['entry_count'] : 0;

// Category Breakdown Query
$catStmt = $pdo->prepare(
    "SELECT
        category,
        COUNT(*) AS item_count,
        COALESCE(SUM(amount), 0) AS category_total
     FROM expenses"
     . $expWhere .
     " GROUP BY category
     ORDER BY category_total DESC, category ASC"
);
$catStmt->execute($expParams);
$categoryBreakdown = $catStmt->fetchAll();

// Build CSV Download URL keeping any active date filters
$csvQuery = array('export' => 'csv');
if ($fromDate !== '') {
    $csvQuery['from_date'] = $fromDate;
}
if ($toDate !== '') {
    $csvQuery['to_date'] = $toDate;
}
$csvUrl = 'reports.php?' . http_build_query($csvQuery);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Smart Task &amp; Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .header-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .btn-success {
            background: #16a34a;
            color: #ffffff;
        }
        .btn-secondary {
            background: #e2e8f0;
            color: #1e293b;
        }
        .btn-sm {
            padding: 8px 12px;
            font-size: 0.85rem;
        }
        .filter-card {
            background: #ffffff;
            border: 1px solid #e1e6ef;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 22px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
        }
        .filter-row {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 12px;
        }
        .filter-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .filter-field label {
            font-size: 0.82rem;
            font-weight: 600;
            color: #5c687a;
        }
        .filter-field input[type="date"] {
            padding: 8px 11px;
            border: 1px solid #e1e6ef;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        .progress-bar-wrap {
            width: 100%;
            height: 8px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 6px;
        }
        .progress-bar-fill {
            height: 100%;
            background: #2563eb;
        }
        .badge-cat {
            background: #e0e7ff;
            color: #1e40af;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>

    <div class="app-layout">
        <main class="main-content">
            <div class="page-header">
                <div>
                    <h1>Reports &amp; Summary</h1>
                    <p>Review your task progress, expense totals, category breakdown, and export CSV.</p>
                </div>
                <div class="header-actions">
                    <a href="<?php echo htmlspecialchars($csvUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-success">Export Expenses CSV</a>
                </div>
            </div>

            <!-- Expense Date Range Filter -->
            <section class="filter-card">
                <form method="GET" action="reports.php" class="filter-row">
                    <div class="filter-field">
                        <label for="from_date">Expense From Date</label>
                        <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="filter-field">
                        <label for="to_date">Expense To Date</label>
                        <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Apply Filter</button>
                    <?php if ($fromDate !== '' || $toDate !== ''): ?>
                        <a href="reports.php" class="btn btn-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </section>

            <!-- Summary Cards -->
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total Expenses</div>
                    <div class="stat-value">&#8377;<?php echo number_format($totalExpenseAmount, 2); ?></div>
                    <div class="stat-note">Across <?php echo $totalExpenseCount; ?> expense item(s)</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Total Tasks</div>
                    <div class="stat-value"><?php echo $totalTasks; ?></div>
                    <div class="stat-note">Completion rate: <?php echo $completionRate; ?>%</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Completed Tasks</div>
                    <div class="stat-value"><?php echo $completedTasks; ?></div>
                    <div class="stat-note">Finished tasks</div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Pending Tasks</div>
                    <div class="stat-value"><?php echo $pendingTasks; ?></div>
                    <div class="stat-note">Remaining tasks</div>
                </div>
            </section>

            <!-- Breakdown Panels -->
            <section class="dashboard-grid">
                <div class="panel">
                    <div class="panel-header">
                        <h2>Expense Category Summary</h2>
                        <span><?php echo count($categoryBreakdown); ?> categories</span>
                    </div>

                    <?php if (empty($categoryBreakdown)): ?>
                        <p class="empty-state">No expense data available for the selected range.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th>Items</th>
                                        <th>Share</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categoryBreakdown as $catRow): ?>
                                        <?php
                                        $catAmount = (float)$catRow['category_total'];
                                        $sharePct = ($totalExpenseAmount > 0) ? round(($catAmount / $totalExpenseAmount) * 100, 1) : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="badge badge-cat">
                                                    <?php echo htmlspecialchars($catRow['category'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo (int)$catRow['item_count']; ?></td>
                                            <td>
                                                <?php echo $sharePct; ?>%
                                                <div class="progress-bar-wrap">
                                                    <div class="progress-bar-fill" style="width: <?php echo min(100, max(0, $sharePct)); ?>%;"></div>
                                                </div>
                                            </td>
                                            <td><strong>&#8377;<?php echo number_format($catAmount, 2); ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="panel-header">
                        <h2>Task Status Overview</h2>
                        <span><?php echo $completionRate; ?>% Done</span>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Status</th>
                                    <th>Count</th>
                                    <th>Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $completedPct = ($totalTasks > 0) ? round(($completedTasks / $totalTasks) * 100, 1) : 0;
                                $pendingPct = ($totalTasks > 0) ? round(($pendingTasks / $totalTasks) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td><span class="badge badge-completed">Completed</span></td>
                                    <td><strong><?php echo $completedTasks; ?></strong></td>
                                    <td>
                                        <?php echo $completedPct; ?>%
                                        <div class="progress-bar-wrap">
                                            <div class="progress-bar-fill" style="width: <?php echo min(100, max(0, $completedPct)); ?>%;"></div>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td><span class="badge badge-pending">Pending</span></td>
                                    <td><strong><?php echo $pendingTasks; ?></strong></td>
                                    <td>
                                        <?php echo $pendingPct; ?>%
                                        <div class="progress-bar-wrap">
                                            <div class="progress-bar-fill" style="width: <?php echo min(100, max(0, $pendingPct)); ?>%;"></div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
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