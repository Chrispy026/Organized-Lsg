<?php
/*
 * staff_login.php – the staff page with the Login form and the Request-an-Account form.
 * (This used to be index.php. index.php is now the public HOME page.)
 *
 * This page only DISPLAYS the forms. The forms send their data to:
 *     login.php     (Login form)
 *     register.php  (Request-an-Account form)
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

// Already logged in? Skip the login page.
if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

// Fill the committee dropdown from the database (so admins can change the list without
// touching the code).  fetchAll() returns every row.
$committees = $pdo->query('SELECT id, name FROM committees ORDER BY name')->fetchAll();

// One-time message from login.php / register.php (or null).
$flash      = get_flash();
$activeForm = $flash['form'] ?? 'login-form';   // which form to show first

$pageTitle = 'Staff login';
require __DIR__ . '/includes/header.php';
?>

<main class="box">
    <div class="container">

        <!-- ============ LOGIN (FR-001) ============ -->
        <div class="form-box <?= $activeForm === 'login-form' ? 'active' : '' ?>" id="login-form">
            <!-- method="post" = send data in the request body (not in the URL, which would
                 show the password!).  action = the PHP file that receives it. -->
            <form action="login.php" method="post">
                <h2>Login</h2>
                <?= csrf_field() ?>

                <label for="login-email">Email</label>
                <input type="email" id="login-email" name="email" placeholder="you@example.com"
                       autocomplete="username" required>

                <label for="login-password">Password</label>
                <input type="password" id="login-password" name="password" placeholder="Password"
                       autocomplete="current-password" required>

                <?php if ($flash && $flash['form'] === 'login-form'): ?>
                    <p class="message <?= e($flash['type']) ?>" role="alert"><?= e($flash['text']) ?></p>
                <?php endif; ?>

                <button type="submit">Login</button>
                <p>Don't have an account? <a href="#" data-show="register-form">Request an account</a></p>
                <p class="student-links">Are you a student? No account needed:<br>
                    <a href="request_form.php">Submit a request</a> &middot;
                    <a href="request_status.php">Track a request</a> &middot;
                    <a href="index.php">Home</a></p>
            </form>
        </div>

        <!-- ============ REQUEST AN ACCOUNT (FR-002) ============ -->
        <div class="form-box <?= $activeForm === 'register-form' ? 'active' : '' ?>" id="register-form">
            <form action="register.php" method="post" id="register">
                <h2>Request an Account</h2>
                <?= csrf_field() ?>

                <!-- The "name" attribute is the key PHP uses:  $_POST['full_name'] -->
                <label for="reg-name">Full name</label>
                <input type="text" id="reg-name" name="full_name" placeholder="Full name"
                       autocomplete="name" maxlength="100" required>

                <label for="reg-email">Email</label>
                <input type="email" id="reg-email" name="email" placeholder="you@example.com"
                       autocomplete="email" maxlength="150" required>

                <label for="reg-committee">Committee</label>
                <select id="reg-committee" name="committee_id" required>
                    <option value="">Select your committee</option>
                    <?php foreach ($committees as $c): ?>
                        <!-- foreach = repeat this line once for every committee row -->
                        <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="reg-password">Password</label>
                <input type="password" id="reg-password" name="password" placeholder="At least 8 characters"
                       autocomplete="new-password" minlength="8" required>

                <label for="reg-confirm">Confirm password</label>
                <input type="password" id="reg-confirm" name="confirm" placeholder="Re-enter password"
                       autocomplete="new-password" required>

                <p class="note">Your account stays <strong>Pending</strong> until an administrator
                   approves it and assigns your role.</p>

                <p class="message <?= ($flash && $flash['form'] === 'register-form') ? e($flash['type']) : '' ?>"
                   id="register-message" role="alert"><?php
                    if ($flash && $flash['form'] === 'register-form') { echo e($flash['text']); }
                ?></p>

                <button type="submit">Submit Request</button>
                <p>Already have an account? <a href="#" data-show="login-form">Login</a></p>
            </form>
        </div>

    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
