<?php
/*
 * header.php – the top of every page (HTML head + navigation bar).
 * A page sets $pageTitle (and $user if someone is logged in) and then does:
 *     require __DIR__ . '/includes/header.php';
 * Writing the navbar once here means we never copy-paste it into every page.
 *
 * <?= ... ?> is shorthand for "print this value".
 */
$user = $user ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <title><?= e($pageTitle ?? 'OrganizED') ?> – OrganizED</title>
</head>
<body>

<header>
    <nav class="navbar">
        <a href="<?= $user ? 'dashboard.php' : 'index.php' ?>" class="logo">
            <img src="logo1.png" alt="" width="100">
            <span>OrganizED</span>
        </a>

        <?php if ($user): ?>
        <div class="nav-right">
            <a href="documents.php">Documents</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a href="admin_accounts.php">Manage Accounts</a>
                <a href="admin_log.php">Activity Log</a>
            <?php endif; ?>
            <span class="who"><?= e($user['full_name']) ?> (<?= e($user['role']) ?>)</span>
            <!-- Logout is a small POST form (with CSRF token) so other sites can't log you out. -->
            <form action="logout.php" method="post" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn-small btn-light">Logout</button>
            </form>
        </div>
        <?php endif; ?>
    </nav>
</header>
