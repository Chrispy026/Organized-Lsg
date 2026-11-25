<?php
/*
 * notifications.php – an officer's notifications (FR-016): assignments and status changes
 * of the requests assigned to them. Opening this page marks them as read.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/requests.php';

$user = require_login($pdo);
if (is_exec($user)) { deny_page($user, 'Student requests and their notifications are handled by officers and administrators.'); }

$stmt = $pdo->prepare(
    'SELECT n.id, n.message, n.is_read, n.created_at, r.id AS request_id, r.reference_no
       FROM notifications n
       JOIN requests r ON r.id = n.request_id
      WHERE n.recipient_user_id = :me
      ORDER BY n.id DESC
      LIMIT 100'
);
$stmt->execute([':me' => $user['id']]);
$notifications = $stmt->fetchAll();

// Mark them read AFTER we loaded them, so this visit still shows which ones were new.
// (header.php counts the unread ones, so the nav badge will show 0 on this page.)
$stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE recipient_user_id = :me AND is_read = 0');
$stmt->execute([':me' => $user['id']]);

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Notifications</h1>

    <?php if (!$notifications): ?>
        <p class="empty">You have no notifications.</p>
    <?php else: ?>
        <ul class="updates">
            <?php foreach ($notifications as $n): ?>
                <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
                    <span class="when"><?= e($n['created_at']) ?></span>
                    <?= e($n['message']) ?>
                    <a href="notification_open.php?id=<?= (int)$n['id'] ?>">Open</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
