<?php
/*
 * requests.php – the officers' list of student requests.
 *
 * Three views (tabs):
 *   mine        -> requests assigned to ME
 *   unassigned  -> requests nobody has claimed yet (personal details stay hidden, NFR-011)
 *   all         -> every request (administrators only)
 *
 * NOTE: this list never shows student names to officers: only reference, type, status and dates.
 * Administrators also see the Student column and can search by name (see $q below).
 * Personal details appear on request_view.php, and only to the assigned officer/admin.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/requests.php';

$user    = require_login($pdo);
if (is_exec($user)) { deny_page($user, 'Student requests and their notifications are handled by officers and administrators.'); }
$isAdmin = $user['role'] === 'admin';

// Which tab? Admins default to "all", officers to "mine".
$default = $isAdmin ? 'all' : 'mine';
$view    = $_GET['view'] ?? $default;
if (!in_array($view, ['mine', 'unassigned', 'all'], true) || ($view === 'all' && !$isAdmin)) {
    $view = $default;
}

$status = $_GET['status'] ?? '';
if (!in_array($status, REQUEST_STATUSES, true)) { $status = ''; }

// Search by student name, reference number or program. ADMINISTRATORS ONLY: it looks inside
// personal data, which only admins and the assigned officer may see (NFR-011). Its main use is
// helping a student who lost their reference number: the admin finds the request by name.
$category = $_GET['category'] ?? '';
if (!in_array($category, REQUEST_CATEGORIES, true)) { $category = ''; }
$priority = $_GET['priority'] ?? '';
if (!in_array($priority, REQUEST_PRIORITIES, true)) { $priority = ''; }

$q = $isAdmin ? trim($_GET['q'] ?? '') : '';
if (mb_strlen($q) > 100) { $q = mb_substr($q, 0, 100); }

// Build the WHERE clause (same technique as documents.php).
$where  = [];
$params = [];
if ($view === 'mine') {
    $where[]         = 'r.assigned_to = :me';
    $params[':me']   = $user['id'];
} elseif ($view === 'unassigned') {
    $where[] = 'r.assigned_to IS NULL';       // IS NULL, not "= NULL" (in SQL NULL never equals anything)
}
if ($status !== '') {
    $where[]           = 'r.status = :status';
    $params[':status'] = $status;
}
// Build the category summary BEFORE the category filter is added, so the chips still show every category.
$summaryWhere  = $where;
$summaryParams = $params;
if ($category !== '') {
    $where[]            = 'r.category = :category';
    $params[':category'] = $category;
}
if ($priority !== '') {
    $where[]            = 'r.priority = :priority';
    $params[':priority'] = $priority;
}
if ($q !== '') {
    // NOTE: the same value is bound three times under THREE different names (:q1, :q2, :q3).
    // With real prepared statements (see config.php) MySQL does not allow one placeholder name
    // to be used twice in the same query.
    $where[] = '(r.student_name LIKE :q1 OR r.reference_no LIKE :q2 OR r.program LIKE :q3)';
    $params[':q1'] = $params[':q2'] = $params[':q3'] = '%' . $q . '%';
}
$summaryWhere[] = "r.status IN ('Submitted', 'In Review')";            // the chips count open requests only
$sumStmt = $pdo->prepare('SELECT r.category, COUNT(*) AS n FROM requests r WHERE ' . implode(' AND ', $summaryWhere) . ' GROUP BY r.category');
$sumStmt->execute($summaryParams);
$catCounts = array_column($sumStmt->fetchAll(), 'n', 'category');
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';   // condition ? a : b  (same as C++)

$stmt = $pdo->prepare(
    "SELECT r.id, r.reference_no, r.student_name, r.category, r.status, r.priority, r.created_at, a.full_name AS assignee
       FROM requests r
       LEFT JOIN users a ON a.id = r.assigned_to
       $sqlWhere
      ORDER BY " . PRIORITY_ORDER_SQL . ", r.created_at DESC, r.id DESC
      LIMIT 100"
);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Counts for the tab labels.
$stmt = $pdo->prepare('SELECT COUNT(*) FROM requests WHERE assigned_to = :me');
$stmt->execute([':me' => $user['id']]);
$countMine = (int)$stmt->fetchColumn();
$countUnassigned = (int)$pdo->query('SELECT COUNT(*) FROM requests WHERE assigned_to IS NULL')->fetchColumn();

$pageTitle = 'Student Requests';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Student Requests</h1>

    <nav class="tabs" aria-label="Request views">
        <a href="requests.php?view=mine"       class="<?= $view === 'mine' ? 'current' : '' ?>">My requests (<?= $countMine ?>)</a>
        <a href="requests.php?view=unassigned" class="<?= $view === 'unassigned' ? 'current' : '' ?>">Unassigned (<?= $countUnassigned ?>)</a>
        <?php if ($isAdmin): ?>
            <a href="requests.php?view=all"    class="<?= $view === 'all' ? 'current' : '' ?>">All requests</a>
        <?php endif; ?>
    </nav>

    <div class="chips" aria-label="Open requests by category">
        <?php $keep = http_build_query(array_filter(['view' => $view, 'status' => $status, 'priority' => $priority])); ?>
        <a class="chip <?= $category === '' ? 'current' : '' ?>" href="requests.php?<?= e($keep) ?>">All types</a>
        <?php foreach (REQUEST_CATEGORIES as $c): ?>
            <a class="chip <?= $category === $c ? 'current' : '' ?>" href="requests.php?<?= e($keep . '&category=' . urlencode($c)) ?>">
                <?= e($c) ?> <span class="chip-n"><?= (int)($catCounts[$c] ?? 0) ?></span></a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="requests.php" class="filters">
        <input type="hidden" name="category" value="<?= e($category) ?>">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <?php if ($isAdmin): ?>
        <div>
            <label for="q">Search name, reference or program</label>
            <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="e.g. Santos or LSG-2026-">
        </div>
        <?php endif; ?>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (REQUEST_STATUSES as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="priority">Priority</label>
            <select id="priority" name="priority">
                <option value="">All priorities</option>
                <?php foreach (REQUEST_PRIORITIES as $p): ?>
                    <option value="<?= e($p) ?>" <?= $p === $priority ? 'selected' : '' ?>><?= e($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-buttons">
            <button type="submit" class="btn-small">Filter</button>
            <?php if ($q !== '' || $status !== '' || $category !== '' || $priority !== ''): ?>
                <a href="requests.php?view=<?= e($view) ?>" class="button-link btn-light">Clear</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($isAdmin): ?>
        <p class="note admin-note">Student names are shown because you are an administrator.</p>
    <?php endif; ?>

    <?php if (!$requests): ?>
        <p class="empty">No requests here.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Reference</th><?php if ($isAdmin): ?><th>Student</th><?php endif; ?><th>Priority</th><th>Type</th><th>Status</th><th>Assigned to</th><th>Submitted</th></tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td data-label="Reference"><a href="request_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['reference_no']) ?></a></td>
                    <?php if ($isAdmin): ?><td data-label="Student"><?= e($r['student_name']) ?></td><?php endif; ?>
                    <td data-label="Priority"><span class="badge <?= e(priority_class($r['priority'])) ?>"><?= e($r['priority']) ?></span></td>
                    <td data-label="Type"><?= e($r['category']) ?></td>
                    <td data-label="Status"><span class="badge <?= e(request_status_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                    <td data-label="Assigned to"><?= e($r['assignee'] ?? 'Unassigned') ?></td>
                    <td data-label="Submitted"><?= e(substr($r['created_at'], 0, 10)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
