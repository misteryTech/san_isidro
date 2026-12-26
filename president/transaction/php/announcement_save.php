<?php
/**
 * President: create or edit an announcement.
 *   POST id (empty = new), title, body, audience, status, is_pinned,
 *        show_from, show_until, attachment (file, optional), remove_attachment
 * Redirects back to the Announcements page with a session message.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/announcements.php';
require_once __DIR__ . '/../../../includes/upload.php';
require_once __DIR__ . '/../../../includes/fees.php'; // fee_recorder()

function announce_back($error = null, $success = null)
{
    if ($error)   $_SESSION['error_message']   = $error;
    if ($success) $_SESSION['success_message'] = $success;
    header('Location: ../../announcements');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    announce_back('Invalid request.');
}
if (!announcements_ready($conn)) {
    announce_back('Announcements are not set up yet (run database/fixes/2026-12-26_announcements.sql).');
}
// A file larger than post_max_size empties $_POST entirely.
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    announce_back('The file is too large (maximum 5 MB).');
}

$id       = (int) ($_POST['id'] ?? 0);
$title    = trim((string) ($_POST['title'] ?? ''));
$body     = trim(str_replace("\r\n", "\n", (string) ($_POST['body'] ?? '')));
$audience = (string) ($_POST['audience'] ?? 'all');
$status   = ($_POST['status'] ?? '') === 'hidden' ? 'hidden' : 'published';
$pinned   = empty($_POST['is_pinned']) ? 0 : 1;
$from     = trim((string) ($_POST['show_from'] ?? ''));
$until    = trim((string) ($_POST['show_until'] ?? ''));

if ($title === '' || mb_strlen($title) > 150) {
    announce_back('Title is required (up to 150 characters).');
}
if ($body === '' || mb_strlen($body) > 5000) {
    announce_back('Message is required (up to 5,000 characters).');
}
if (!isset(ANNOUNCE_AUDIENCES[$audience])) {
    announce_back('Choose who should see the post.');
}
$checkDate = function ($d, $label) {
    if ($d === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))) {
        announce_back("$label is not a valid date.");
    }
    return $d;
};
$from  = $checkDate($from, 'Show from');
$until = $checkDate($until, 'Show until');
if ($from !== null && $until !== null && $until < $from) {
    announce_back('"Show until" cannot be before "Show from".');
}

$existing = null;
if ($id > 0) {
    $stmt = $conn->prepare("SELECT id, attachment FROM announcements WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    if (!$existing) {
        announce_back('That post no longer exists.');
    }
}

try {
    $newFile = store_upload($_FILES['attachment'] ?? null, announce_dir(), ANNOUNCE_FILE_TYPES, 'Picture or PDF');
} catch (RuntimeException $e) {
    announce_back($e->getMessage());
}

$attachment = $existing['attachment'] ?? null;
$oldFile    = null;
if ($newFile !== null) {
    $oldFile    = $attachment;
    $attachment = $newFile;
} elseif (!empty($_POST['remove_attachment'])) {
    $oldFile    = $attachment;
    $attachment = null;
}

$who = fee_recorder();
$now = date('Y-m-d H:i:s');

if ($existing) {
    $stmt = $conn->prepare("
        UPDATE announcements
        SET title = ?, body = ?, attachment = ?, audience = ?, status = ?, is_pinned = ?,
            show_from = ?, show_until = ?, updated_by = ?, updated_at = ?
        WHERE id = ?
    ");
    $stmt->bind_param('sssssissssi', $title, $body, $attachment, $audience, $status, $pinned, $from, $until, $who, $now, $id);
} else {
    $stmt = $conn->prepare("
        INSERT INTO announcements
            (title, body, attachment, audience, status, is_pinned, show_from, show_until, created_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('sssssissss', $title, $body, $attachment, $audience, $status, $pinned, $from, $until, $who, $now);
}

if (!$stmt->execute()) {
    announce_delete_file($newFile);
    announce_back('The post could not be saved. Please try again.');
}
announce_delete_file($oldFile);

announce_back(null, $existing ? 'Post updated.' : ($status === 'published' ? 'Post published.' : 'Post saved as hidden.'));
