<?php
/*
 * request_view.php?id=7 – one request, for officers (FR-013, FR-015, FR-016, NFR-011).
 *
 * WHO MAY DO WHAT
 *   Anyone logged in ........ see the limited view of an UNASSIGNED request, and claim it
 *   Assigned officer / admin . see the personal details, change status and category
 *   Admin only .............. assign the request to a specific officer
 *   Another officer ......... access denied if the request is assigned to someone else
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/requests.php';

$user    = require_login($pdo);
if (is_exec($user)) { deny_page($user, 'Student requests and their notifications are handled by officers and administrators.'); }
$isAdmin = $user['role'] === 'admin';
$id      = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT r.*, a.full_name AS assignee
       FROM requests r LEFT JOIN users a ON a.id = r.assigned_to
      WHERE r.id = :id'
);
$stmt->execute([':id' => $id]);
$req = $stmt->fetch();

if (!$req) {
    request_denied($user);                       // same page for "missing" and "not yours"
}

$unassigned  = $req['assigned_to'] === null;
$isAssignee  = !$unassigned && (int)$req['assigned_to'] === (int)$user['id'];
$canManage   = $isAdmin || $isAssignee;          // may see personal data + change status/category

if (!$canManage && !$unassigned) {               // assigned to someone else
    log_activity($pdo, (int)$user['id'], 'ACCESS_DENIED', 'request ' . $req['reference_no']);
    request_denied($user);
}

/* ================= Handle button clicks (POST) ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $ref    = $req['reference_no'];

    if ($action === 'claim') {
        // ATOMIC claim: "set assigned_to = me ONLY IF it is still NULL" in ONE query.
        // If two officers click Claim at the same moment, the database lets only one win.
        // (Checking first and updating second would let both win – a "race condition".)
        $u = $pdo->prepare('UPDATE requests SET assigned_to = :me WHERE id = :id AND assigned_to IS NULL');
        $u->execute([':me' => $user['id'], ':id' => $id]);
        if ($u->rowCount() === 1) {                // rowCount = how many rows the UPDATE changed
            log_activity($pdo, (int)$user['id'], 'REQUEST_CLAIM', $ref);
            flash('success', 'You are now assigned to this request.');
        } else {
            flash('error', 'Someone else claimed this request first.');
        }

    } elseif ($action === 'assign' && $isAdmin) {
        $newId = (int)($_POST['assignee_id'] ?? 0);
        $c = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :id AND status = 'active'");
        $c->execute([':id' => $newId]);
        $target = $c->fetch();
        if (!$target) {
            flash('error', 'Choose an active account to assign.');
        } else {
            $u = $pdo->prepare('UPDATE requests SET assigned_to = :to WHERE id = :id');
            $u->execute([':to' => $newId, ':id' => $id]);
            // FR-016: tell the new officer.
            add_notification($pdo, $id, $newId, 'Request ' . $ref . ' was assigned to you.');
            log_activity($pdo, (int)$user['id'], 'REQUEST_ASSIGN', $ref . ' -> ' . $target['full_name']);
            flash('success', 'Request assigned to ' . $target['full_name'] . '.');
        }

    } elseif ($action === 'status' && $canManage) {
        $new = $_POST['status'] ?? '';
        if (!in_array($new, REQUEST_STATUSES, true)) {          // FR-013: invalid statuses are rejected
            flash('error', 'Invalid status.');
        } elseif ($new === $req['status']) {
            flash('error', 'The request already has the status "' . $new . '".');
        } else {
            try {
                $pdo->beginTransaction();       // update + history + notifications: all or nothing

                $u = $pdo->prepare(
                    'UPDATE requests SET status = :new, status_changed_at = CURRENT_TIMESTAMP WHERE id = :id'
                );
                $u->execute([':new' => $new, ':id' => $id]);

                // FR-015: who changed it, from what, to what, and when (the database fills in the time).
                $h = $pdo->prepare(
                    'INSERT INTO request_history (request_id, old_status, new_status, changed_by)
                     VALUES (:req, :old, :new, :by)'
                );
                $h->execute([':req' => $id, ':old' => $req['status'], ':new' => $new, ':by' => $user['id']]);

                // FR-016: notify the student AND the assigned officer.
                add_notification($pdo, $id, null, 'Your request status changed from "' . $req['status'] . '" to "' . $new . '".');
                if (!$unassigned) {
                    add_notification($pdo, $id, (int)$req['assigned_to'],
                        'Request ' . $ref . ' is now "' . $new . '" (changed by ' . $user['full_name'] . ').');
                }

                $pdo->commit();
                log_activity($pdo, (int)$user['id'], 'REQUEST_STATUS', $ref . ': ' . $req['status'] . ' -> ' . $new);
                flash('success', 'Status changed to "' . $new . '". The student and assigned officer were notified.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash('error', 'Could not change the status. Please try again.');
            }
        }

    } elseif ($action === 'category' && $canManage) {
        $cat = $_POST['category'] ?? '';
        if (!in_array($cat, REQUEST_CATEGORIES, true)) {
            flash('error', 'Invalid category.');
        } else {
            $u = $pdo->prepare('UPDATE requests SET category = :cat WHERE id = :id');
            $u->execute([':cat' => $cat, ':id' => $id]);
            log_activity($pdo, (int)$user['id'], 'REQUEST_CATEGORY', $ref . ' -> ' . $cat);
            flash('success', 'Category updated.');
        }

    } elseif ($action === 'priority' && $canManage) {
        $prio = $_POST['priority'] ?? '';
        if (!in_array($prio, REQUEST_PRIORITIES, true)) {
            flash('error', 'Invalid priority.');
        } else {
            $u = $pdo->prepare('UPDATE requests SET priority = :p WHERE id = :id');
            $u->execute([':p' => $prio, ':id' => $id]);
            log_activity($pdo, (int)$user['id'], 'REQUEST_PRIORITY', $ref . ' -> ' . $prio);
            flash('success', 'Priority updated.');
        }

    } else {
        flash('error', 'That action is not allowed.');
    }
    redirect('request_view.php?id=' . $id);
}

/* ================= Data for the page ================= */
$stmt = $pdo->prepare(
    'SELECT h.old_status, h.new_status, h.changed_at, u.full_name
       FROM request_history h LEFT JOIN users u ON u.id = h.changed_by
      WHERE h.request_id = :id ORDER BY h.id DESC'
);
$stmt->execute([':id' => $id]);
$history = $stmt->fetchAll();

$assignable = [];
if ($isAdmin) {
    $assignable = $pdo->query("SELECT id, full_name, role FROM users WHERE status = 'active' ORDER BY full_name")->fetchAll();
}

$pageTitle = 'Request ' . $req['reference_no'];
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <p class="back"><a href="requests.php">&laquo; Back to requests</a></p>
    <h1><?= e($req['reference_no']) ?></h1>

    <dl class="details">
        <div><dt>Status</dt><dd><span class="badge <?= e(request_status_class($req['status'])) ?>"><?= e($req['status']) ?></span></dd></div>
        <div><dt>Priority</dt><dd><span class="badge <?= e(priority_class($req['priority'])) ?>"><?= e($req['priority']) ?></span></dd></div>
        <div><dt>Request type</dt><dd><?= e($req['category']) ?></dd></div>
        <div><dt>Submitted</dt><dd><?= e($req['created_at']) ?></dd></div>
        <div><dt>Assigned to</dt><dd><?= e($req['assignee'] ?? 'Unassigned') ?></dd></div>

        <?php if ($canManage): ?>
            <!-- Personal data (NFR-011): printed only when $canManage is true. -->
            <div><dt>Student name</dt><dd><?= e($req['student_name']) ?></dd></div>
            <div><dt>Program</dt><dd><?= e($req['program']) ?></dd></div>
            <div><dt>Year level</dt><dd><?= e($req['year_level']) ?></dd></div>
        <?php endif; ?>
    </dl>

    <?php if ($canManage): ?>
        <h2 class="section">Details</h2>
        <div class="details request-text"><?= nl2br(e($req['details'])) ?></div>
    <?php else: ?>
        <p class="note privacy">The student's name and details are hidden until you claim this request
           (privacy rule NFR-011).</p>
    <?php endif; ?>

    <?php if ($unassigned): ?>
        <form method="post" class="inline-actions">
            <?= csrf_field() ?>
            <button type="submit" name="action" value="claim" class="btn-small">Claim this request</button>
        </form>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
        <h2 class="section">Assign</h2>
        <form method="post" class="status-form">
            <?= csrf_field() ?>
            <label for="assignee_id">Assign to</label>
            <select id="assignee_id" name="assignee_id">
                <?php foreach ($assignable as $a): ?>
                    <option value="<?= e($a['id']) ?>" <?= (int)$a['id'] === (int)$req['assigned_to'] ? 'selected' : '' ?>>
                        <?= e($a['full_name']) ?> (<?= e($a['role']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="action" value="assign" class="btn-small">Assign</button>
        </form>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <h2 class="section">Update status</h2>
        <form method="post" class="status-form">
            <?= csrf_field() ?>
            <label for="status">New status</label>
            <select id="status" name="status">
                <?php foreach (REQUEST_STATUSES as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $req['status'] ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="action" value="status" class="btn-small">Update status</button>
        </form>

        <h2 class="section">Priority</h2>
        <form method="post" class="status-form">
            <?= csrf_field() ?>
            <label for="priority">Priority</label>
            <select id="priority" name="priority">
                <?php foreach (REQUEST_PRIORITIES as $p): ?>
                    <option value="<?= e($p) ?>" <?= $p === $req['priority'] ? 'selected' : '' ?>><?= e($p) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="action" value="priority" class="btn-small">Save priority</button>
        </form>

        <h2 class="section">Category</h2>
        <form method="post" class="status-form">
            <?= csrf_field() ?>
            <label for="category">Category</label>
            <select id="category" name="category">
                <?php foreach (REQUEST_CATEGORIES as $c): ?>
                    <option value="<?= e($c) ?>" <?= $c === $req['category'] ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="action" value="category" class="btn-small">Save category</button>
        </form>
    <?php endif; ?>

    <h2 class="section">Status history</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date and time</th><th>Change</th><th>Changed by</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td data-label="Date and time"><?= e($h['changed_at']) ?></td>
                    <td data-label="Change"><?= $h['old_status'] === null
                        ? 'Submitted by student'
                        : e($h['old_status']) . ' &rarr; ' . e($h['new_status']) ?></td>
                    <td data-label="Changed by"><?= e($h['full_name'] ?? 'Student') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
