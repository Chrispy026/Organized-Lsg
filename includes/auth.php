<?php
/*
 * auth.php – shared helper functions used by almost every page.
 *
 * A "function" is a named block of code you can reuse:  e('<b>hi</b>')
 * Put   require __DIR__ . '/includes/auth.php';   at the top of a page to get them all.
 *
 * KEY IDEA – SESSIONS
 * The web is "stateless": the server forgets you between page loads.
 * A SESSION fixes that. PHP gives your browser a random ID stored in a cookie, and keeps
 * a private array on the server called $_SESSION that belongs to that ID.
 * When you log in we write  $_SESSION['user_id'] = 5;  On the next page we read it back
 * and know "this browser is user 5".
 */

const SESSION_TIMEOUT = 1800;   // 30 minutes, in seconds  (NFR-002: auto sign-out)

// httponly = JavaScript cannot read the session cookie (blocks cookie theft via XSS).
// samesite = the cookie is not sent on requests started by other websites.
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();   // must run before any HTML is printed


/* ------------------------------------------------------------------
 * Small utilities
 * ------------------------------------------------------------------ */

// e() = "escape". ALWAYS wrap user-supplied text in e() before printing it in HTML.
// If someone registers with the name  <script>alert(1)</script>  e() turns the < > into
// harmless text instead of letting the browser run it (this attack is called XSS).
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Send the browser to another page, then stop running this script.
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// A "flash message" is a one-time message stored in the session.
// login.php sets it, redirects to index.php, index.php shows it once, then it is deleted.
// $form says which form on index.php should be visible ('login-form' or 'register-form').
function flash(string $type, string $text, string $form = 'login-form'): void
{
    $_SESSION['flash'] = ['type' => $type, 'text' => $text, 'form' => $form];
}

function get_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;   // ?? means "use this if it exists, otherwise null"
    unset($_SESSION['flash']);         // delete it so it only shows once
    return $f;
}

// Print the flash message (used on pages other than index.php).
function render_flash(): void
{
    if ($f = get_flash()) {
        echo '<p class="message ' . e($f['type']) . '" role="alert">' . e($f['text']) . '</p>';
    }
}

// Completely forget the current visitor (used for logout and timeouts).
function end_session(): void
{
    $_SESSION = [];
    session_destroy();
    session_start();               // start a fresh, empty session so we can still use flash()
    session_regenerate_id(true);   // give the visitor a brand-new session ID
}


/* ------------------------------------------------------------------
 * CSRF protection
 * An attacker's website could secretly submit a form to OUR site using YOUR logged-in
 * browser (e.g. "approve this account"). To stop that, every form carries a secret random
 * token that only our own pages know. If the token is missing or wrong we refuse.
 * ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));   // 64 random characters
    }
    return $_SESSION['csrf'];
}

// Prints a hidden <input> to place inside every <form method="post">.
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

// Call at the top of any code that handles a submitted form.
function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    // hash_equals compares safely (not vulnerable to timing attacks).
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(403);
        exit('Invalid form token. Go back, refresh the page and try again.');
    }
}


/* ------------------------------------------------------------------
 * Login checks
 * ------------------------------------------------------------------ */

// Put at the top of any page that needs a logged-in user. Returns that user's details.
function require_login(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) {
        flash('error', 'Please log in first.');
        redirect('staff_login.php');
    }

    // 30-minute inactivity rule: compare "now" with the last time this user did anything.
    if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_TIMEOUT) {
        end_session();
        flash('error', 'You were signed out after 30 minutes of inactivity.');
        redirect('staff_login.php');
    }
    $_SESSION['last_activity'] = time();   // reset the stopwatch

    // Re-read the user from the database on EVERY page load, so if an admin deactivates
    // someone or changes their role, it takes effect immediately.
    //
    // PREPARED STATEMENT: the :id is a placeholder. We send the SQL and the value
    // separately, so the value can never be mistaken for SQL code (stops "SQL injection").
    // NEVER build SQL by joining strings with user input.
    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.position, u.status, u.committee_id, c.name AS committee
           FROM users u
           LEFT JOIN committees c ON c.id = u.committee_id
          WHERE u.id = :id'
    );
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();   // one row as an array, or false if none

    if (!$user || $user['status'] !== 'active') {
        end_session();
        flash('error', 'Your account is not active.');
        redirect('staff_login.php');
    }
    return $user;
}

// Show an "Access denied" page and stop (used by the new role checks below).
function deny_page(array $user, string $message): void
{
    http_response_code(403);
    $pageTitle = 'Access denied';
    require __DIR__ . '/header.php';      // shares this function's variables ($user, $pageTitle)
    echo '<main class="page"><h1>Access denied</h1><p class="empty">' . e($message) . '</p>'
       . '<p class="empty"><a href="dashboard.php">Back to dashboard</a></p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

// ROLES: admin (manages everything), officer (works in a committee),
//        executive (President / Vice President: can VIEW everything, can change nothing).
function is_exec(array $user): bool   { return $user['role'] === 'executive'; }
function is_editor(array $user): bool { return in_array($user['role'], ['admin', 'officer'], true); }
function is_fiscal(array $user): bool { return ($user['committee'] ?? '') === 'Fiscal'; }

// Put at the top of any page/action that CHANGES data: executives are stopped here (view-only).
function require_editor(array $user): void
{
    if (!is_editor($user)) {
        deny_page($user, 'Your role (' . ($user['position'] ?: 'executive') . ') can view this system but cannot make changes.');
    }
}

// Same as require_login, but only admins may continue (RBAC in action!).
function require_admin(PDO $pdo): array
{
    $user = require_login($pdo);
    if ($user['role'] !== 'admin') {
        http_response_code(403);   // 403 = Forbidden
        exit('Access denied: administrators only.');
    }
    return $user;
}

// Write a line to the activity log (FR-027).
function log_activity(PDO $pdo, ?int $userId, string $action, string $detail = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO activity_log (user_id, action, detail) VALUES (:u, :a, :d)'
    );
    $stmt->execute([':u' => $userId, ':a' => $action, ':d' => $detail]);
}
