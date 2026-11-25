<?php
/*
 * notification_open.php?id=12 – opens ONE notification: marks it as read, then sends the
 * officer straight to the request it is about. The dashboard feed and the Notifications
 * page both link here, so clicking an item takes you directly to it (and the unread
 * badge goes down).
 *
 * (Strictly, a GET request that changes data is bad practice for important actions.
 *  Marking something "read" is harmless and repeatable, so it is fine here.)
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

$user = require_login($pdo);
if (is_exec($user)) { deny_page($user, 'Student requests and their notifications are handled by officers and administrators.'); }
$id   = (int)($_GET['id'] ?? 0);

// "AND recipient_user_id = :me" makes sure you can only open YOUR OWN notifications.
$stmt = $pdo->prepare('SELECT id, request_id FROM notifications WHERE id = :id AND recipient_user_id = :me');
$stmt->execute([':id' => $id, ':me' => $user['id']]);
$notification = $stmt->fetch();

if (!$notification) {
    flash('error', 'Notification not found.');
    redirect('notifications.php');
}

$stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id');
$stmt->execute([':id' => $id]);

redirect('request_view.php?id=' . (int)$notification['request_id']);
