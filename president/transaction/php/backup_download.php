<?php
/**
 * President: download a whole-system backup (zip). Asks for the password again,
 * because the file holds every member's personal data.
 *   POST password, parts[] (program | uploads | database)
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/fees.php';
require_once __DIR__ . '/../../../includes/backup.php';

function backup_fail($message)
{
    $_SESSION['error_message'] = $message;
    header('Location: ../../backup');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    backup_fail('Invalid request.');
}
if (!class_exists('ZipArchive')) {
    backup_fail('This server cannot make zip files (the PHP zip extension is off).');
}

$parts = array_values(array_intersect(['program', 'uploads', 'database'], (array) ($_POST['parts'] ?? [])));
if (!$parts) {
    backup_fail('Choose at least one part to back up.');
}

$stmt = $conn->prepare("SELECT password FROM user_table WHERE id = ? LIMIT 1");
$id = (int) $_SESSION['user_id'];
$stmt->bind_param("i", $id);
$stmt->execute();
$hash = $stmt->get_result()->fetch_row()[0] ?? '';
if (!is_string($_POST['password'] ?? null) || !password_verify($_POST['password'], $hash)) {
    backup_fail('Incorrect password.');
}
session_write_close();   // the zip can take a while: don't block the president's other tabs

try {
    [$file, $name] = backup_build($conn, $parts);
} catch (Throwable $ex) {
    error_log('backup: ' . $ex->getMessage());
    session_start();
    backup_fail('The backup could not be made: ' . $ex->getMessage());
}

ignore_user_abort(true);
register_shutdown_function(fn() => @unlink($file));   // also if the download is cancelled
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($file));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
readfile($file);
