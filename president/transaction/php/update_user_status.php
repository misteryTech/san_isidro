<?php
/**
 * President: set a member Inactive (no longer covered: cannot log in, and no
 * death benefit can be filed or approved for them) or Active again.
 *   POST JSON { osca_id, status: "Active" | "Inactive", reason }
 * Logged in user_status_logs with the reason and who did it.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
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
