<?php
/*
 * register.php – receives the Request-an-Account form (FR-002).
 *
 * IMPORTANT DESIGN RULE: the visitor NEVER chooses a role. Every new account is saved as
 * status = 'pending' with role = NULL. Only an administrator can approve it (admin_accounts.php)
 * and decide the role. Otherwise anyone could register as "admin" and see every committee's papers.
 *
 * Why validate here when the browser already checks the form? Browser (JavaScript/HTML)
 * checks are only for convenience – anyone can bypass them. The SERVER check is the real one.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('staff_login.php');
}
csrf_check();

$name        = trim($_POST['full_name'] ?? '');
$email       = strtolower(trim($_POST['email'] ?? ''));
$committeeId = (int)($_POST['committee_id'] ?? 0);   // (int) turns the text into a number
$password    = $_POST['password'] ?? '';
$confirm     = $_POST['confirm'] ?? '';

// Helper: show an error on the register form and stop.
function fail(string $message): void
{
    flash('error', $message, 'register-form');
    redirect('staff_login.php');
}

// ---- Validation: check everything BEFORE touching the database ----
if ($name === '' || mb_strlen($name) > 100) {
    fail('Please enter your full name (max 100 characters).');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    fail('Please enter a valid email address.');
}
if (strlen($password) < 8) {
    fail('Password must be at least 8 characters.');
}
if ($password !== $confirm) {
    fail('Passwords do not match.');
}

// The committee id must really exist (someone could send a fake number).
$stmt = $pdo->prepare('SELECT id FROM committees WHERE id = :id');
$stmt->execute([':id' => $committeeId]);
if (!$stmt->fetch()) {
    fail('Please choose a committee.');
}

// Is the email already used?
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
$stmt->execute([':email' => $email]);
if ($stmt->fetch()) {
    fail('An account with this email already exists.');
}

// ---- Save the account ----
// password_hash() turns "mypassword" into a long scrambled string such as
// $2y$10$K8... that CANNOT be turned back into the password. PASSWORD_DEFAULT lets PHP
// pick the current best algorithm (bcrypt). Each hash includes a random "salt", so two
// users with the same password get different hashes.
$hash = password_hash($password, PASSWORD_DEFAULT);

// status is not in this query on purpose: the database default is 'pending', and role stays NULL.
$stmt = $pdo->prepare(
    'INSERT INTO users (full_name, email, password_hash, committee_id)
     VALUES (:name, :email, :hash, :committee)'
);
$stmt->execute([
    ':name'      => $name,
    ':email'     => $email,
    ':hash'      => $hash,
    ':committee' => $committeeId,
]);

log_activity($pdo, (int)$pdo->lastInsertId(), 'REGISTER', $email);

flash('success', 'Request sent! Please wait for an administrator to approve your account.', 'login-form');
redirect('staff_login.php');
