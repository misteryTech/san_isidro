<?php
/**
 * President: decline a pending payment release request.
 *   POST ref=<release token>, reason
 * The treasurer sees the reason and can send a corrected request.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/fees.php';
require_once __DIR__ . '/../../../includes/claims.php';

$prr_id = (int) url_token_value('release', $_POST['ref'] ?? '');
$reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $prr_id <= 0) {
    $_SESSION['error_message'] = 'Invalid request.';
    header('Location: ../../payment_request');
    exit;
}

if (!decline_ready($conn)) {
    $_SESSION['error_message'] = 'Declining is not set up yet. Run database/fixes/2026-12-21_decline_release.sql in phpMyAdmin once.';
} elseif ($reason === '' || mb_strlen($reason) > 255) {
    $_SESSION['error_message'] = 'Please enter a reason (up to 255 characters).';
} else {
    $by = fee_recorder();
    // "status = 'Pending'": never decline a request that was already approved or declined
    $stmt = $conn->prepare("
        UPDATE payment_release_requests
        SET status = 'Declined', approved = 0, declined_at = NOW(), declined_by = ?, decline_reason = ?
        WHERE id = ? AND status = 'Pending'
    ");
    $stmt->bind_param("ssi", $by, $reason, $prr_id);
    $stmt->execute();
    if ($stmt->affected_rows === 1) {
        $_SESSION['success_message'] = 'Request declined. The treasurer can now send a corrected request.';
    } else {
        $_SESSION['error_message'] = 'This request was already decided.';
    }
}

header('Location: ../../' . page_link('view_payment_request', 'release', $prr_id));
exit;
