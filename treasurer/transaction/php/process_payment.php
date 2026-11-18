<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_access_api('treasurer', 'payments'); // treasurer, or staff granted payment access
require_once __DIR__ . '/../../../database/connection.php';

function back($status)
{
    header("Location: ../../membership_payment.php?status=" . $status);
    exit;
}

$osca_id = trim($_POST['osca_id'] ?? '');
$type    = $_POST['payment_type'] ?? '';
$receipt = trim($_POST['receipt'] ?? '');
$amount  = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
$month   = $_POST['month'] ?? '';          // <input type="month"> sends "YYYY-MM"
$region  = trim($_POST['region'] ?? '');
$today   = date('Y-m-d');

if ($osca_id === '' || $receipt === '' || $amount === false || $amount <= 0) {
    back('error');
}

switch ($type) {

  case 'membership':
    $stmt = $conn->prepare("INSERT INTO membership_fees (osca_id, amount, due_date, status, receipt_no)
                            VALUES (?, ?, ?, 'paid', ?)");
    $stmt->bind_param("sdss", $osca_id, $amount, $today, $receipt);
    break;

  case 'monthly':
    // Store the first day of the chosen month. Previously only the year number
    // was written into this date column, so the month was lost.
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        back('error');
    }
    $monthDate = $month . '-01';
    $stmt = $conn->prepare("INSERT INTO monthly_dues (osca_id, amount, month, status, receipt_no)
                            VALUES (?, ?, ?, 'paid', ?)");
    $stmt->bind_param("sdss", $osca_id, $amount, $monthDate, $receipt);
    break;

  case 'regional':
    if ($region === '') {
        back('error');
    }
    $stmt = $conn->prepare("INSERT INTO regional_fees (osca_id, amount, region, due_date, status, receipt_no)
                            VALUES (?, ?, ?, ?, 'paid', ?)");
    $stmt->bind_param("sdsss", $osca_id, $amount, $region, $today, $receipt);
    break;

  default:
    back('error');
}

back($stmt->execute() ? 'success' : 'error');
