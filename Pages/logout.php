<?php
/* logout.php – ends the session. Called by the Logout button (a POST form with CSRF token). */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_SESSION['user_id'])) {
        log_activity($pdo, (int)$_SESSION['user_id'], 'LOGOUT');
    }
    end_session();
    flash('success', 'You have been logged out.');
}
redirect('index.php');
