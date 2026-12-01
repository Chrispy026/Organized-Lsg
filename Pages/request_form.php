<?php
/*
 * request_form.php – the PUBLIC request form for students (FR-011, FR-012).
 *
 * Students do NOT log in (AD-001 / BR-007), so we do not call require_login() here.
 * Anyone can open this page. That is why we add extra care: validation, a CSRF token,
 * and a hidden "honeypot" field that stops simple spam robots.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/requests.php';

/* ---------------- Handle the submitted form ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Honeypot: real people never see this field (it is hidden with CSS). Robots fill in
    // every field they find, so if it contains anything we silently stop.
    if (($_POST['website'] ?? '') !== '') {
        redirect('index.php');
    }

    $name     = trim($_POST['student_name'] ?? '');
    $program  = trim($_POST['program'] ?? '');
    $year     = $_POST['year_level'] ?? '';
    $category = $_POST['category'] ?? '';
    $details  = trim($_POST['details'] ?? '');
    $consent  = isset($_POST['consent']);        // a ticked checkbox is only sent if it was ticked

    // If something is wrong, remember what was typed (so the student doesn't have to retype
    // everything), show a message, and go back to the form.
    $fail = function (string $message) use ($name, $program, $year, $category, $details): void {
        // "use (...)" lets the function see those outside variables (C++ lambda capture [=]).
        $_SESSION['old'] = compact('name', 'program', 'year', 'category', 'details');
        flash('error', $message);
        redirect('request_form.php');
    };

    if ($name === '' || mb_strlen($name) > 100)       { $fail('Please enter your full name (max 100 characters).'); }
    if (!in_array($program, PROGRAMS, true)) { $fail('Please choose your program from the list.'); }   // allow-list: only listed programs are accepted
    if (!in_array($year, YEAR_LEVELS, true))          { $fail('Please choose your year level.'); }
    if (!in_array($category, REQUEST_CATEGORIES, true)) { $fail('Please choose a request type.'); }
    if ($details === '' || mb_strlen($details) > 2000) { $fail('Please describe your request (max 2000 characters).'); }
    if (!$consent)                                    { $fail('Please tick the box to accept the privacy notice.'); }

    // Save. Normally the first reference works; if it were ever a duplicate, the UNIQUE column
    // makes MySQL refuse it (SQLSTATE 23000) and we simply try a new one (FR-013: no duplicates).
    $reference = null;
    for ($attempt = 0; $attempt < 5 && $reference === null; $attempt++) {
        $candidate = new_reference();
        try {
            $pdo->beginTransaction();     // all three inserts succeed together, or none do

            $stmt = $pdo->prepare(
                'INSERT INTO requests (reference_no, student_name, program, year_level, category, details, priority)
                 VALUES (:ref, :name, :program, :year, :category, :details, :priority)'
            );
            $stmt->execute([
                ':ref' => $candidate, ':name' => $name, ':program' => $program,
                ':year' => $year, ':category' => $category, ':details' => $details,
                ':priority' => default_priority($category),
            ]);
            $requestId = (int)$pdo->lastInsertId();

            // FR-015: the first history entry. changed_by = NULL because the student did it.
            $stmt = $pdo->prepare(
                'INSERT INTO request_history (request_id, old_status, new_status, changed_by)
                 VALUES (:req, NULL, :new, NULL)'
            );
            $stmt->execute([':req' => $requestId, ':new' => 'Submitted']);

            // FR-016: tell the student (shown on their status page).
            add_notification($pdo, $requestId, null, 'Your request was received. Status: Submitted.');

            $pdo->commit();
            $reference = $candidate;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($e->getCode() !== '23000') { throw $e; }    // a real error, not a duplicate: stop
        }
    }

    if ($reference === null) {
        $fail('Sorry, we could not save your request. Please try again.');
    }

    // No user is logged in, so the log entry has no user id. We log the reference, never the name.
    log_activity($pdo, null, 'REQUEST_SUBMIT', $reference);
    redirect('request_status.php?new=1&ref=' . urlencode($reference));
}

/* ---------------- Show the form ---------------- */
$old = $_SESSION['old'] ?? [];      // values typed before a failed attempt
unset($_SESSION['old']);

// Small helper to print an old value safely (used inside the form below, e.g. value="old('name')")
function old(string $key): string
{
    global $old;                    // "global" lets a function read a variable from outside (like extern in C++)
    return e($old[$key] ?? '');
}

$pageTitle       = 'Submit a Request';
$showLoginLink   = true;
require __DIR__ . '/includes/header.php';
?>

<main class="box">
    <div class="container">
        <div class="form-box active form-wide">
            <form method="post" action="request_form.php">
                <h2>Student Request Form</h2>
                <?= csrf_field() ?>
                <?php render_flash(); ?>

                <label for="student_name">Full name</label>
                <input type="text" id="student_name" name="student_name" value="<?= old('name') ?>"
                       maxlength="100" autocomplete="name" required>

                <label for="program">Program</label>
                <select id="program" name="program" required>
                    <option value="">Select your program</option>
                    <?php foreach (PROGRAMS as $p): ?>
                        <option value="<?= e($p) ?>" <?= ($old['program'] ?? '') === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="year_level">Year level</label>
                <select id="year_level" name="year_level" required>
                    <option value="">Select year level</option>
                    <?php foreach (YEAR_LEVELS as $y): ?>
                        <option value="<?= e($y) ?>" <?= ($old['year'] ?? '') === $y ? 'selected' : '' ?>><?= e($y) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="category">Request type</label>
                <select id="category" name="category" required>
                    <option value="">Select request type</option>
                    <?php foreach (REQUEST_CATEGORIES as $c): ?>
                        <option value="<?= e($c) ?>" <?= ($old['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="details">Details</label>
                <textarea id="details" name="details" rows="6" maxlength="2000" required
                          placeholder="Describe your request"><?= old('details') ?></textarea>

                <!-- Honeypot: hidden from people, tempting for spam robots. Leave it empty. -->
                <div class="hp" aria-hidden="true">
                    <label for="website">Leave this field empty</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <!-- NFR-011 / RA 10173: privacy notice on the form -->
                <p class="note privacy">
                    <strong>Data Privacy Notice.</strong> In line with the Data Privacy Act of 2012 (RA 10173),
                    the information you enter is used only to process this request. It is visible only to the
                    LSG officer assigned to handle it and the system administrator.
                </p>
                <label class="consent">
                    <input type="checkbox" name="consent" value="1" required>
                    <span>I have read and accept the privacy notice.</span>
                </label>

                <button type="submit">Submit Request</button>
                <p><a href="request_status.php">Already submitted? Check your request status</a></p>
            </form>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
