<?php
/*
 * documents.php – settings and helper functions shared by all the document pages.
 *
 * C++ comparison:  this file is like a header (.h) you #include. In PHP the keyword is
 * require, and it runs when the page runs (not at compile time – PHP has no compile step).
 */

// ---- Settings (like  const std::vector<std::string> ... in C++) ----
// AD-002: the real category list is not confirmed yet. Edit this list when it is.
const DOCUMENT_CATEGORIES = ['Resolution', 'Financial Report', 'Minutes', 'Memorandum', 'Letter', 'Other'];

// FR-008: the four allowed statuses. Anything else is rejected.
const DOCUMENT_STATUSES = ['Draft', 'For Review', 'Approved', 'Archived'];

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;       // 10 MB per file (our own choice – change if needed)
const UPLOAD_DIR       = __DIR__ . '/../uploads/';   // __DIR__ = folder of THIS file; "." joins strings

// Allowed file types: extension => MIME type (the "Content-Type" the browser needs on download).
// This is an array with string keys, like std::map<std::string, std::string> in C++.
// Only these types can be uploaded, so nobody can upload a .php file and run it.
const ALLOWED_TYPES = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'txt'  => 'text/plain',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
];


/* ------------------------------------------------------------------
 * FR-003 / BR-001 – THE access rule. It exists in exactly ONE place, so every page
 * (list, view, download) follows the same rule and we can't forget it somewhere.
 *
 * Rule: an officer may only touch documents owned by THEIR OWN committee.
 * (Assumption to confirm with your adviser: admins follow the same rule. An admin with
 *  no committee therefore sees no documents. If admins should see everything, change this
 *  function to:  return $user['role'] === 'admin' || (...the line below...);  )
 *
 * "array $user" = the parameter must be an array;  ": bool" = the function returns true/false.
 * (C++:  bool can_access_document(const Map& user, const Map& doc) )
 * ------------------------------------------------------------------ */
function can_access_document(array $user, array $doc): bool
{
    // President / Vice President (role "executive") may VIEW and download every committee's documents
    // to follow their progress. They can never upload or change anything (see require_editor()).
    if ($user['role'] === 'executive') {
        return true;
    }
    return $user['committee_id'] !== null
        && (int)$user['committee_id'] === (int)$doc['committee_id'];
}

// Fetch one document (with its committee and uploader names), or null if the id doesn't exist.
// "?array" = "an array or null"  (C++ std::optional<Map>).
function load_document(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT d.*, c.name AS committee, u.full_name AS uploader
           FROM documents d
           JOIN committees c ON c.id = d.committee_id
           JOIN users u      ON u.id = d.uploaded_by
          WHERE d.id = :id'
    );
    $stmt->execute([':id' => $id]);
    $doc = $stmt->fetch();           // returns false when there is no row
    return $doc ?: null;             // "?:" -> if $doc is falsy use null
}

// Load a document AND make sure the logged-in user may access it, otherwise stop with an
// "Access denied" page (FR-003: "If the officer requests a restricted item directly,
// access is denied and a message is shown. The attempt may be recorded in the log").
function require_document_access(PDO $pdo, array $user, int $id): array
{
    $doc = load_document($pdo, $id);

    if ($doc === null || !can_access_document($user, $doc)) {
        if ($doc !== null) {
            log_activity($pdo, (int)$user['id'], 'ACCESS_DENIED', 'document #' . $id);
        }
        // The same message for "doesn't exist" and "not yours", so nobody can probe which ids exist.
        http_response_code(403);
        $pageTitle = 'Access denied';
        // NOTE: a require inside a function shares the function's variables, so header.php
        // can see $user and $pageTitle (C++ comparison: like an #include inside a function body).
        require __DIR__ . '/header.php';
        echo '<main class="page"><h1>Access denied</h1>'
           . '<p class="empty">This document does not exist, or it belongs to another committee.</p>'
           . '<p class="empty"><a href="documents.php">Back to documents</a></p></main>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $doc;
}

// CSS class for a status badge:  "For Review" -> "doc-for-review"
function status_class(string $status): string
{
    return 'doc-' . strtolower(str_replace(' ', '-', $status));
}

// 1536000 -> "1.5 MB"
function format_size(int $bytes): string
{
    if ($bytes >= 1048576) { return round($bytes / 1048576, 1) . ' MB'; }
    if ($bytes >= 1024)    { return round($bytes / 1024) . ' KB'; }
    return $bytes . ' B';
}
