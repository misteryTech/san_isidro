<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('treasurer');
require_once __DIR__ . "/../../../database/connection.php";
require_once __DIR__ . '/../../../includes/fees.php';

/*
|--------------------------------------------------------------------------
| VALIDATE REQUEST
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Invalid request method');
}

if (empty($_POST['disbursement_id'])) {
    die('Disbursement ID is required');
}

$disbursement_id = (int) $_POST['disbursement_id'];
$released_by     = fee_recorder(); // "Name (Treasurer)", for the claim logs

/*
|--------------------------------------------------------------------------
| CHECK IF ALREADY RELEASED
|--------------------------------------------------------------------------
*/
$checkStmt = $conn->prepare("
    SELECT released
    FROM disbursements
    WHERE id = ?
    LIMIT 1
");
$checkStmt->bind_param("i", $disbursement_id);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    die('Disbursement not found');
}

$row = $checkResult->fetch_assoc();

if ((int)$row['released'] === 1) {
    $_SESSION['error'] = 'Disbursement already released.';
    header('Location: ../../confirm_payment.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| UPDATE DISBURSEMENT
|--------------------------------------------------------------------------
*/
$updateStmt = $conn->prepare("
    UPDATE disbursements
    SET
        released = 1,
        released_by = ?,
        released_date = NOW()
    WHERE id = ? AND (released IS NULL OR released = 0)
");

$updateStmt->bind_param("si", $released_by, $disbursement_id);

// New disbursements have released = NULL. The check also stops two clicks at the same moment both releasing.
if ($updateStmt->execute() && $updateStmt->affected_rows === 1) {
    $_SESSION['success'] = 'Disbursement successfully released.';
} else {
    $_SESSION['error'] = 'Failed to release disbursement.';
}

/*
|--------------------------------------------------------------------------
| REDIRECT BACK
|--------------------------------------------------------------------------
*/
header('Location: ../../confirm_payment.php');
exit;
