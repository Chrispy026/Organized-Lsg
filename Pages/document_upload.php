<?php
/*
 * document_upload.php – upload a document (FR-004, FR-005).
 *
 * GET  -> show the form.
 * POST -> validate the file, save it into uploads/, save its details in the database.
 *
 * File uploads are special: PHP puts the file info in $_FILES (not $_POST), and the form
 * needs  enctype="multipart/form-data"  or the file is never sent.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/documents.php';

$user = require_login($pdo);
require_editor($user);     // President / Vice President cannot upload (view-only)

// FR-005: every document needs an owning committee. We use the uploader's own committee,
// so nobody can upload "into" another committee's space.
if ($user['committee_id'] === null) {
    flash('error', 'Your account has no committee yet. Ask an administrator to assign one before uploading.');
    redirect('documents.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Small helper: remember the error and show the form again.
    $fail = function (string $message): void {      // an anonymous function, like a C++ lambda
        flash('error', $message);
        redirect('document_upload.php');
    };

    $title    = trim($_POST['title'] ?? '');
    $category = $_POST['category'] ?? '';

    if ($title === '' || mb_strlen($title) > 150) {
        $fail('Please enter a title (max 150 characters).');
    }
    if (!in_array($category, DOCUMENT_CATEGORIES, true)) {     // FR-005: category is required
        $fail('Please choose a category.');
    }

    // $_FILES['document'] is an array describing the upload:
    //   name (original file name), tmp_name (where PHP temporarily stored it),
    //   size (bytes), error (0 means OK).
    $file = $_FILES['document'] ?? null;
    if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $fail('Please choose a file to upload.');
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        $fail('That file is too large (limit ' . format_size(MAX_UPLOAD_BYTES) . ').');
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $fail('The upload failed. Please try again.');
    }
    if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_BYTES) {
        $fail('The file must be between 1 byte and ' . format_size(MAX_UPLOAD_BYTES) . '.');
    }

    // Original name: basename() strips any folder path, the regex removes control characters.
    $originalName = mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', basename($file['name'])), 0, 255);
    $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!array_key_exists($extension, ALLOWED_TYPES)) {        // allow-list of file types
        $fail('File type not allowed. Allowed: ' . implode(', ', array_keys(ALLOWED_TYPES)) . '.');
    }
    // Make sure this really came from an HTTP upload (not a path an attacker injected).
    if (!is_uploaded_file($file['tmp_name'])) {
        $fail('The upload failed. Please try again.');
    }

    // Save the file under a RANDOM name with NO extension. Even if someone got a script
    // past the checks it could never be run, and two files can never overwrite each other.
    // The real name is kept in the database for the download.
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $storedName = bin2hex(random_bytes(16));                    // 32 random hex characters
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $storedName)) {
        $fail('Could not save the file on the server.');
    }

    // Save the details. beginTransaction/commit = "do ALL these queries or NONE" (like an
    // atomic operation). If the 2nd query fails, the 1st is undone with rollBack().
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO documents (title, category, committee_id, status, original_name, stored_name, file_size, uploaded_by)
             VALUES (:title, :category, :committee, :status, :orig, :stored, :size, :user)'
        );
        $stmt->execute([
            ':title'     => $title,
            ':category'  => $category,
            ':committee' => $user['committee_id'],
            ':status'    => 'Draft',                    // every new document starts as a Draft
            ':orig'      => $originalName,
            ':stored'    => $storedName,
            ':size'      => (int)$file['size'],
            ':user'      => $user['id'],
        ]);
        $docId = (int)$pdo->lastInsertId();             // the id MySQL just generated

        $stmt = $pdo->prepare(
            'INSERT INTO document_status_history (document_id, old_status, new_status, changed_by)
             VALUES (:doc, NULL, :new, :user)'
        );
        $stmt->execute([':doc' => $docId, ':new' => 'Draft', ':user' => $user['id']]);

        $pdo->commit();
    } catch (Throwable $e) {          // Throwable catches any error, like  catch (...)  in C++
        $pdo->rollBack();
        unlink(UPLOAD_DIR . $storedName);               // don't leave an orphan file behind
        $fail('Could not save the document. Please try again.');
    }

    log_activity($pdo, (int)$user['id'], 'UPLOAD', 'document #' . $docId . ': ' . $title);   // FR-027
    flash('success', 'Document uploaded as Draft.');
    redirect('document_view.php?id=' . $docId);
}

$pageTitle = 'Upload document';
require __DIR__ . '/includes/header.php';
?>

<main class="box">
    <div class="container">
        <div class="form-box active">
            <form method="post" enctype="multipart/form-data">
                <h2>Upload Document</h2>
                <?= csrf_field() ?>

                <?php render_flash(); ?>

                <p class="note">Owning committee: <strong><?= e($user['committee']) ?></strong>.
                   Only members of this committee will be able to see the file.</p>

                <label for="title">Title</label>
                <input type="text" id="title" name="title" maxlength="150" required>

                <label for="category">Category</label>
                <select id="category" name="category" required>
                    <option value="">Select a category</option>
                    <?php foreach (DOCUMENT_CATEGORIES as $c): ?>
                        <option value="<?= e($c) ?>"><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="document">File (max <?= e(format_size(MAX_UPLOAD_BYTES)) ?>)</label>
                <input type="file" id="document" name="document"
                       accept="<?= e('.' . implode(',.', array_keys(ALLOWED_TYPES))) ?>" required>

                <button type="submit">Upload</button>
                <p><a href="documents.php">Cancel</a></p>
            </form>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
