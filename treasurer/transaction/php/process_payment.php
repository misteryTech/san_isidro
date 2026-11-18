<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_access_api('treasurer', 'payments'); // treasurer, or staff granted payment access
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/fees.php';

/** Back to the payment page; on success it opens the new receipt. */
function back($status, $message = '', $receipt = '')
{
    $q = ['status' => $status];
    if ($message !== '') $q['msg'] = $message;
    if ($receipt !== '') $q['receipt'] = $receipt;
    header("Location: ../../membership_payment.php?" . http_build_query($q));
    exit;
}

$osca_id = trim($_POST['osca_id'] ?? '');
$type    = $_POST['payment_type'] ?? '';
$receipt = trim($_POST['receipt'] ?? '');
$amount  = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
$month   = $_POST['month'] ?? '';          // <input type="month"> sends "YYYY-MM"
$region  = trim($_POST['region'] ?? '');
$today   = date('Y-m-d');

if ($osca_id === '' || $amount === false || $amount <= 0 || !isset(FEE_TYPES[$type])) {
    back('error', 'Please choose a fee and try again.');
}
if ($receipt === '' || !preg_match('/^[A-Za-z0-9\-\/ ]{1,50}$/', $receipt)) {
    back('error', 'Receipt No. may only contain letters, numbers, - and /.');
}

$table   = FEE_TYPES[$type]['table'];
$columns = fee_columns($conn, $table);
$values  = ['osca_id' => $osca_id, 'amount' => $amount, 'status' => 'paid', 'receipt_no' => $receipt];

switch ($type) {
    case 'membership':
        $values['due_date'] = $today;
        break;

    case 'monthly':
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            back('error', 'Please choose the month being paid.');
        }
        // Until the receipts setup script is run this column is YEAR(4) and can
        // only hold the year; afterwards it is a DATE and keeps the month too.
        $values['month'] = strpos($columns['month'] ?? '', 'year') === 0 ? $m[1] : $month . '-01';
        break;

    case 'regional':
        if ($region === '') {
            back('error', 'Please enter the region.');
        }
        if (strpos($columns['receipt_no'] ?? '', 'int') === 0 && !ctype_digit($receipt)) {
            back('error', 'For regional fees the Receipt No. must be numbers only (until the receipts setup script is run).');
        }
        $values['region']   = $region;
        $values['due_date'] = $today;
        break;
}

// Who took the payment (new column; skipped until the setup script is run)
if (isset($columns['recorded_by'])) {
    $values['recorded_by'] = fee_recorder();
}

$names = array_keys($values);
$sql   = "INSERT INTO `$table` (`" . implode('`, `', $names) . "`) VALUES (" . implode(', ', array_fill(0, count($names), '?')) . ")";
$types = '';
foreach ($names as $n) $types .= $n === 'amount' ? 'd' : 's';
$params = array_values($values);

try {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} catch (mysqli_sql_exception $ex) {
    error_log('process_payment: ' . $ex->getMessage());
    back('error', 'The payment could not be saved. Please check the details and try again.');
}

back('success', '', url_token('pay', $type . ':' . $stmt->insert_id));   // token, not the id
