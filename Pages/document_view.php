<?php
/*
 * document_view.php?id=5 – details of one document, its status history, and the form
 * to change its status (FR-008) / archive it (FR-009).
 *
 * The "?id=5" part of the address arrives in $_GET['id'].
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/documents.php';

$user = require_login($pdo);

$id  = (int)($_GET['id'] ?? 0);
// FR-003: stops here with "Access denied" if the document belongs to another committee.
// This runs for BOTH viewing and the status-change form below, so both are protected.
$doc = require_document_access($pdo, $user, $id);

/* ---------- Change status (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_editor($user);        // President / Vice President are view-only
    csrf_check();
    $newStatus = $_POST['status'] ?? '';

    if (!in_array($newStatus, DOCUMENT_STATUSES, true)) {       // invalid values are rejected
        flash('error', 'Invalid status.');
    } elseif ($newStatus === $doc['status']) {
        flash('error', 'The document already has the status "' . $newStatus . '".');
    } else {
        try {
            $pdo->beginTransaction();       // both queries succeed together, or neither does

            $stmt = $pdo->prepare(
                'UPDATE documents SET status = :new, status_changed_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $stmt->execute([':new' => $newStatus, ':id' => $id]);

            // One history row per change = "the date of each change" (FR-008).
            $stmt = $pdo->prepare(
                'INSERT INTO document_status_history (document_id, old_status, new_status, changed_by)
                 VALUES (:doc, :old, :new, :user)'
            );
            $stmt->execute([':doc' => $id, ':old' => $doc['status'], ':new' => $newStatus, ':user' => $user['id']]);

            $pdo->commit();
            log_activity($pdo, (int)$user['id'], 'STATUS_CHANGE',
                'document #' . $id . ': ' . $doc['status'] . ' -> ' . $newStatus);   // FR-027
            flash('success', 'Status changed to "' . $newStatus . '".');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not change the status. Please try again.');
        }
    }
    redirect('document_view.php?id=' . $id);     // Post/Redirect/Get, as in admin_accounts.php
}

/* ---------- Load the history ---------- */
$stmt = $pdo->prepare(
    'SELECT h.old_status, h.new_status, h.changed_at, u.full_name
       FROM document_status_history h
       JOIN users u ON u.id = h.changed_by
      WHERE h.document_id = :id
      ORDER BY h.id DESC'
);
$stmt->execute([':id' => $id]);
$history = $stmt->fetchAll();

$pageTitle = $doc['title'];
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>

    <p class="back"><a href="documents.php">&laquo; Back to documents</a></p>
    <h1><?= e($doc['title']) ?></h1>

    <dl class="details">
        <div><dt>Status</dt><dd><span class="badge <?= e(status_class($doc['status'])) ?>"><?= e($doc['status']) ?></span></dd></div>
        <div><dt>Category</dt><dd><?= e($doc['category']) ?></dd></div>
        <div><dt>Owning committee</dt><dd><?= e($doc['committee']) ?></dd></div>
        <div><dt>Uploaded by</dt><dd><?= e($doc['uploader']) ?></dd></div>
        <div><dt>Uploaded on</dt><dd><?= e($doc['created_at']) ?></dd></div>
        <div><dt>Status last changed</dt><dd><?= e($doc['status_changed_at']) ?></dd></div>
        <div><dt>File</dt><dd><?= e($doc['original_name']) ?> (<?= e(format_size((int)$doc['file_size'])) ?>)</dd></div>
    </dl>

    <p><a class="button-link" href="document_download.php?id=<?= (int)$doc['id'] ?>">Download file</a></p>

    <?php if (is_editor($user)): ?>
    <h2 class="section">Change status</h2>
    <form method="post" class="status-form">
        <?= csrf_field() ?>
        <label for="status">New status</label>
        <select id="status" name="status">
            <?php foreach (DOCUMENT_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $s === $doc['status'] ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-small">Update status</button>
    </form>
    <p class="note">Choose <strong>Archived</strong> to archive a paper. Archived papers are hidden from the normal
       list; find them again by setting the Status filter to "Archived".</p>
    <?php endif; ?>

    <h2 class="section">Status history</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date and time</th><th>Change</th><th>Changed by</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td data-label="Date and time"><?= e($h['changed_at']) ?></td>
                    <td data-label="Change"><?= $h['old_status'] === null
                        ? 'Uploaded as ' . e($h['new_status'])
                        : e($h['old_status']) . ' &rarr; ' . e($h['new_status']) ?></td>
                    <td data-label="Changed by"><?= e($h['full_name']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
