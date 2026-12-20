<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('member');
require_once __DIR__ . "/../../../database/connection.php";
require_once __DIR__ . '/../../../includes/fees.php';

header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["status" => "error", "message" => "Invalid request."]);
    exit;
}

// payments are linked to members by OSCA ID (the table has no user_id column)
$osca_id             = $_SESSION['osca_id'] ?? ''; // the logged-in member is the payer
$deceased_benefit_id = $_POST['application_id'] ?? null;
$transaction_type    = 'online';
$amount              = $_POST['amount'] ?? null;
$payment_method      = 'Cashless';
$reference_no        = $_POST['reference_no'] ?? null;
$remarks             = 'Cashless payment';
$payment_status      = 'pending';
$transact_by         = fee_recorder(); // "Name (Member)", for the payment logs

if (!$osca_id || !$deceased_benefit_id || !$amount || !$reference_no) {
    echo json_encode([
        "status" => "error",
        "message" => "All required fields must be filled."
    ]);
    exit;
}

/* ===============================
   PHOTO RECEIPT UPLOAD
================================ */
require_once __DIR__ . '/../../../includes/upload.php';
$uploadDir = __DIR__ . "/../../../assets/uploads/payment_receipts";

try {
    $receiptPhoto = store_upload($_FILES['screenshot'] ?? null, $uploadDir, ['jpg', 'jpeg', 'png', 'webp'], 'Receipt screenshot');
} catch (RuntimeException $ex) {
    echo json_encode(["status" => "error", "message" => $ex->getMessage()]);
    exit;
}

/* ===============================
   INSERT PAYMENT
================================ */
$stmt = $conn->prepare("
    INSERT INTO payments (
        osca_id,
        deceased_benefit_id,
        transaction_type,
        amount,
        payment_status,
        payment_method,
        reference_no,
        receipt_photo,
        remarks,
        transact_by
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "sisdssssss",
    $osca_id,
    $deceased_benefit_id,
    $transaction_type,
    $amount,
    $payment_status,
    $payment_method,
    $reference_no,
    $receiptPhoto,
    $remarks,
    $transact_by
);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "Payment and receipt uploaded successfully."
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to save payment."
    ]);
}

$stmt->close();
$conn->close();
