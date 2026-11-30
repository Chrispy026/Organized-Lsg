<?php
/*
 * requests.php – settings and helper functions for the student-request pages.
 * (Same idea as includes/documents.php.)
 */

// FR-012: the defined list of categories. AD-002: the real list is not confirmed – edit it here.
const REQUEST_CATEGORIES = [
    'Certification / Clearance',
    'Event Proposal',
    'Facility / Equipment Request',
    'Complaint / Concern',
    'Suggestion',
    'Other',
];

// FR-013 / BR-006: the five statuses (pending client confirmation, AD-003).
const REQUEST_STATUSES = ['Submitted', 'In Review', 'Approved', 'Declined', 'Completed'];

// Programs of the College of Education (the student picks one from a dropdown instead of typing).
// Add or rename programs here if the college has more (for example Social Studies).
const PROGRAMS = [
    'BEED (Elementary Education)',
    'BSED English',
    'BSED Mathematics',
    'BSED Filipino',
    'BSED Science',
];

// Priority is set by officers, never by the student. Complaints start as High.
const REQUEST_PRIORITIES = ['Low', 'Normal', 'High', 'Urgent'];

function default_priority(string $category): string
{
    return $category === 'Complaint / Concern' ? 'High' : 'Normal';
}

function priority_class(string $p): string
{
    return 'prio-' . strtolower($p);
}

// SQL snippet that sorts Urgent first (works on MySQL and SQLite, unlike FIELD()).
const PRIORITY_ORDER_SQL = "CASE r.priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END";

const YEAR_LEVELS = ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year'];

// What a valid reference number looks like, e.g.  LSG-2026-K7M4QX
// The 6 characters skip I, O, 0 and 1 because they are easy to misread.
const REFERENCE_PATTERN  = '/^LSG-\d{4}-[A-HJ-NP-Z2-9]{6}$/';
const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';


/* ------------------------------------------------------------------
 * Reference numbers (FR-013)
 * Why random instead of 1, 2, 3 ...?  Students check their status with ONLY the reference
 * number (no password). If numbers counted up, anyone could type the next number and peek
 * at other students' requests. With 6 random characters there are about
 * 32^6 = 1,000,000,000 possibilities, so guessing is impractical.
 * Uniqueness is guaranteed by the UNIQUE column in the database (see request_form.php,
 * which retries if a duplicate is ever generated).
 * ------------------------------------------------------------------ */
function new_reference(): string
{
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        // random_int is a secure random number (unlike rand()), here from 0 to 31.
        $code .= REFERENCE_ALPHABET[random_int(0, strlen(REFERENCE_ALPHABET) - 1)];
    }
    return 'LSG-' . date('Y') . '-' . $code;
}

// "In Review" -> "req-in-review"  (used for the coloured badge)
function request_status_class(string $status): string
{
    return 'req-' . strtolower(str_replace(' ', '-', $status));
}

/* ------------------------------------------------------------------
 * Notifications (FR-016)
 * $userId = null means "this message is for the student".
 * ------------------------------------------------------------------ */
function add_notification(PDO $pdo, int $requestId, ?int $userId, string $message): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (request_id, recipient_user_id, message) VALUES (:req, :user, :msg)'
    );
    $stmt->execute([':req' => $requestId, ':user' => $userId, ':msg' => $message]);
}

// Stop with an "Access denied" page (NFR-011: personal data of requests only for assigned staff).
function request_denied(array $user): void
{
    http_response_code(403);
    $pageTitle = 'Access denied';
    // $user and $pageTitle are visible to header.php because require shares this function's variables.
    require __DIR__ . '/header.php';
    echo '<main class="page"><h1>Access denied</h1>'
       . '<p class="empty">This request does not exist, or it is assigned to another officer.</p>'
       . '<p class="empty"><a href="requests.php">Back to requests</a></p></main>';
    require __DIR__ . '/footer.php';
    exit;
}
