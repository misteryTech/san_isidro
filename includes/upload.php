<?php
/**
 * Validated file upload.
 *
 * - Only the listed extensions are accepted, and the file's real content type
 *   (not the name the uploader chose) must match one of them.
 * - Files get a random name, so an uploader can't choose ".php" or overwrite.
 *
 * Returns the stored file name, null when no file was sent,
 * or throws RuntimeException with a message safe to show the user.
 */

const UPLOAD_MAX_BYTES = 5 * 1024 * 1024; // 5 MB

const UPLOAD_TYPES = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'webp' => ['image/webp'],
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
];

function store_upload($file, $targetDir, array $allowedExt, $label = 'File')
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("$label could not be uploaded. Please try again.");
    }
    if ($file['size'] > UPLOAD_MAX_BYTES) {
        throw new RuntimeException("$label is too large (maximum 5 MB).");
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true) || !isset(UPLOAD_TYPES[$ext])) {
        throw new RuntimeException("$label must be one of: " . strtoupper(implode(', ', $allowedExt)) . '.');
    }

    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, UPLOAD_TYPES[$ext], true)) {
            throw new RuntimeException("$label does not look like a real ." . $ext . ' file.');
        }
    }

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        throw new RuntimeException('Upload folder is not available. Please contact the administrator.');
    }

    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $name)) {
        throw new RuntimeException("$label could not be saved. Please try again.");
    }
    return $name;
}
