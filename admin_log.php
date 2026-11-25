<?php
/*
 * admin_log.php – the administrator's activity log (FR-027): logins, uploads, downloads,
 * status changes, approvals and denied access attempts. Shows the newest 200 entries.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

$user = require_admin($pdo);

// LEFT JOIN: keep log rows even when user_id is NULL (e.g. a failed login with an unknown email).
$entries = $pdo->query(
    'SELECT l.created_at, l.action, l.detail, u.full_name
       FROM activity_log l
       LEFT JOIN users u ON u.id = l.user_id
      ORDER BY l.id DESC
      LIMIT 200'
)->fetchAll();

$pageTitle = 'Activity Log';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Activity Log</h1>
    <p class="subtitle">The 200 most recent actions.</p>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Date and time</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($entries as $row): ?>
                <tr>
                    <td data-label="Date and time"><?= e($row['created_at']) ?></td>
                    <td data-label="User"><?= e($row['full_name'] ?? '—') ?></td>
                    <td data-label="Action"><span class="badge"><?= e($row['action']) ?></span></td>
                    <td data-label="Details"><?= e($row['detail']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
