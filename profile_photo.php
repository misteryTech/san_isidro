<?php
/**
 * Upload or remove the logged-in user's own profile photo.
 *   POST photo=<file>      -> upload / replace
 *   POST action=remove     -> remove
 * Works for every role. A user can only change their own photo.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/includes/avatar.php';
require_role_api('member', 'staff', 'treasurer', 'president');
header('Content-Type: application/json');

function photo_response($ok, $message, $url = null)
{
    echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $message, 'url' => $url]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    photo_response(false, 'Invalid request.');
}

$userId = (int) $_SESSION['user_id'];

if (($_POST['action'] ?? '') === 'remove') {
    avatar_delete($userId);
    photo_response(true, 'Profile photo removed.', avatar_url($userId));
}

try {
    $stored = store_upload($_FILES['photo'] ?? null, AVATAR_DIR, AVATAR_EXTS, 'Photo');
} catch (RuntimeException $ex) {
    photo_response(false, $ex->getMessage());
}
if ($stored === null) {
    photo_response(false, 'Please choose a photo to upload.');
}

// Keep exactly one photo per user: <id>.<ext>
$ext = pathinfo($stored, PATHINFO_EXTENSION);
avatar_delete($userId);
if (!rename(AVATAR_DIR . '/' . $stored, AVATAR_DIR . '/' . $userId . '.' . $ext)) {
    @unlink(AVATAR_DIR . '/' . $stored);
    photo_response(false, 'Photo could not be saved. Please try again.');
}

clearstatcache();
photo_response(true, 'Profile photo updated.', avatar_url($userId));
