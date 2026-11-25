<?php
/*
 * login.php – receives the Login form (FR-001, NFR-002). Prints no HTML: it checks the
 * credentials, then redirects to the dashboard (success) or back to index.php (failure).
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

// Someone typed login.php in the address bar (a GET request) – send them to the form.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('staff_login.php');
}
csrf_check();

// $_POST holds what the form sent. trim() removes accidental spaces.
// strtolower() makes emails case-insensitive (Ana@x.com == ana@x.com).
$email    = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';

// Look the user up by email using a prepared statement (see auth.php for why).
$stmt = $pdo->prepare('SELECT id, password_hash, status FROM users WHERE email = :email');
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

// password_verify() hashes what was typed and compares it with the stored hash.
// We never store or compare real passwords.
// Same message for "unknown email" and "wrong password" so attackers can't learn which
// emails have accounts.
if (!$user || !password_verify($password, $user['password_hash'])) {
    log_activity($pdo, $user['id'] ?? null, 'LOGIN_FAILED', $email);
    flash('error', 'Invalid email or password.');
    redirect('staff_login.php');
}

// Password is correct, but is the account allowed in? (admin approval workflow)
if ($user['status'] === 'pending') {
    flash('error', 'Your account is still waiting for admin approval.');
    redirect('staff_login.php');
}
if ($user['status'] === 'rejected') {
    flash('error', 'Your account request was not approved.');
    redirect('staff_login.php');
}
if ($user['status'] === 'deactivated') {
    flash('error', 'This account has been deactivated. Contact an administrator.');
    redirect('staff_login.php');
}

// SUCCESS.
// session_regenerate_id gives the visitor a NEW session ID at the moment of login.
// This blocks "session fixation" (an attacker pre-planting a known session ID).
session_regenerate_id(true);
$_SESSION['user_id']       = (int)$user['id'];   // <- this line is what "logged in" means
$_SESSION['last_activity'] = time();

log_activity($pdo, (int)$user['id'], 'LOGIN');
redirect('dashboard.php');
