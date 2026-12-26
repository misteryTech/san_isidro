<?php
/**
 * President: quick actions on an announcement.
 *   POST id, action = publish | hide | pin | unpin | delete
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/announcements.php';
require_once __DIR__ . '/../../../includes/fees.php';

function announce_back($error = null, $success = null)
{
    if ($error)   $_SESSION['error_message']   = $error;
    if ($success) $_SESSION['success_message'] = $success;
    header('Location: ../../announcements');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !announcements_ready($conn)) {
    announce_back('Invalid request.');
}

$id     = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

$stmt = $conn->prepare("SELECT id, attachment FROM announcements WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
if (!$post) {
    announce_back('That post no longer exists.');
}

if ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM announcements WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    announce_delete_file($post['attachment']);
    announce_back(null, 'Post deleted.');
}

$changes = [
    'publish' => ["status = 'published'", 'Post is now showing.'],
    'hide'    => ["status = 'hidden'",    'Post hidden from the dashboards.'],
    'pin'     => ['is_pinned = 1',        'Post pinned to the top.'],
    'unpin'   => ['is_pinned = 0',        'Post unpinned.'],
];
if (!isset($changes[$action])) {
    announce_back('Invalid request.');
}

[$set, $message] = $changes[$action];
$who = fee_recorder();
$now = date('Y-m-d H:i:s');
$stmt = $conn->prepare("UPDATE announcements SET $set, updated_by = ?, updated_at = ? WHERE id = ?");
$stmt->bind_param('ssi', $who, $now, $id);
$stmt->execute();
announce_back(null, $message);
