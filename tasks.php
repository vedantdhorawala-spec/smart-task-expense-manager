<?php
require_once 'auth.php';
requireLogin();
require_once 'db.php';

$userId = currentUserId();
$errors = array();
$success = '';

$allowedPriorities = array('Low', 'Medium', 'High');
$allowedStatuses = array('Pending', 'Completed');

// Handle POST Actions (Create, Update, Toggle Status, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        $title = isset($_POST['title']) ? trim($_POST['title']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $priority = isset($_POST['priority']) ? $_POST['priority'] : 'Medium';
        $dueDate = isset($_POST['due_date']) ? trim($_POST['due_date']) : '';
        $status = isset($_POST['status']) ? $_POST['status'] : 'Pending';

        if ($title === '' || strlen($title) < 2) {
            $errors[] = "Task title must be at least 2 characters long.";
        }

        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }

        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Pending';
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $dueDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $dueDate) {
            $errors[] = "Please provide a valid due date.";
        }

        if (empty($errors)) {
            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    "INSERT INTO tasks (user_id, title, description, priority, due_date, status)
                     VALUES (:user_id, :title, :description, :priority, :due_date, :status)"
                );
                $stmt->execute(array(
                    'user_id' => $userId,
                    'title' => $title,
                    'description' => $description,
                    'priority' => $priority,
                    'due_date' => $dueDate,
                    'status' => $status,
                ));
                $success = "Task created successfully.";
            } elseif ($action === 'update' && $taskId > 0) {
                $stmt = $pdo->prepare(
                    "UPDATE tasks
                     SET title = :title,
                         description = :description,
                         priority = :priority,
                         due_date = :due_date,
                         status = :status
                     WHERE id = :id AND user_id = :user_id"
                );
                $stmt->execute(array(
                    'title' => $title,
                    'description' => $description,
                    'priority' => $priority,
                    'due_date' => $dueDate,
                    'status' => $status,
                    'id' => $taskId,
                    'user_id' => $userId,
                ));
                $success = "Task updated successfully.";
            }
        }
    } elseif ($action === 'toggle_status') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        if ($taskId > 0) {
            $stmt = $pdo->prepare(
                "UPDATE tasks
                 SET status = CASE WHEN status = 'Completed' THEN 'Pending' ELSE 'Completed' END
                 WHERE id = :id AND user_id = :user_id"
            );
            $stmt->execute(array(
                'id' => $taskId,
                'user_id' => $userId,
            ));
            $success = "Task status updated.";
        }
    } elseif ($action === 'delete') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        if ($taskId > 0) {
            $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = :id AND user_id = :user_id");
            $stmt->execute(array(
                'id' => $taskId,
                'user_id' => $userId,
            ));
            $success = "Task deleted successfully.";
        }
    }
}

// Search & Filter Inputs
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'All';
if ($statusFilter !== 'All' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'All';
}

// Fetch Filtered Tasks
$sql = "SELECT id, title, description, priority, due_date, status, created_at
        FROM tasks
        WHERE user_id = :user_id";
$params = array('user_id' => $userId);

if ($statusFilter !== 'All') {
    $sql .= " AND status = :status";
    $params['status'] = $statusFilter;
}

if ($search !== '') {
    $sql .= " AND (title LIKE :search_title OR description LIKE :search_desc)";
    $params['search_title'] = '%' . $search . '%';
    $params['search_desc'] = '%' . $search . '%';
}

$sql .= " ORDER BY due_date ASC, id DESC";

$tasksStmt = $pdo->prepare($sql);
$tasksStmt->execute($params);
$tasks = $tasksStmt->fetchAll();

// Check if Editing a Task via ?edit=ID
$editTask = null;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
if ($editId > 0) {
    $editStmt = $pdo->prepare("SELECT * FROM tasks WHERE id = :id AND user_id = :user_id LIMIT 1");
    $editStmt->execute(array(
        'id' => $editId,
        'user_id' => $userId,
    ));
    $editTask = $editStmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tasks - Smart Task &amp; Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .tasks-layout {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 20px;
            align-items: start;
        }
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 16px;
        }
        .filter-bar input,
        .filter-bar select {
            padding: 9px 12px;
            border: 1px solid #e1e6ef;
            border-radius: 8px;
            font-size: 0.9rem;
            background: #ffffff;
        }
        .filter-bar input {
            flex: 1;
            min-width: 180px;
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
        .btn-success {
            background: #16a34a;
            color: #ffffff;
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
        .task-title-done {
            text-decoration: line-through;
            color: #64748b;
        }
        .task-desc {
            display: block;
            font-size: 0.8rem;
            color: #5c687a;
            margin-top: 3px;
        }
        .priority-high {
            background: #fee2e2;
            color: #991b1b;
        }
        .priority-medium {
            background: #fef3c7;
            color: #92400e;
        }
        .priority-low {
            background: #e0f2fe;
            color: #075985;
        }
        @media (max-width: 960px) {
            .tasks-layout {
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
                    <h1>Task Management</h1>
                    <p>Create, edit, filter, and complete your tasks.</p>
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

            <div class="tasks-layout">
                <!-- Left Column: Create / Edit Task Form -->
                <section class="panel">
                    <div class="panel-header">
                        <h2><?php echo $editTask ? 'Edit Task' : 'Add New Task'; ?></h2>
                        <?php if ($editTask): ?>
                            <a href="tasks.php" class="btn btn-secondary btn-sm">Cancel</a>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="tasks.php<?php echo $editTask ? '?edit=' . (int)$editTask['id'] : ''; ?>" id="taskForm">
                        <input type="hidden" name="action" value="<?php echo $editTask ? 'update' : 'create'; ?>">
                        <?php if ($editTask): ?>
                            <input type="hidden" name="task_id" value="<?php echo (int)$editTask['id']; ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title">Task Title *</label>
                            <input
                                type="text"
                                id="title"
                                name="title"
                                required
                                value="<?php echo htmlspecialchars($editTask ? $editTask['title'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="3"><?php echo htmlspecialchars($editTask ? $editTask['description'] : '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="priority">Priority</label>
                            <?php $currentPriority = $editTask ? $editTask['priority'] : 'Medium'; ?>
                            <select id="priority" name="priority">
                                <option value="Low"<?php echo ($currentPriority === 'Low') ? ' selected' : ''; ?>>Low</option>
                                <option value="Medium"<?php echo ($currentPriority === 'Medium') ? ' selected' : ''; ?>>Medium</option>
                                <option value="High"<?php echo ($currentPriority === 'High') ? ' selected' : ''; ?>>High</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="due_date">Due Date *</label>
                            <input
                                type="date"
                                id="due_date"
                                name="due_date"
                                required
                                value="<?php echo htmlspecialchars($editTask ? $editTask['due_date'] : date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="status">Status</label>
                            <?php $currentStatus = $editTask ? $editTask['status'] : 'Pending'; ?>
                            <select id="status" name="status">
                                <option value="Pending"<?php echo ($currentStatus === 'Pending') ? ' selected' : ''; ?>>Pending</option>
                                <option value="Completed"<?php echo ($currentStatus === 'Completed') ? ' selected' : ''; ?>>Completed</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary btn-full">
                            <?php echo $editTask ? 'Update Task' : 'Create Task'; ?>
                        </button>
                    </form>
                </section>

                <!-- Right Column: Search, Status Filter & Task List -->
                <section class="panel">
                    <div class="panel-header">
                        <h2>Your Tasks (<?php echo count($tasks); ?>)</h2>
                    </div>

                    <form method="GET" action="tasks.php" class="filter-bar">
                        <input
                            type="text"
                            name="search"
                            placeholder="Search tasks by title or description..."
                            value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                        <select name="status">
                            <option value="All"<?php echo ($statusFilter === 'All') ? ' selected' : ''; ?>>All Statuses</option>
                            <option value="Pending"<?php echo ($statusFilter === 'Pending') ? ' selected' : ''; ?>>Pending</option>
                            <option value="Completed"<?php echo ($statusFilter === 'Completed') ? ' selected' : ''; ?>>Completed</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <?php if ($search !== '' || $statusFilter !== 'All'): ?>
                            <a href="tasks.php" class="btn btn-secondary btn-sm">Reset</a>
                        <?php endif; ?>
                    </form>

                    <?php if (empty($tasks)): ?>
                        <p class="empty-state">No matching tasks found.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Task</th>
                                        <th>Priority</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tasks as $task): ?>
                                        <?php
                                        $isDone = ($task['status'] === 'Completed');
                                        $prioClass = 'priority-medium';
                                        if ($task['priority'] === 'High') {
                                            $prioClass = 'priority-high';
                                        } elseif ($task['priority'] === 'Low') {
                                            $prioClass = 'priority-low';
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <strong class="<?php echo $isDone ? 'task-title-done' : ''; ?>">
                                                    <?php echo htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8'); ?>
                                                </strong>
                                                <?php if (!empty($task['description'])): ?>
                                                    <span class="task-desc">
                                                        <?php echo htmlspecialchars($task['description'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $prioClass; ?>">
                                                    <?php echo htmlspecialchars($task['priority'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($task['due_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <span class="badge <?php echo $isDone ? 'badge-completed' : 'badge-pending'; ?>">
                                                    <?php echo htmlspecialchars($task['status'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-group">
                                                    <form method="POST" action="tasks.php" class="inline-form">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="task_id" value="<?php echo (int)$task['id']; ?>">
                                                        <button type="submit" class="btn btn-success btn-sm">
                                                            <?php echo $isDone ? 'Undo' : 'Complete'; ?>
                                                        </button>
                                                    </form>

                                                    <a href="tasks.php?edit=<?php echo (int)$task['id']; ?>" class="btn btn-secondary btn-sm">Edit</a>

                                                    <form method="POST" action="tasks.php" class="inline-form" onsubmit="return confirm('Delete this task?');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="task_id" value="<?php echo (int)$task['id']; ?>">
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