<?php
/*
 * dashboard.php – the page an officer or admin sees after logging in.
 * It is a placeholder for now: later, each card becomes a real module.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';

// If nobody is logged in (or the account is inactive), this line redirects away and the
// rest of the page never runs. It returns the current user's details otherwise.
$user = require_login($pdo);

// The modules from your SRS, in build order: [title, requirement IDs, description].
$modules = [
    ['Documents',  'FR-004 to FR-008', 'Upload, search, download and track documents.'],
    ['Requests',   'FR-011 to FR-016', 'Student requests, status and history.'],
    ['Tasks & Calendar', 'FR-017 to FR-020', 'Activities, task assignment and status.'],
    ['Reports',    'FR-022 to FR-026', 'Attendance, financial and activity reports.'],
];

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>

    <h1>Welcome, <?= e($user['full_name']) ?></h1>
    <p class="subtitle">
        Role: <strong><?= e($user['role']) ?></strong> &nbsp;|&nbsp;
        Committee: <strong><?= e($user['committee'] ?? 'None') ?></strong>
    </p>

    <div class="cards">
        <?php foreach ($modules as [$title, $ids, $text]): ?>
            <div class="card">
                <h3><?= e($title) ?></h3>
                <p><?= e($text) ?></p>
                <span class="badge"><?= e($ids) ?> · coming soon</span>
            </div>
        <?php endforeach; ?>

        <?php if ($user['role'] === 'admin'): ?>
            <!-- Only admins ever see this card (and admin_accounts.php refuses non-admins anyway) -->
            <a class="card card-link" href="admin_accounts.php">
                <h3>Manage Accounts</h3>
                <p>Approve new officers, assign roles and committees.</p>
                <span class="badge">FR-002</span>
            </a>
        <?php endif; ?>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
