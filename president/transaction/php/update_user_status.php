<?php
/**
 * Set a member Inactive (no longer covered: cannot log in, and no death
 * benefit can be filed or approved for them) or Active again.
 *   POST JSON { osca_id, status: "Active" | "Inactive", reason }
 * Only the president sets a member Inactive. The president, treasurer and
 * staff can reactivate (an inactive member cannot log in, so this is done
 * at the office once they have paid).
 * Logged in user_status_logs with the reason and who did it.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president', 'treasurer', 'staff');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/standing.php';
require_once __DIR__ . '/../../../includes/fees.php'; // fee_recorder()
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$data   = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$oscaId = trim((string) ($data['osca_id'] ?? ''));
$status = ucfirst(strtolower(trim((string) ($data['status'] ?? ''))));   // "INACTIVE" -> "Inactive"
$reason = (string) ($data['reason'] ?? '');

if ($status === 'Inactive' && current_role() !== 'president') {
    auth_fail(403, 'Only the president can set a member Inactive.');
}

if ($oscaId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing member.']);
    exit;
}

$error = set_member_status($conn, $oscaId, $status, $reason, fee_recorder());
echo json_encode($error === null
    ? ['success' => true, 'status' => $status, 'message' => $status === 'Inactive'
        ? 'Member set Inactive. They can no longer log in or receive death benefits until set Active again.'
        : 'Member is Active again.']
    : ['success' => false, 'message' => $error]);
