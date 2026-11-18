<?php
/**
 * Receipt details for one payment: receipt_data.php?ref=<payment token>
 * Members may only open their own receipts; treasurer, president and staff any.
 */
require_once __DIR__ . '/includes/auth.php';
require_role_api('member', 'staff', 'treasurer', 'president');
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/fees.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

// The token holds "type:id" (e.g. monthly:12); plain ids are not accepted
[$type, $id] = array_pad(explode(':', (string) ref_value('pay'), 2), 2, '');
$receipt = fee_receipt($conn, $type, (int) $id);

$isOwner = $receipt && hash_equals((string) ($_SESSION['osca_id'] ?? ''), $receipt['osca_id']);
if (!$receipt || (current_role() === 'member' && !$isOwner)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Receipt not found.']);
    exit;
}

$receipt['ref'] = url_token('pay', $type . ':' . (int) $id);
echo json_encode(['status' => 'success', 'receipt' => $receipt]);
