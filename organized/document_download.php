<?php
/*
 * document_download.php?id=5 – sends the stored file to the browser (FR-007).
 *
 * WHY NOT just link to uploads/xxxx? Because then anyone with the link could download it,
 * skipping the committee check. The uploads/ folder is locked (uploads/.htaccess), and
 * the ONLY way to get a file is through this script, which checks FR-003 first.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/documents.php';

$user = require_login($pdo);
$id   = (int)($_GET['id'] ?? 0);
$doc  = require_document_access($pdo, $user, $id);     // committee check (FR-003)

$path = UPLOAD_DIR . $doc['stored_name'];
if (!is_file($path)) {
    http_response_code(404);
    exit('The file is missing on the server. Please tell an administrator.');
}

log_activity($pdo, (int)$user['id'], 'DOWNLOAD', 'document #' . $id . ': ' . $doc['title']);   // FR-027

// Content type from the ORIGINAL extension, so the file opens correctly (FR-007: "original format").
$extension = strtolower(pathinfo($doc['original_name'], PATHINFO_EXTENSION));
$mime      = ALLOWED_TYPES[$extension] ?? 'application/octet-stream';

// Make the file name safe to put inside an HTTP header (no quotes or line breaks).
$safeName = str_replace(['"', '\\', '/', "\r", "\n"], '_', $doc['original_name']);

// header() sends HTTP response headers BEFORE the file content. Nothing may be printed before this.
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($safeName));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');     // stops browsers guessing a different type

// The session file is locked while this script runs; release it so a slow download
// doesn't freeze the user's other tabs.
session_write_close();

readfile($path);    // streams the file to the browser
exit;
