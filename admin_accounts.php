<?php
/*
 * admin_accounts.php – administrators create, approve, reject, edit and deactivate accounts
 * (FR-002, BR-002). Only here can a role, committee and position be assigned.
 *
 * ROLES
 *   officer   – works inside one committee
 *   admin     – manages accounts and everything else
 *   executive – President / Vice President: can VIEW everything (documents, calendar, tasks, reports),
 *               but cannot change anything.
 *
 * The page does TWO jobs: if a form was submitted (POST) it changes the database and redirects
 * (Post/Redirect/Get); otherwise (GET) it shows the tables.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

$admin = require_admin($pdo);

const ROLES     = ['officer', 'admin', 'executive'];
const POSITIONS = ['President', 'Vice President'];

/*
 * Checks the role / committee / position the admin picked and returns
 * [error message or null, committee id or null, position or null].
 */
function check_role_fields(PDO $pdo, string $role, int $committeeId, string $position): array
{
    if (!in_array($role, ROLES, true)) {
        return ['Choose a role.', null, null];
    }
    $cid = null;
    if ($committeeId > 0) {
        $c = $pdo->prepare('SELECT id FROM committees WHERE id = :id');
        $c->execute([':id' => $committeeId]);
        $cid = $c->fetch() ? $committeeId : null;
    }
    if ($role === 'officer' && $cid === null) {
        return ['An officer must belong to a committee.', null, null];
    }
    if ($role === 'executive') {
        if (!in_array($position, POSITIONS, true)) {
            return ['Choose a position (President or Vice President) for the executive role.', null, null];
        }
        return [null, null, $position];       // executives are not tied to one committee
    }
    return [null, $cid, null];
}

/* ===================== 1. Handle submitted buttons ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    /* ---------- NEW: the admin creates an account directly (already approved) ---------- */
    if ($action === 'create') {
        $name  = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        $role  = $_POST['role'] ?? '';
        [$err, $cid, $position] = check_role_fields($pdo, $role, (int)($_POST['committee_id'] ?? 0), $_POST['position'] ?? '');

        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'Enter the full name (max 100 characters).');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            flash('error', 'Enter a valid email address.');
        } elseif (strlen($pass) < 8) {
            flash('error', 'The password must be at least 8 characters.');
        } elseif ($err !== null) {
            flash('error', $err);
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE email = :e');
            $dup->execute([':e' => $email]);
            if ($dup->fetch()) {
                flash('error', 'An account with that email already exists.');
            } else {
                $ins = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, committee_id, role, position, status)
                     VALUES (:n, :e, :p, :c, :r, :pos, 'active')"
                );
                $ins->execute([':n' => $name, ':e' => $email, ':p' => password_hash($pass, PASSWORD_DEFAULT),
                               ':c' => $cid, ':r' => $role, ':pos' => $position]);
                log_activity($pdo, (int)$admin['id'], 'CREATE_ACCOUNT', $name . ' as ' . $role);
                flash('success', 'Account created for ' . $name . '. Give them the email and the password you typed; they can log in now.');
            }
        }
        redirect('admin_accounts.php');
    }

    $targetId = (int)($_POST['user_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT id, full_name, status FROM users WHERE id = :id');
    $stmt->execute([':id' => $targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('error', 'Account not found.');

    } elseif ($action === 'approve' && $target['status'] === 'pending') {
        [$err, $cid, $position] = check_role_fields($pdo, $_POST['role'] ?? '', (int)($_POST['committee_id'] ?? 0), $_POST['position'] ?? '');
        if ($err !== null) {
            flash('error', $err);
        } else {
            $u = $pdo->prepare("UPDATE users SET status = 'active', role = :role, committee_id = :cid, position = :pos WHERE id = :id");
            $u->execute([':role' => $_POST['role'], ':cid' => $cid, ':pos' => $position, ':id' => $targetId]);
            log_activity($pdo, (int)$admin['id'], 'APPROVE', $target['full_name'] . ' as ' . $_POST['role']);
            flash('success', $target['full_name'] . ' was approved as ' . $_POST['role'] . '.');
        }

    } elseif ($action === 'reject' && $target['status'] === 'pending') {
        $u = $pdo->prepare("UPDATE users SET status = 'rejected' WHERE id = :id");
        $u->execute([':id' => $targetId]);
        log_activity($pdo, (int)$admin['id'], 'REJECT', $target['full_name']);
        flash('success', $target['full_name'] . ' was rejected.');

    } elseif ($action === 'deactivate' && $target['status'] === 'active') {
        if ($targetId === (int)$admin['id']) {
            flash('error', 'You cannot deactivate your own account.');
        } else {
            $u = $pdo->prepare("UPDATE users SET status = 'deactivated' WHERE id = :id");
            $u->execute([':id' => $targetId]);
            log_activity($pdo, (int)$admin['id'], 'DEACTIVATE', $target['full_name']);
            flash('success', $target['full_name'] . ' was deactivated.');
        }

    } elseif ($action === 'edit' && in_array($target['status'], ['active', 'deactivated'], true)) {
        $isSelf = $targetId === (int)$admin['id'];
        // You cannot change your own role (so you can't lock yourself out of the admin pages).
        $role   = $isSelf ? 'admin' : ($_POST['role'] ?? '');
        [$err, $cid, $position] = check_role_fields($pdo, $role, (int)($_POST['committee_id'] ?? 0), $_POST['position'] ?? '');
        if ($err !== null) {
            flash('error', $err);
        } else {
            $u = $pdo->prepare('UPDATE users SET role = :role, committee_id = :cid, position = :pos WHERE id = :id');
            $u->execute([':role' => $role, ':cid' => $cid, ':pos' => $position, ':id' => $targetId]);
            log_activity($pdo, (int)$admin['id'], 'EDIT_ACCOUNT', $target['full_name'] . ': ' . $role);
            flash('success', 'Saved changes for ' . $target['full_name'] . '.');
        }

    } elseif ($action === 'activate' && $target['status'] === 'deactivated') {
        $u = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id");
        $u->execute([':id' => $targetId]);
        log_activity($pdo, (int)$admin['id'], 'REACTIVATE', $target['full_name']);
        flash('success', $target['full_name'] . ' was reactivated.');

    } else {
        flash('error', 'That action is not allowed for this account.');
    }
    redirect('admin_accounts.php');
}

/* ===================== 2. Load data to display ===================== */
$committees = $pdo->query('SELECT id, name FROM committees ORDER BY name')->fetchAll();

$pending = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.committee_id, c.name AS committee, u.created_at
       FROM users u LEFT JOIN committees c ON c.id = u.committee_id
      WHERE u.status = 'pending' ORDER BY u.created_at"
)->fetchAll();

$others = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.role, u.position, u.status, u.committee_id, c.name AS committee
       FROM users u LEFT JOIN committees c ON c.id = u.committee_id
      WHERE u.status <> 'pending' ORDER BY u.full_name"
)->fetchAll();

// Small helpers that print the <option> lists (so the same code is not repeated five times).
function role_options(?string $selected, bool $blank = false): void
{
    if ($blank) { echo '<option value="">Select role</option>'; }
    foreach (ROLES as $r) {
        echo '<option value="' . e($r) . '"' . ($r === $selected ? ' selected' : '') . '>' . e($r === 'executive' ? 'Executive (President/VP)' : ucfirst($r)) . '</option>';
    }
}
function position_options(?string $selected): void
{
    echo '<option value="">No position</option>';
    foreach (POSITIONS as $p) {
        echo '<option value="' . e($p) . '"' . ($p === $selected ? ' selected' : '') . '>' . e($p) . '</option>';
    }
}
function committee_options(array $committees, $selected): void
{
    echo '<option value="0">None</option>';
    foreach ($committees as $c) {
        echo '<option value="' . e($c['id']) . '"' . ((int)$c['id'] === (int)$selected ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
}

$user      = $admin;
$pageTitle = 'Manage Accounts';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Manage Accounts</h1>
    <p class="note">Roles: <strong>Officer</strong> works inside one committee &middot; <strong>Admin</strong> manages the system &middot;
       <strong>Executive (President / Vice President)</strong> can view documents, calendar, tasks and reports of every committee but cannot change anything.</p>

    <!-- ---------- NEW: create an account ---------- -->
    <section class="create-box" aria-labelledby="create-title">
        <h2 id="create-title">Create an account</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-grid">
                <div><label for="c-name">Full name</label><input type="text" id="c-name" name="full_name" maxlength="100" required></div>
                <div><label for="c-email">Email</label><input type="email" id="c-email" name="email" maxlength="150" required></div>
                <div><label for="c-pass">Temporary password (min. 8)</label><input type="password" id="c-pass" name="password" minlength="8" autocomplete="new-password" required></div>
                <div><label for="c-role">Role</label><select id="c-role" name="role" required><?php role_options(null, true); ?></select></div>
                <div><label for="c-comm">Committee (officers)</label><select id="c-comm" name="committee_id"><?php committee_options($committees, 0); ?></select></div>
                <div><label for="c-pos">Position (executives)</label><select id="c-pos" name="position"><?php position_options(null); ?></select></div>
            </div>
            <p><button type="submit" class="btn-small">Create account</button></p>
        </form>
    </section>

    <!-- ---------- Pending requests ---------- -->
    <h2 class="section">Pending requests (<?= count($pending) ?>)</h2>
    <?php if (!$pending): ?>
        <p class="empty">No accounts are waiting for approval.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Committee</th><th>Position</th><th>Decision</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $p): ?>
                <tr>
                    <td data-label="Name">
                        <!-- A <form> can't wrap table cells, so each row has one small form and the
                             selects/buttons in the other cells point to it with form="approve-ID". -->
                        <form method="post" id="approve-<?= e($p['id']) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= e($p['id']) ?>">
                        </form>
                        <?= e($p['full_name']) ?>
                    </td>
                    <td data-label="Email"><?= e($p['email']) ?></td>
                    <td data-label="Role"><select name="role" form="approve-<?= e($p['id']) ?>" aria-label="Role for <?= e($p['full_name']) ?>"><?php role_options(null, true); ?></select></td>
                    <td data-label="Committee"><select name="committee_id" form="approve-<?= e($p['id']) ?>" aria-label="Committee for <?= e($p['full_name']) ?>"><?php committee_options($committees, $p['committee_id']); ?></select></td>
                    <td data-label="Position"><select name="position" form="approve-<?= e($p['id']) ?>" aria-label="Position for <?= e($p['full_name']) ?>"><?php position_options(null); ?></select></td>
                    <td data-label="Decision" class="actions">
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
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Committee</th><th>Position</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($others as $o): ?>
                <?php
                    $editable = in_array($o['status'], ['active', 'deactivated'], true);
                    $isSelf   = (int)$o['id'] === (int)$admin['id'];
                ?>
                <tr>
                    <td data-label="Name">
                        <?php if ($editable): ?>
                            <form method="post" id="edit-<?= e($o['id']) ?>" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= e($o['id']) ?>">
                            </form>
                        <?php endif; ?>
                        <?= e($o['full_name']) ?><?= $isSelf ? ' (you)' : '' ?>
                    </td>
                    <td data-label="Email"><?= e($o['email']) ?></td>
                    <td data-label="Role">
                        <?php if ($editable && !$isSelf): ?>
                            <select name="role" form="edit-<?= e($o['id']) ?>" aria-label="Role for <?= e($o['full_name']) ?>"><?php role_options($o['role']); ?></select>
                        <?php else: ?><?= e($o['role'] ?? '—') ?><?php endif; ?>
                    </td>
                    <td data-label="Committee">
                        <?php if ($editable): ?>
                            <select name="committee_id" form="edit-<?= e($o['id']) ?>" aria-label="Committee for <?= e($o['full_name']) ?>"><?php committee_options($committees, $o['committee_id']); ?></select>
                        <?php else: ?><?= e($o['committee'] ?? '—') ?><?php endif; ?>
                    </td>
                    <td data-label="Position">
                        <?php if ($editable && !$isSelf): ?>
                            <select name="position" form="edit-<?= e($o['id']) ?>" aria-label="Position for <?= e($o['full_name']) ?>"><?php position_options($o['position']); ?></select>
                        <?php else: ?><?= e($o['position'] ?? '—') ?><?php endif; ?>
                    </td>
                    <td data-label="Status"><span class="badge status-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
                    <td data-label="Action" class="actions">
                        <?php if ($editable): ?>
                            <button type="submit" form="edit-<?= e($o['id']) ?>" name="action" value="edit" class="btn-small">Save</button>
                        <?php endif; ?>
                        <?php if ($o['status'] === 'active' && !$isSelf): ?>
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
                        <?php elseif (!$editable): ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
