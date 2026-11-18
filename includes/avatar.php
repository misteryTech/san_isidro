<?php
/**
 * Profile photos.
 *
 * Stored as assets/uploads/profile/<user id>.<ext> (no database column
 * needed). The folder is closed to the web; photos are served by
 * /avatar.php, which requires a login.
 */

const AVATAR_DIR  = __DIR__ . '/../assets/uploads/profile';
const AVATAR_EXTS = ['jpg', 'jpeg', 'png', 'webp'];

/** Full path of the user's photo file, or null if they have none. */
function avatar_file($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    foreach (AVATAR_EXTS as $ext) {
        $path = AVATAR_DIR . '/' . $userId . '.' . $ext;
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

/** Remove every stored photo of a user. */
function avatar_delete($userId)
{
    foreach (AVATAR_EXTS as $ext) {
        @unlink(AVATAR_DIR . '/' . (int) $userId . '.' . $ext);
    }
}

/**
 * Registration: validate and store an uploaded photo BEFORE the account is
 * created (so a bad photo is reported without creating anything), then
 * attach it to the new user ID with avatar_commit(), or avatar_discard().
 * Returns a temporary file name, or null when no photo was sent.
 * Throws RuntimeException with a message safe to show the user.
 */
function avatar_stage($file)
{
    require_once __DIR__ . '/upload.php';
    return store_upload($file, AVATAR_DIR, AVATAR_EXTS, 'Photo');
}

function avatar_commit($tempName, $userId)
{
    if (!$tempName || (int) $userId <= 0) {
        return false;
    }
    $ext = pathinfo($tempName, PATHINFO_EXTENSION);
    avatar_delete($userId);
    if (!rename(AVATAR_DIR . '/' . $tempName, AVATAR_DIR . '/' . (int) $userId . '.' . $ext)) {
        avatar_discard($tempName);
        return false;
    }
    return true;
}

function avatar_discard($tempName)
{
    if ($tempName) {
        @unlink(AVATAR_DIR . '/' . basename($tempName));
    }
}

/**
 * <img> URL for a user's photo, for pages one folder deep (member/, staff/, ...).
 * The ?v= part changes when the photo changes, so browsers fetch the new one.
 */
function avatar_url($userId)
{
    $file = avatar_file($userId);
    return '../avatar.php?ref=' . url_token('user', (int) $userId) . '&v=' . ($file ? filemtime($file) : 0);
}
