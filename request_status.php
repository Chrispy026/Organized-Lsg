<?php
/*
 * request_status.php – PUBLIC status check by reference number (FR-014, FR-013 output).
 *
 * Privacy (NFR-011): this page shows ONLY the request type, status, dates and updates.
 * It never shows the student's name, program or details, and not the officers' names,
 * because anyone who knows (or guesses) a reference number can open this page.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/requests.php';

// The reference comes from the address bar:  request_status.php?ref=LSG-2026-K7M4QX
$ref     = strtoupper(trim($_GET['ref'] ?? ''));
$isNew   = isset($_GET['new']);          // true right after a successful submission
$request = null;
$error   = '';

if ($ref !== '') {
    // Check the SHAPE first: this rejects junk before it even reaches the database.
    if (!preg_match(REFERENCE_PATTERN, $ref)) {
        $error = 'That does not look like a reference number. It looks like LSG-2026-ABC123.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, reference_no, category, status, created_at, status_changed_at
               FROM requests WHERE reference_no = :ref'
        );
        $stmt->execute([':ref' => $ref]);
        $request = $stmt->fetch() ?: null;
        if ($request === null) {
            $error = 'No request found with that reference number. Please check it and try again.';
        }
    }
}

$history = [];
$updates = [];
if ($request !== null) {
    // Dates and statuses only – no officer names (changed_by is deliberately not selected).
    $stmt = $pdo->prepare('SELECT new_status, changed_at FROM request_history WHERE request_id = :id ORDER BY id');
    $stmt->execute([':id' => $request['id']]);
    $history = $stmt->fetchAll();

    // FR-016: the student's notifications (recipient_user_id IS NULL means "for the student").
    $stmt = $pdo->prepare(
        'SELECT message, created_at FROM notifications
          WHERE request_id = :id AND recipient_user_id IS NULL ORDER BY id DESC'
    );
    $stmt->execute([':id' => $request['id']]);
    $updates = $stmt->fetchAll();
}

$pageTitle     = 'Check Request Status';
$showLoginLink = true;
require __DIR__ . '/includes/header.php';
?>

<main class="page narrow">
    <h1>Check Request Status</h1>

    <?php if ($isNew && $request): ?>
        <div class="ref-banner" role="status">
            <p>Your request was submitted!</p>
            <p class="ref-number" id="ref-number"><?= e($request['reference_no']) ?></p>

            <!-- The copy button is handled by script.js (section 3). data-copy-target says
                 which element's text to copy. -->
            <div class="ref-actions">
                <button type="button" class="btn-small copy-btn" data-copy-target="ref-number">Copy reference number</button>
                <p class="copy-feedback" id="copy-feedback" role="status" aria-live="polite"></p>
            </div>

            <p class="remember"><strong>Save this reference number now.</strong>
               It is the key to checking your request status later. Copy it, take a screenshot, or write it down.
               If you lose it, contact the LSG: an administrator may be able to find it using your name.</p>
        </div>
    <?php endif; ?>

    <form method="get" action="request_status.php" class="status-lookup">
        <label for="ref">Reference number</label>
        <input type="text" id="ref" name="ref" value="<?= e($ref) ?>" placeholder="LSG-2026-ABC123"
               maxlength="20" autocomplete="off" required>
        <button type="submit" class="btn-small">Check status</button>
    </form>

    <?php if ($error): ?>
        <p class="message error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <?php if ($request): ?>
        <dl class="details">
            <div><dt>Reference number</dt><dd><?= e($request['reference_no']) ?></dd></div>
            <div><dt>Request type</dt><dd><?= e($request['category']) ?></dd></div>
            <div><dt>Current status</dt><dd><span class="badge <?= e(request_status_class($request['status'])) ?>"><?= e($request['status']) ?></span></dd></div>
            <div><dt>Submitted</dt><dd><?= e($request['created_at']) ?></dd></div>
            <div><dt>Last updated</dt><dd><?= e($request['status_changed_at']) ?></dd></div>
        </dl>

        <h2 class="section">Progress</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date and time</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td data-label="Date and time"><?= e($h['changed_at']) ?></td>
                        <td data-label="Status"><span class="badge <?= e(request_status_class($h['new_status'])) ?>"><?= e($h['new_status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="section">Updates</h2>
        <ul class="updates">
            <?php foreach ($updates as $u): ?>
                <li><span class="when"><?= e($u['created_at']) ?></span> <?= e($u['message']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <p><a href="request_form.php">Submit another request</a></p>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
