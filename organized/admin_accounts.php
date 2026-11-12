<?php
/*
 * admin_accounts.php – administrators approve/reject new accounts and activate/deactivate
 * existing ones (FR-002, BR-002). This is the heart of the RBAC design:
 * only here can a role and a committee be assigned.
 *
 * The page does TWO jobs:
 *   1. If a form was submitted (POST)  -> change the database, then redirect.
 *   2. Otherwise (GET)                 -> show the tables.
 * Redirecting after a POST is called "Post/Redirect/Get": it stops the browser from
 * re-submitting the form when the user presses refresh.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

// Only admins get past this line. An officer who types this URL sees "Access denied".
$admin = require_admin($pdo);

/* ===================== 1. Handle submitted buttons ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $targetId = (int)($_POST['user_id'] ?? 0);
    $action   = $_POST['action'] ?? '';

    // Load the account being changed.
    $stmt = $pdo->prepare('SELECT id, full_name, status FROM users WHERE id = :id');
    $stmt->execute([':id' => $targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('error', 'Account not found.');

    } elseif ($action === 'approve' && $target['status'] === 'pending') {
        $role        = $_POST['role'] ?? '';
        $committeeId = (int)($_POST['committee_id'] ?? 0);

        // Allow-list: the role must be exactly one of these two words.
        if (!in_array($role, ['admin', 'officer'], true)) {
            flash('error', 'Choose a role before approving.');
        } else {
            // Check the committee really exists (0 means "none").
            $committeeOk = false;
            if ($committeeId > 0) {
                $c = $pdo->prepare('SELECT id FROM committees WHERE id = :id');
                $c->execute([':id' => $committeeId]);
                $committeeOk = (bool)$c->fetch();
            }

            if ($role === 'officer' && !$committeeOk) {
                flash('error', 'An officer must belong to a committee.');
            } else {
                $u = $pdo->prepare(
                    "UPDATE users SET status = 'active', role = :role, committee_id = :cid WHERE id = :id"
                );
                // Admins may have no committee: store NULL instead of a number.
                $u->execute([':role' => $role, ':cid' => $committeeOk ? $committeeId : null, ':id' => $targetId]);
                log_activity($pdo, (int)$admin['id'], 'APPROVE', $target['full_name'] . ' as ' . $role);
                flash('success', $target['full_name'] . ' was approved as ' . $role . '.');
            }
        }

    } elseif ($action === 'reject' && $target['status'] === 'pending') {
        $u = $pdo->prepare("UPDATE users SET status = 'rejected' WHERE id = :id");
        $u->execute([':id' => $targetId]);
        log_activity($pdo, (int)$admin['id'], 'REJECT', $target['full_name']);
        flash('success', $target['full_name'] . ' was rejected.');

    } elseif ($action === 'deactivate' && $target['status'] === 'active') {
        if ($targetId === (int)$admin['id']) {
            flash('error', 'You cannot deactivate your own account.');   // avoid locking everyone out
        } else {
            $u = $pdo->prepare("UPDATE users SET status = 'deactivated' WHERE id = :id");
            $u->execute([':id' => $targetId]);
            log_activity($pdo, (int)$admin['id'], 'DEACTIVATE', $target['full_name']);
            flash('success', $target['full_name'] . ' was deactivated.');
        }

    } elseif ($action === 'activate' && $target['status'] === 'deactivated') {
        $u = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id");
        $u->execute([':id' => $targetId]);
        log_activity($pdo, (int)$admin['id'], 'REACTIVATE', $target['full_name']);
        flash('success', $target['full_name'] . ' was reactivated.');

    } else {
        flash('error', 'That action is not allowed for this account.');
    }

    redirect('admin_accounts.php');   // Post/Redirect/Get
}

/* ===================== 2. Load data to display ===================== */
$committees = $pdo->query('SELECT id, name FROM committees ORDER BY name')->fetchAll();

$pending = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.committee_id, c.name AS committee, u.created_at
       FROM users u LEFT JOIN committees c ON c.id = u.committee_id
      WHERE u.status = 'pending'
      ORDER BY u.created_at"
)->fetchAll();

$others = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.role, u.status, c.name AS committee
       FROM users u LEFT JOIN committees c ON c.id = u.committee_id
      WHERE u.status <> 'pending'
      ORDER BY u.full_name"
)->fetchAll();

$user      = $admin;   // header.php shows this user's name
$pageTitle = 'Manage Accounts';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Manage Accounts</h1>

    <!-- ---------- Pending requests ---------- -->
    <h2 class="section">Pending requests (<?= count($pending) ?>)</h2>
    <?php if (!$pending): ?>
        <p class="empty">No accounts are waiting for approval.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Name</th><th>Email</th><th>Role</th><th>Committee</th><th>Decision</th></tr>
            </thead>
            <tbody>
            <?php foreach ($pending as $p): ?>
                <tr>
                    <td data-label="Name">
                        <!-- A <form> can't wrap table cells, so each row gets one small form here and the
                             selects/buttons in the other cells point to it with form="approve-ID". -->
                        <form method="post" id="approve-<?= e($p['id']) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= e($p['id']) ?>">
                        </form>
                        <?= e($p['full_name']) ?>
                    </td>
                    <td data-label="Email"><?= e($p['email']) ?></td>
                    <td data-label="Role">
                        <select name="role" form="approve-<?= e($p['id']) ?>" aria-label="Role for <?= e($p['full_name']) ?>">
                            <option value="">Select role</option>
                            <option value="officer">Officer</option>
                            <option value="admin">Admin</option>
                        </select>
                    </td>
                    <td data-label="Committee">
                        <select name="committee_id" form="approve-<?= e($p['id']) ?>" aria-label="Committee for <?= e($p['full_name']) ?>">
                            <option value="0">None</option>
                            <?php foreach ($committees as $c): ?>
                                <!-- Pre-select the committee the person asked for. -->
                                <option value="<?= e($c['id']) ?>"
                                    <?= (int)$c['id'] === (int)$p['committee_id'] ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td data-label="Decision" class="actions">
                        <!-- Both buttons submit the same form; "value" tells PHP which was clicked. -->
                        <button type="submit" form="approve-<?= e($p['id']) ?>" name="action" value="approve" class="btn-small">Approve</button>
                        <button type="submit" form="approve-<?= e($p['id']) ?>" name="action" value="reject" class="btn-small btn-danger">Reject</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- ---------- All other accounts ---------- -->
    <h2 class="section">All accounts</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Name</th><th>Email</th><th>Role</th><th>Committee</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php foreach ($others as $o): ?>
                <tr>
                    <td data-label="Name"><?= e($o['full_name']) ?></td>
                    <td data-label="Email"><?= e($o['email']) ?></td>
                    <td data-label="Role"><?= e($o['role'] ?? '—') ?></td>
                    <td data-label="Committee"><?= e($o['committee'] ?? '—') ?></td>
                    <td data-label="Status"><span class="badge status-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
                    <td data-label="Action" class="actions">
                        <?php if ($o['status'] === 'active' && (int)$o['id'] !== (int)$admin['id']): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= e($o['id']) ?>">
                                <button type="submit" name="action" value="deactivate" class="btn-small btn-danger">Deactivate</button>
                            </form>
                        <?php elseif ($o['status'] === 'deactivated'): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= e($o['id']) ?>">
                                <button type="submit" name="action" value="activate" class="btn-small">Reactivate</button>
                            </form>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
