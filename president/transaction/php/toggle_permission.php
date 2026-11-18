<?php
/**
 * President: switch an extra permission on/off for a staff member.
 *   POST user_id=N&permission=payments&enabled=1|0
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../includes/permissions.php';
header('Content-Type: application/json');

function toggle_response($ok, $message, array $extra = [])
{
    echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $message] + $extra);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    toggle_response(false, 'Invalid request.');
}
if (!permissions_table_exists()) {
    toggle_response(false, 'Permissions are not set up yet. Run database/fixes/2026-11-19_user_permissions.sql in phpMyAdmin once.');
}

$conn       = permissions_db();
$userId     = (int) ($_POST['user_id'] ?? 0);
$permission = $_POST['permission'] ?? '';
$enabled    = ($_POST['enabled'] ?? '') === '1';

if ($userId <= 0 || !isset(PERMISSIONS[$permission])) {
    toggle_response(false, 'Invalid request.');
}

$stmt = $conn->prepare("SELECT first_name, last_name, position, status FROM user_table WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$name = $user ? trim($user['first_name'] . ' ' . $user['last_name']) : '';

if (!$user || !in_array(strtolower(trim($user['position'])), PERMISSIONS[$permission]['for_roles'], true)) {
    toggle_response(false, 'This can only be given to staff accounts.');
}

if ($enabled) {
    if (strtolower(trim($user['status'] ?? '')) === 'inactive') {
        toggle_response(false, "$name's account is inactive.");
    }
    $by = (int) $_SESSION['user_id'];
    $stmt = $conn->prepare("INSERT INTO user_permissions (user_id, permission, granted_by) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE granted_by = VALUES(granted_by), granted_at = NOW()");
    $stmt->bind_param("isi", $userId, $permission, $by);
    $stmt->execute();
    toggle_response(true, "$name can now use the treasurer's payment pages.", ['enabled' => true]);
}

$stmt = $conn->prepare("DELETE FROM user_permissions WHERE user_id = ? AND permission = ?");
$stmt->bind_param("is", $userId, $permission);
$stmt->execute();
toggle_response(true, "Payment access removed from $name.", ['enabled' => false]);
