<?php
/**
 * Staff / president: approve or reject a member's password reset request.
 *   POST action=approve&id=N  -> sets a temporary password, returns it ONCE
 *   POST action=reject&id=N&remarks=...
 * Only member accounts can be reset here.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/password_reset.php';
require_role_api(...RESET_APPROVERS);
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/validate.php';
header('Content-Type: application/json');

function action_response($ok, $message, array $extra = [])
{
    echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $message] + $extra);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    action_response(false, 'Invalid request.');
}
if (!reset_table_exists($conn)) {
    action_response(false, reset_setup_message());
}

$action    = $_POST['action'] ?? '';
$requestId = (int) ($_POST['id'] ?? 0);
$handledBy = (int) $_SESSION['user_id'];
if ($requestId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    action_response(false, 'Invalid request.');
}

if ($action === 'reject') {
    $error = validate_fields($_POST, ['remarks' => ['text', 'Reason', true]]);
    if ($error) {
        action_response(false, $error);
    }
    $remarks = trim($_POST['remarks']);
    $stmt = $conn->prepare("UPDATE " . RESET_TABLE . "
        SET status = 'Rejected', remarks = ?, handled_by = ?, handled_at = NOW()
        WHERE id = ? AND status = 'Pending'");
    $stmt->bind_param("sii", $remarks, $handledBy, $requestId);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        action_response(false, 'This request was already handled. Refresh the page.');
    }
    action_response(true, 'Request rejected.');
}

// ---- approve ----
$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT r.id, r.user_id, r.status, u.position, u.first_name, u.last_name, u.osca_id
        FROM " . RESET_TABLE . " r
        JOIN user_table u ON u.id = r.user_id
        WHERE r.id = ? FOR UPDATE");
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();

    if (!$req || $req['status'] !== 'Pending') {
        throw new RuntimeException('This request was already handled. Refresh the page.');
    }
    if (strtolower(trim($req['position'])) !== 'member') {
        throw new RuntimeException('Only member accounts can be reset here.');
    }

    $temp = reset_temp_password();
    $hash = password_hash($temp, PASSWORD_DEFAULT);

    $stmt = $conn->prepare("UPDATE user_table SET password = ? WHERE id = ? AND position = 'member'");
    $stmt->bind_param("si", $hash, $req['user_id']);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        throw new RuntimeException('The member account could not be updated.');
    }

    $stmt = $conn->prepare("UPDATE " . RESET_TABLE . "
        SET status = 'Approved', handled_by = ?, handled_at = NOW()
        WHERE id = ? AND status = 'Pending'");
    $stmt->bind_param("ii", $handledBy, $requestId);
    $stmt->execute();

    $conn->commit();
} catch (RuntimeException $ex) {
    $conn->rollback();
    action_response(false, $ex->getMessage());
}

action_response(true, 'Password reset.', [
    'temp_password' => $temp,
    'member'        => trim($req['first_name'] . ' ' . $req['last_name']),
    'osca_id'       => $req['osca_id'],
]);
