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
 * <img> URL for a user's photo, for pages one folder deep (member/, staff/, ...).
 * The ?v= part changes when the photo changes, so browsers fetch the new one.
 */
function avatar_url($userId)
{
    $file = avatar_file($userId);
    return '../avatar.php?id=' . (int) $userId . '&v=' . ($file ? filemtime($file) : 0);
}
