<?php
/*
 * documents.php – the document list with search (FR-006) restricted by committee (FR-003).
 *
 * "GET" requests: the search form uses method="get", so the filters appear in the URL
 * (documents.php?q=budget&status=Approved). The values arrive in the $_GET array.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/documents.php';

$user   = require_login($pdo);
$isExec = is_exec($user);   // President / Vice President: sees ALL committees, view-only

/* ---------- 1. Read and clean the search filters ---------- */
// $_GET is a built-in array filled by PHP from the URL, e.g. ?q=budget gives $_GET['q'] = "budget".
// "??" gives a default when the key is missing (C++: map.count(key) ? map[key] : "").
$q        = trim($_GET['q'] ?? '');
$category = $_GET['category'] ?? '';
$status   = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo   = $_GET['date_to'] ?? '';
$page     = max(1, (int)($_GET['page'] ?? 1));

// Never trust the URL: throw away anything that isn't a valid value.
if (!in_array($category, DOCUMENT_CATEGORIES, true)) { $category = ''; }
if (!in_array($status, DOCUMENT_STATUSES, true))     { $status = ''; }
// preg_match = regular expression test: is it shaped like 2026-11-12 ?
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) { $dateFrom = ''; }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   { $dateTo = ''; }

/* ---------- 2. Build the SQL WHERE clause piece by piece ---------- */
$documents = [];
$total     = 0;
$perPage   = 15;

if ($isExec || $user['committee_id'] !== null) {
    // FR-003: officers are limited to their own committee. Executives (President/VP) see every committee.
    $where  = [];
    $params = [];
    if (!$isExec) {
        $where[]        = 'd.committee_id = :cid';
        $params[':cid'] = $user['committee_id'];
    }

    if ($q !== '') {
        $where[]      = 'd.title LIKE :q';           // LIKE = "contains"; % means "anything"
        $params[':q'] = '%' . $q . '%';
    }
    if ($category !== '') {
        $where[]             = 'd.category = :category';
        $params[':category'] = $category;
    }
    if ($status !== '') {
        $where[]           = 'd.status = :status';
        $params[':status'] = $status;
    } else {
        // FR-009: archived papers are hidden from the normal list; choose "Archived" to retrieve them.
        $where[] = "d.status <> 'Archived'";
    }
    if ($dateFrom !== '') {
        $where[]               = 'DATE(d.created_at) >= :date_from';
        $params[':date_from']  = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[]             = 'DATE(d.created_at) <= :date_to';
        $params[':date_to']  = $dateTo;
    }

    // implode joins the pieces:  "a AND b AND c".
    // Putting $sqlWhere inside the SQL string is SAFE here because it is built ONLY from our own
    // fixed text above. User input never goes into the SQL text – only into $params.
    $sqlWhere = implode(' AND ', $where);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM documents d WHERE $sqlWhere");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    // LIMIT/OFFSET = pagination (15 rows per page, NFR-004). We cast to (int) and paste them in
    // directly because MySQL doesn't accept text for LIMIT, and an int can't contain SQL code.
    $limit  = (int)$perPage;
    $offset = (int)(($page - 1) * $perPage);

    $stmt = $pdo->prepare(
        "SELECT d.id, d.title, d.category, d.status, d.created_at, u.full_name AS uploader, c.name AS committee
           FROM documents d
           JOIN users u ON u.id = d.uploaded_by
           JOIN committees c ON c.id = d.committee_id
          WHERE $sqlWhere
          ORDER BY d.created_at DESC, d.id DESC
          LIMIT $limit OFFSET $offset"
    );
    $stmt->execute($params);
    $documents = $stmt->fetchAll();
}

$totalPages = max(1, (int)ceil($total / $perPage));

// Keep the filters in the "Next/Previous" links. http_build_query makes "q=a&status=Draft".
function page_link(int $p): string
{
    $query = $_GET;
    $query['page'] = $p;
    return 'documents.php?' . http_build_query($query);
}

$pageTitle = 'Documents';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>

    <div class="page-head">
        <h1>Documents</h1>
        <?php if (!$isExec && $user['committee_id'] !== null): ?>
            <a class="button-link" href="document_upload.php">+ Upload document</a>
        <?php endif; ?>
    </div>

    <?php if (!$isExec && $user['committee_id'] === null): ?>
        <p class="empty">Your account is not assigned to a committee, so there are no documents to show.
           Ask an administrator to assign one.</p>
    <?php else: ?>
        <?php if ($isExec): ?>
            <p class="exec-note">You are viewing <strong>all committees</strong> as <?= e($user['position'] ?: 'executive') ?>.
               This is a view-only role: you can open and download documents to follow their progress, but not upload or change them.</p>
        <?php else: ?>
            <p class="subtitle">Showing documents of the <strong><?= e($user['committee']) ?></strong> committee only.</p>
        <?php endif; ?>

        <!-- ================= Search form (FR-006) ================= -->
        <form method="get" action="documents.php" class="filters">
            <div>
                <label for="q">Title</label>
                <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Search title">
            </div>
            <div>
                <label for="category">Category</label>
                <select id="category" name="category">
                    <option value="">All</option>
                    <?php foreach (DOCUMENT_CATEGORIES as $c): ?>
                        <option value="<?= e($c) ?>" <?= $c === $category ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All (except Archived)</option>
                    <?php foreach (DOCUMENT_STATUSES as $s): ?>
                        <option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="date_from">Uploaded from</label>
                <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
            </div>
            <div>
                <label for="date_to">Uploaded to</label>
                <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
            </div>
            <div class="filter-buttons">
                <button type="submit" class="btn-small">Search</button>
                <a href="documents.php" class="button-link btn-light">Clear</a>
            </div>
        </form>

        <!-- ================= Results ================= -->
        <?php if (!$documents): ?>
            <p class="empty">No documents match.</p>
        <?php else: ?>
        <p class="subtitle"><?= $total ?> document<?= $total === 1 ? '' : 's' ?> found</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Title</th><?php if ($isExec): ?><th>Committee</th><?php endif; ?><th>Category</th><th>Status</th><th>Uploaded by</th><th>Date</th></tr>
                </thead>
                <tbody>
                <?php foreach ($documents as $d): ?>
                    <tr>
                        <td data-label="Title"><a href="document_view.php?id=<?= (int)$d['id'] ?>"><?= e($d['title']) ?></a></td>
                        <?php if ($isExec): ?><td data-label="Committee"><?= e($d['committee']) ?></td><?php endif; ?>
                        <td data-label="Category"><?= e($d['category']) ?></td>
                        <td data-label="Status"><span class="badge <?= e(status_class($d['status'])) ?>"><?= e($d['status']) ?></span></td>
                        <td data-label="Uploaded by"><?= e($d['uploader']) ?></td>
                        <td data-label="Date"><?= e(substr($d['created_at'], 0, 10)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Pages">
                <?php if ($page > 1): ?><a href="<?= e(page_link($page - 1)) ?>">&laquo; Previous</a><?php endif; ?>
                <span>Page <?= $page ?> of <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?><a href="<?= e(page_link($page + 1)) ?>">Next &raquo;</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
