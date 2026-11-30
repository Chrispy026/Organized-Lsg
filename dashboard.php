<?php
/*
 * dashboard.php – the page an officer or admin sees after logging in.
 *
 * Top:     cards that open each module.
 * Bottom:  "Needs your attention" (things you should act on), "Recent updates" (your latest
 *          notifications) and "Latest documents" of your committee.
 *
 * Every list is built from data that already exists, using the SAME privacy rules as the rest
 * of the system (NFR-011, FR-003):
 *   - unassigned requests show only the reference number and type, never the student's name;
 *   - documents are limited to YOUR committee.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';
require __DIR__ . '/includes/requests.php';

// If nobody is logged in (or the account is inactive), this line redirects away and the
// rest of the page never runs. It returns the current user's details otherwise.
$user    = require_login($pdo);
$isAdmin = $user['role'] === 'admin';
$isExec  = is_exec($user);     // President / Vice President: view-only, sees all committees

/* ===================== "Needs your attention" ===================== */
$attention = [];

// Small helper that adds one item to a list.
// "&$list" means "pass the REAL array, not a copy" (like  std::vector<Item>& list  in C++),
// so the function can add to it.
function add_item(array &$list, string $tag, string $tagClass, string $title, string $meta, string $url): void
{
    $list[] = ['tag' => $tag, 'tagClass' => $tagClass, 'title' => $title, 'meta' => $meta, 'url' => $url];
}

// 1. Requests nobody has claimed yet (all officers and admins can claim). Executives do not handle requests.
$unassignedCount = 0;
$rows = [];
if (!$isExec) {
$unassignedCount = (int)$pdo->query('SELECT COUNT(*) FROM requests WHERE assigned_to IS NULL')->fetchColumn();
$rows = $pdo->query(
    "SELECT r.id, r.reference_no, r.category, r.priority, r.created_at FROM requests r
      WHERE r.assigned_to IS NULL ORDER BY " . PRIORITY_ORDER_SQL . ", r.created_at DESC, r.id DESC LIMIT 3"
)->fetchAll();
foreach ($rows as $r) {
    $flag = in_array($r['priority'], ['High', 'Urgent'], true) ? $r['priority'] . ' priority · ' : '';
    add_item($attention, 'Request', 'tag-request', 'New request waiting to be claimed',
        $flag . $r['reference_no'] . ' · ' . $r['category'] . ' · ' . substr($r['created_at'], 0, 16),
        'request_view.php?id=' . (int)$r['id']);
}
if ($unassignedCount > count($rows)) {
    add_item($attention, 'Request', 'tag-request', 'See all ' . $unassignedCount . ' unassigned requests',
        'Open the Unassigned tab', 'requests.php?view=unassigned');
}
}

// 2. My requests that are still open (Submitted or In Review).
$myOpenCount = 0;
if (!$isExec) {
$stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE assigned_to = :me AND status IN ('Submitted', 'In Review')");
$stmt->execute([':me' => $user['id']]);
$myOpenCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT id, reference_no, category, status FROM requests
      WHERE assigned_to = :me AND status IN ('Submitted', 'In Review')
      ORDER BY status_changed_at DESC, id DESC LIMIT 3"
);
$stmt->execute([':me' => $user['id']]);
$rows = $stmt->fetchAll();
foreach ($rows as $r) {
    add_item($attention, 'Request', 'tag-request', 'Your request needs action: ' . $r['status'],
        $r['reference_no'] . ' · ' . $r['category'], 'request_view.php?id=' . (int)$r['id']);
}
if ($myOpenCount > count($rows)) {
    add_item($attention, 'Request', 'tag-request', 'See all ' . $myOpenCount . ' of your open requests',
        'Open My requests', 'requests.php?view=mine');
}
}

// 3. Documents of MY committee waiting for review (FR-003: other committees' files never appear).
$reviewCount = 0;
if ($isExec || $user['committee_id'] !== null) {
    $scope  = $isExec ? '1 = 1' : 'committee_id = :c';          // executives see every committee
    $scopeP = $isExec ? [] : [':c' => $user['committee_id']];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE $scope AND status = 'For Review'");
    $stmt->execute($scopeP);
    $reviewCount = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT id, title, category FROM documents
          WHERE $scope AND status = 'For Review'
          ORDER BY status_changed_at DESC, id DESC LIMIT 3"
    );
    $stmt->execute($scopeP);
    $rows = $stmt->fetchAll();
    foreach ($rows as $d) {
        add_item($attention, 'Document', 'tag-document', $d['title'], 'For Review · ' . $d['category'],
            'document_view.php?id=' . (int)$d['id']);
    }
    if ($reviewCount > count($rows)) {
        add_item($attention, 'Document', 'tag-document', 'See all ' . $reviewCount . ' documents waiting for review',
            'Open the document list', 'documents.php?status=For+Review');
    }
}

// 4. Admins: accounts waiting for approval.
$pendingCount = 0;
if ($isAdmin) {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
    $rows = $pdo->query(
        "SELECT full_name, created_at FROM users WHERE status = 'pending' ORDER BY created_at LIMIT 3"
    )->fetchAll();
    foreach ($rows as $a) {
        add_item($attention, 'Account', 'tag-account', $a['full_name'] . ' is waiting for approval',
            'Requested ' . substr($a['created_at'], 0, 16), 'admin_accounts.php');
    }
    if ($pendingCount > count($rows)) {
        add_item($attention, 'Account', 'tag-account', 'See all ' . $pendingCount . ' pending accounts',
            'Open Manage Accounts', 'admin_accounts.php');
    }
}

// The number in the heading = how many real things need attention
// (not the number of rows, because the "See all ..." rows are shortcuts, not things).
$attentionTotal = $unassignedCount + $myOpenCount + $reviewCount + $pendingCount;

// Open requests grouped by category (officers and admins only).
$catSummary = [];
if (!$isExec) {
    $catSummary = $pdo->query(
        "SELECT category,
                SUM(CASE WHEN status IN ('Submitted','In Review') THEN 1 ELSE 0 END) AS open_n,
                SUM(CASE WHEN status IN ('Submitted','In Review') AND priority IN ('High','Urgent') THEN 1 ELSE 0 END) AS urgent_n,
                COUNT(*) AS total_n
           FROM requests GROUP BY category ORDER BY category"
    )->fetchAll();
}

/* ===================== "Recent updates" (my notifications) ===================== */
$stmt = $pdo->prepare(
    'SELECT n.id, n.message, n.is_read, n.created_at
       FROM notifications n
      WHERE n.recipient_user_id = :me
      ORDER BY n.id DESC LIMIT 6'
);
$stmt->execute([':me' => $user['id']]);
$updates = $stmt->fetchAll();

/* ===================== "Latest documents" of my committee ===================== */
$latestDocs = [];
if ($isExec || $user['committee_id'] !== null) {
    $stmt = $pdo->prepare(
        'SELECT d.id, d.title, d.category, d.status, d.created_at, c.name AS committee FROM documents d
           JOIN committees c ON c.id = d.committee_id
          ' . ($isExec ? '' : 'WHERE d.committee_id = :c ') . 'ORDER BY d.created_at DESC, d.id DESC LIMIT 5'
    );
    $stmt->execute($isExec ? [] : [':c' => $user['committee_id']]);
    $latestDocs = $stmt->fetchAll();
}

/* ===================== "Upcoming" (activities and task due dates) ===================== */
$upcoming = array_slice(upcoming_items($pdo, $user, 14), 0, 6);

/* ===================== Executives: document progress per committee ===================== */
$progress = [];
if ($isExec) {
    $progress = $pdo->query(
        "SELECT c.name AS committee,
                SUM(CASE WHEN d.status = 'Draft' THEN 1 ELSE 0 END)      AS draft,
                SUM(CASE WHEN d.status = 'For Review' THEN 1 ELSE 0 END) AS review,
                SUM(CASE WHEN d.status = 'Approved' THEN 1 ELSE 0 END)   AS approved,
                SUM(CASE WHEN d.status = 'Archived' THEN 1 ELSE 0 END)   AS archived
           FROM committees c LEFT JOIN documents d ON d.committee_id = c.id
          GROUP BY c.id, c.name ORDER BY c.name"
    )->fetchAll();
}

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>

    <h1>Welcome, <?= e($user['full_name']) ?></h1>
    <p class="subtitle">
        Role: <strong><?= e($user['role']) ?></strong> &nbsp;|&nbsp;
        Committee: <strong><?= e($user['committee'] ?? 'None') ?></strong>
        <?php if (!empty($user['position'])): ?>&nbsp;|&nbsp; Position: <strong><?= e($user['position']) ?></strong><?php endif; ?>
    </p>
    <?php if ($isExec): ?>
        <p class="exec-note">View-only role: you can follow the progress of documents, activities, tasks and reports across all committees. Use the menu on the left.</p>
    <?php endif; ?>

    <!-- ================= Shortcuts panel ================= -->
    <div class="dash-grid">

        <section class="panel" aria-labelledby="attention-title">
            <h2 id="attention-title">Needs your attention
                <?php if ($attentionTotal > 0): ?><span class="count"><?= $attentionTotal ?></span><?php endif; ?>
            </h2>
            <?php if (!$attention): ?>
                <p class="panel-empty">Nothing needs your attention right now.</p>
            <?php else: ?>
                <ul class="feed">
                    <?php foreach ($attention as $item): ?>
                        <li>
                            <a href="<?= e($item['url']) ?>">
                                <span class="tag <?= e($item['tagClass']) ?>"><?= e($item['tag']) ?></span>
                                <span>
                                    <span class="feed-title"><?= e($item['title']) ?></span>
                                    <span class="feed-meta"><?= e($item['meta']) ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="updates-title">
            <h2 id="updates-title">Recent updates</h2>
            <?php if (!$updates): ?>
                <p class="panel-empty">No updates yet. You will see status changes and assignments here.</p>
            <?php else: ?>
                <ul class="feed">
                    <?php foreach ($updates as $u): ?>
                        <li class="<?= $u['is_read'] ? '' : 'feed-unread' ?>">
                            <!-- notification_open.php marks it read and jumps straight to the request -->
                            <a href="notification_open.php?id=<?= (int)$u['id'] ?>">
                                <span class="tag tag-update">Update</span>
                                <span>
                                    <span class="feed-title"><?= e($u['message']) ?></span>
                                    <span class="feed-meta"><?= e(substr($u['created_at'], 0, 16)) ?><?= $u['is_read'] ? '' : ' · new' ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="panel-more"><a href="notifications.php">View all notifications</a></p>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="up-title">
            <h2 id="up-title">Upcoming</h2>
            <?php if (!$upcoming): ?>
                <p class="panel-empty">No activities or task deadlines in the next 14 days.</p>
            <?php else: ?>
                <ul class="feed">
                    <?php foreach ($upcoming as $it): ?>
                        <li><a href="<?= e($it['url']) ?>">
                            <span class="tag <?= e($it['labelClass']) ?>"><?= e($it['label']) ?></span>
                            <span><span class="feed-title"><?= e($it['title']) ?></span>
                                  <span class="feed-meta"><?= e($it['tag']) ?> · <?= e($it['meta']) ?></span></span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
                <p class="panel-more"><a href="calendar.php">Open the calendar</a></p>
            <?php endif; ?>
        </section>

        <?php if (!$isExec): ?>
        <section class="panel panel-wide" aria-labelledby="cat-title">
            <h2 id="cat-title">Requests by category</h2>
            <?php if (!$catSummary): ?>
                <p class="panel-empty">No student requests yet.</p>
            <?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Category</th><th>Open</th><th>High / Urgent</th><th>All time</th></tr></thead>
                <tbody>
                <?php foreach ($catSummary as $c): ?>
                    <tr><td data-label="Category"><a href="requests.php?view=<?= $isAdmin ? 'all' : 'unassigned' ?>&amp;category=<?= urlencode($c['category']) ?>"><?= e($c['category']) ?></a></td>
                        <td data-label="Open"><?= (int)$c['open_n'] ?></td>
                        <td data-label="High / Urgent"><?= (int)$c['urgent_n'] ?></td>
                        <td data-label="All time"><?= (int)$c['total_n'] ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <p class="panel-more"><a href="requests.php">Open requests</a></p>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($isExec): ?>
        <section class="panel panel-wide" aria-labelledby="prog-title">
            <h2 id="prog-title">Document progress by committee</h2>
            <div class="table-wrap"><table>
                <thead><tr><th>Committee</th><th>Draft</th><th>For Review</th><th>Approved</th><th>Archived</th></tr></thead>
                <tbody>
                <?php foreach ($progress as $p): ?>
                    <tr><td data-label="Committee"><?= e($p['committee']) ?></td><td data-label="Draft"><?= (int)$p['draft'] ?></td>
                        <td data-label="For Review"><?= (int)$p['review'] ?></td><td data-label="Approved"><?= (int)$p['approved'] ?></td>
                        <td data-label="Archived"><?= (int)$p['archived'] ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <p class="panel-more"><a href="documents.php">Open all documents</a></p>
        </section>
        <?php endif; ?>

        <?php if ($isExec || $user['committee_id'] !== null): ?>
        <section class="panel panel-wide" aria-labelledby="docs-title">
            <h2 id="docs-title"><?= $isExec ? 'Latest documents (all committees)' : 'Latest documents in ' . e($user['committee']) ?></h2>
            <?php if (!$latestDocs): ?>
                <p class="panel-empty">No documents uploaded yet.</p>
            <?php else: ?>
                <ul class="feed">
                    <?php foreach ($latestDocs as $d): ?>
                        <li>
                            <a href="document_view.php?id=<?= (int)$d['id'] ?>">
                                <span class="tag tag-document">Document</span>
                                <span>
                                    <span class="feed-title"><?= e($d['title']) ?></span>
                                    <span class="feed-meta"><?= $isExec ? e($d['committee']) . ' · ' : '' ?><?= e($d['category']) ?> · <?= e($d['status']) ?> · <?= e(substr($d['created_at'], 0, 16)) ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="panel-more"><a href="documents.php">View all documents</a></p>
            <?php endif; ?>
        </section>
        <?php endif; ?>

    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
