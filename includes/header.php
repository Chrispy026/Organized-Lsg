<?php
/*
 * header.php – the top of every page.
 *   - Logged-in staff get the SIDEBAR layout (menu on the left, page on the right).
 *   - Visitors (home page, student pages, staff login) get a slim top bar instead.
 * A page sets $pageTitle (and $user if someone is logged in) and then does:
 *     require __DIR__ . '/includes/header.php';
 * footer.php closes whatever this file opens.
 */
$user = $user ?? null;

// Unread notifications for the sidebar badge (FR-016). try/catch keeps the page alive if the table is missing.
$unread = 0;
if ($user && isset($pdo)) {
    try {
        $c = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_user_id = :u AND is_read = 0');
        $c->execute([':u' => $user['id']]);
        $unread = (int)$c->fetchColumn();
    } catch (Throwable $e) {
        $unread = 0;
    }
}

// Small inline icons (simple shapes, no external files needed).
if (!function_exists('nav_icon')) {
    function nav_icon(string $name): string
    {
        $paths = [
            'home'     => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
            'file'     => '<path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5"/>',
            'inbox'    => '<path d="M3 13l3-9h12l3 9v7H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
            'check'    => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12l3 3 5-6"/>',
            'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6"/><path d="M16 5a3.5 3.5 0 0 1 0 7M18 14c2.5.6 3.5 2.4 3.5 6"/>',
            'coins'    => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
            'chart'    => '<path d="M4 20V4M4 20h16"/><path d="M8 16v-5M12 16V8M16 16v-8"/>',
            'bell'     => '<path d="M6 17V11a6 6 0 0 1 12 0v6l2 2H4z"/><path d="M10 21h4"/>',
            'shield'   => '<path d="M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z"/>',
            'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
            'logout'   => '<path d="M9 21H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h4M16 17l5-5-5-5M21 12H9"/>',
        ];
        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
             . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
             . ($paths[$name] ?? '') . '</svg>';
    }
}

$withSidebar = (bool)$user;
$here = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800&family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="theme.css">
    <title><?= e($pageTitle ?? 'OrganizED') ?> – OrganizED</title>
</head>
<body class="<?= $withSidebar ? 'app' : 'pub' ?>">
<div class="bg-logo" aria-hidden="true"></div>

<?php if ($withSidebar): ?>
    <?php
    $role   = $user['role'];
    $isExec = $role === 'executive';
    $isAdm  = $role === 'admin';
    $isFisc = ($user['committee'] ?? '') === 'Fiscal';
    // [file, label, icon, files that count as "this section", visible?]
    $menu = [
        ['dashboard.php',     'Dashboard',     'home',     ['dashboard.php'], true],
        ['documents.php',     'Documents',     'file',     ['documents.php', 'document_view.php', 'document_upload.php'], true],
        ['requests.php',      'Requests',      'inbox',    ['requests.php', 'request_view.php'], !$isExec],
        ['calendar.php',      'Calendar',      'calendar', ['calendar.php', 'activity_form.php', 'activity_view.php'], true],
        ['tasks.php',         'Tasks',         'check',    ['tasks.php'], true],
        ['attendance.php',    'Attendance',    'users',    ['attendance.php'], true],
        ['finance.php',       'Finance',       'coins',    ['finance.php'], $isFisc || $isExec],
        ['reports.php',       'Reports',       'chart',    ['reports.php'], true],
        ['notifications.php', 'Notifications', 'bell',     ['notifications.php'], !$isExec],
        ['admin_accounts.php','Manage Accounts','shield',  ['admin_accounts.php'], $isAdm],
        ['admin_log.php',     'Activity Log',  'list',     ['admin_log.php'], $isAdm],
    ];
    ?>
    <a class="skip" href="#main">Skip to content</a>
    <button type="button" class="menu-toggle" aria-controls="sidebar" aria-expanded="false">&#9776; Menu</button>
    <div class="shell">
        <aside class="sidebar" id="sidebar" aria-label="Main menu">
            <a href="dashboard.php" class="brand">
                <img src="logo1.png" alt="" width="44" height="44">
                <span>OrganizED</span>
            </a>
            <nav>
                <?php foreach ($menu as [$file, $label, $icon, $group, $visible]): ?>
                    <?php if (!$visible) { continue; } ?>
                    <a href="<?= e($file) ?>" class="<?= in_array($here, $group, true) ? 'current' : '' ?>"
                       <?= in_array($here, $group, true) ? 'aria-current="page"' : '' ?>>
                        <?= nav_icon($icon) ?><span><?= e($label) ?></span>
                        <?= ($file === 'notifications.php' && $unread > 0) ? '<span class="count">' . $unread . '</span>' : '' ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="side-user">
                <strong><?= e($user['full_name']) ?></strong>
                <span><?= e(($user['position'] ?? '') !== '' && $user['position'] !== null ? $user['position'] : ucfirst($user['role'])) ?><?= !empty($user['committee']) ? ' · ' . e($user['committee']) : '' ?></span>
                <!-- Logout is a small POST form (with CSRF token) so other sites can't log you out. -->
                <form action="logout.php" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" class="logout"><?= nav_icon('logout') ?> Logout</button>
                </form>
            </div>
        </aside>
        <div class="content" id="main">
<?php else: ?>
    <a class="skip" href="#main">Skip to content</a>
    <header class="pubbar">
        <a href="index.php" class="brand">
            <img src="logo1.png" alt="" width="44" height="44">
            <span>OrganizED</span>
        </a>
        <nav aria-label="Main">
            <a href="index.php">Home</a>
            <a href="request_form.php">Submit a request</a>
            <a href="request_status.php">Track a request</a>
            <a href="staff_login.php" class="pill-link">Staff login</a>
        </nav>
    </header>
    <div class="content pubcontent" id="main">
<?php endif; ?>
