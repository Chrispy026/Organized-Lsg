<?php
/*
 * setup_admin.php – creates the FIRST administrator account.
 *
 * Why is this needed? Every new account must be approved by an admin, but at the very
 * start there is no admin to approve anyone (chicken-and-egg). So this page creates
 * one. It refuses to run once any admin exists.
 *
 * >>> After you use it, DELETE this file (or at least don't upload it to a public server). <<<
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

$adminExists = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
$message = '';
$done    = false;

if (!$adminExists && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name     = trim($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $message = 'Enter a name, a valid email and a password of at least 8 characters.';
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, status)
             VALUES (:name, :email, :hash, 'admin', 'active')"
        );
        $stmt->execute([
            ':name'  => $name,
            ':email' => $email,
            ':hash'  => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $done = true;
    }
}

$pageTitle = 'First-time setup';
require __DIR__ . '/includes/header.php';
?>
<main class="box">
    <div class="container">
        <div class="form-box active">
            <?php if ($done): ?>
                <h2>Admin created</h2>
                <p class="message success">Done! Now <strong>delete setup_admin.php</strong> and log in.</p>
                <p><a href="staff_login.php">Go to login</a></p>
            <?php elseif ($adminExists): ?>
                <h2>Setup finished</h2>
                <p>An administrator already exists. Please delete this file.</p>
                <p><a href="staff_login.php">Go to login</a></p>
            <?php else: ?>
                <form method="post">
                    <h2>Create first admin</h2>
                    <?= csrf_field() ?>
                    <label for="n">Full name</label>
                    <input id="n" type="text" name="full_name" required>
                    <label for="e">Email</label>
                    <input id="e" type="email" name="email" required>
                    <label for="p">Password (8+ characters)</label>
                    <input id="p" type="password" name="password" minlength="8" required>
                    <?php if ($message): ?><p class="message error"><?= e($message) ?></p><?php endif; ?>
                    <button type="submit">Create admin</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
