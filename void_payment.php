<?php
/**
 * Void a payment (treasurer / president): POST type, id, reason.
 * The payment is kept and marked VOID with who / when / why.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/fees.php';
require_role_api(...VOID_ROLES);
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/validate.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
    exit;
}

$error = validate_fields($_POST, ['reason' => ['text', 'Reason', true]]);
if ($error) {
    echo json_encode(['status' => 'error', 'message' => $error]);
    exit;
}

[$ok, $message] = payment_void($conn, $_POST['type'] ?? '', (int) ($_POST['id'] ?? 0), trim($_POST['reason']));
echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $message]);
