<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$userName = function_exists('currentUserName') ? currentUserName() : (isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'User');
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="brand-badge">ST</span>
        <div>
            <div class="brand-title">Smart Manager</div>
            <div class="brand-sub">Tasks &amp; Expenses</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-item<?php echo ($currentPage === 'dashboard.php') ? ' active' : ''; ?>">
            <span>Dashboard</span>
        </a>
        <a href="tasks.php" class="nav-item<?php echo ($currentPage === 'tasks.php') ? ' active' : ''; ?>">
            <span>Tasks</span>
        </a>
        <a href="expenses.php" class="nav-item<?php echo ($currentPage === 'expenses.php') ? ' active' : ''; ?>">
            <span>Expenses</span>
        </a>
        <a href="reports.php" class="nav-item<?php echo ($currentPage === 'reports.php') ? ' active' : ''; ?>">
            <span>Reports</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-chip">
            <span class="user-avatar"><?php echo strtoupper(substr($userName, 0, 1)); ?></span>
            <span class="user-name"><?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <a href="logout.php" class="btn btn-logout">Logout</a>
    </div>
</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<header class="topbar">
    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">&#9776;</button>
    <div class="topbar-title">Smart Task &amp; Expense Manager</div>
    <div class="topbar-user">Hi, <?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></div>
</header>