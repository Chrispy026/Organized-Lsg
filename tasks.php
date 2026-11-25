<?php
/*
 * tasks.php – assign tasks (FR-019), see your tasks and update their status (FR-020). The reminder
 * tags (Tomorrow / In 3 days / Overdue) show the 1-day and 3-day reminders (FR-021).
 *
 * Tabs: mine (assigned to me) | by_me (assigned by me) | all (admins and executives)
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user    = require_login($pdo);
$isAdmin = $user['role'] === 'admin';
$isExec  = is_exec($user);

$people = $pdo->query("SELECT id, full_name FROM users WHERE status = 'active' AND role IN ('officer','admin') ORDER BY full_name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_editor($user);
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'assign') {
        $title = trim($_POST['title'] ?? '');  $desc = trim($_POST['description'] ?? '');
        $due   = $_POST['due_date'] ?? '';     $to   = (int)($_POST['assigned_to'] ?? 0);
        $okPerson = in_array($to, array_map('intval', array_column($people, 'id')), true);
        if ($title === '' || mb_strlen($title) > 150) { flash('error', 'Enter a task title (max 150 characters).'); }
        elseif ($desc === '')                         { flash('error', 'Enter a description.'); }
        elseif (!valid_date($due))                    { flash('error', 'Choose a valid due date.'); }
        elseif (!$okPerson)                           { flash('error', 'Choose who the task is for.'); }
        else {
            $pdo->prepare('INSERT INTO tasks (title, description, due_date, assigned_to, assigned_by) VALUES (:t,:d,:due,:to,:by)')
                ->execute([':t' => $title, ':d' => $desc, ':due' => $due, ':to' => $to, ':by' => $user['id']]);
            log_activity($pdo, (int)$user['id'], 'ASSIGN_TASK', $title);
            flash('success', 'Task assigned. The assignee will see it with reminders 3 days and 1 day before the due date.');
        }
    } elseif ($action === 'status') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $new    = $_POST['status'] ?? '';
        $stmt = $pdo->prepare('SELECT id, title, assigned_to FROM tasks WHERE id = :id');
        $stmt->execute([':id' => $taskId]);
        $t = $stmt->fetch();
        if (!$t)                                                { flash('error', 'Task not found.'); }
        elseif (!in_array($new, TASK_STATUSES, true))           { flash('error', 'Invalid status.'); }
        elseif ((int)$t['assigned_to'] !== (int)$user['id'] && !$isAdmin) { flash('error', 'Only the person the task is assigned to can update it.'); }
        else {
            $pdo->prepare('UPDATE tasks SET status = :s, status_changed_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([':s' => $new, ':id' => $taskId]);
            log_activity($pdo, (int)$user['id'], 'TASK_STATUS', $t['title'] . ' -> ' . $new);
            flash('success', 'Task status updated to "' . $new . '".');
        }
    }
    redirect('tasks.php?view=' . urlencode($_POST['view'] ?? 'mine'));
}

$default = $isExec ? 'all' : 'mine';
$view = $_GET['view'] ?? $default;
if (!in_array($view, ['mine', 'by_me', 'all'], true) || ($view === 'all' && !($isAdmin || $isExec))) { $view = $default; }

$where = ['1=1']; $params = [];
if ($view === 'mine')  { $where[] = 't.assigned_to = :me'; $params[':me'] = $user['id']; }
if ($view === 'by_me') { $where[] = 't.assigned_by = :me'; $params[':me'] = $user['id']; }
$stmt = $pdo->prepare(
    'SELECT t.id, t.title, t.description, t.due_date, t.status, t.assigned_to, a.full_name AS assignee, b.full_name AS assigner
       FROM tasks t JOIN users a ON a.id = t.assigned_to JOIN users b ON b.id = t.assigned_by
      WHERE ' . implode(' AND ', $where) . ' ORDER BY (t.status = \'Done\'), t.due_date LIMIT 200'
);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

$pageTitle = 'Tasks';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Tasks</h1>
    <?php if ($isExec): ?><p class="exec-note">View-only role: you can follow every task but not assign or change them.</p><?php endif; ?>

    <nav class="tabs" aria-label="Task views">
        <?php if (!$isExec): ?>
            <a href="tasks.php?view=mine"  class="<?= $view === 'mine' ? 'current' : '' ?>">Assigned to me</a>
            <a href="tasks.php?view=by_me" class="<?= $view === 'by_me' ? 'current' : '' ?>">Assigned by me</a>
        <?php endif; ?>
        <?php if ($isAdmin || $isExec): ?><a href="tasks.php?view=all" class="<?= $view === 'all' ? 'current' : '' ?>">All tasks</a><?php endif; ?>
    </nav>

    <?php if (!$tasks): ?>
        <p class="empty">No tasks here.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Task</th><th>Due</th><th>Assigned to</th><th>Assigned by</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($tasks as $t): ?>
                <?php [$label, $class] = due_label($t['due_date']); $mine = (int)$t['assigned_to'] === (int)$user['id'] || $isAdmin; ?>
                <tr>
                    <td data-label="Task"><strong><?= e($t['title']) ?></strong><br><small><?= e($t['description']) ?></small></td>
                    <td data-label="Due"><?= e($t['due_date']) ?><?php if ($t['status'] !== 'Done'): ?> <span class="tag <?= e($class) ?>"><?= e($label) ?></span><?php endif; ?></td>
                    <td data-label="Assigned to"><?= e($t['assignee']) ?></td>
                    <td data-label="Assigned by"><?= e($t['assigner']) ?></td>
                    <td data-label="Status">
                        <?php if ($mine && is_editor($user)): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="status">
                                <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                                <input type="hidden" name="view" value="<?= e($view) ?>">
                                <select name="status" aria-label="Status of <?= e($t['title']) ?>">
                                    <?php foreach (TASK_STATUSES as $s): ?><option <?= $s === $t['status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn-small">Save</button>
                            </form>
                        <?php else: ?>
                            <span class="badge <?= e(task_status_class($t['status'])) ?>"><?= e($t['status']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (is_editor($user)): ?>
    <section class="create-box" style="margin-top:22px" aria-labelledby="assign-title">
        <h2 id="assign-title">Assign a task</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign">
            <input type="hidden" name="view" value="<?= e($view) ?>">
            <div class="form-grid">
                <div class="full"><label for="t-title">Title</label><input type="text" id="t-title" name="title" maxlength="150" required></div>
                <div class="full"><label for="t-desc">Description</label><textarea id="t-desc" name="description" required></textarea></div>
                <div><label for="t-to">Assign to</label>
                    <select id="t-to" name="assigned_to" required><option value="">Select officer</option>
                        <?php foreach ($people as $p): ?><option value="<?= e($p['id']) ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?>
                    </select></div>
                <div><label for="t-due">Due date</label><input type="date" id="t-due" name="due_date" required></div>
            </div>
            <p><button type="submit">Assign task</button></p>
        </form>
    </section>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
