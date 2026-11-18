<?php
/**
 * Receipt details for one fee payment: receipt_data.php?type=monthly&id=12
 * Members may only open their own receipts; treasurer, president and staff any.
 */
require_once __DIR__ . '/includes/auth.php';
require_role_api('member', 'staff', 'treasurer', 'president');
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/fees.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$receipt = fee_receipt($conn, $_GET['type'] ?? '', (int) ($_GET['id'] ?? 0));

$isOwner = $receipt && hash_equals((string) ($_SESSION['osca_id'] ?? ''), $receipt['osca_id']);
if (!$receipt || (current_role() === 'member' && !$isOwner)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Receipt not found.']);
    exit;
}

echo json_encode(['status' => 'success', 'receipt' => $receipt]);
