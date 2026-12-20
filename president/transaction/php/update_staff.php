<?php
/**
 * President: edit a staff / officer account from the Staff List.
 *   POST ref=<user token>, first_name, middle_name, last_name, osca_id, chapter,
 *        position, status, account, mobileno, birth_date, civil_status,
 *        place_birth, password (blank = keep current)
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/validate.php';
require_once __DIR__ . '/../../../includes/permissions.php';
header('Content-Type: application/json');

function staff_edit_fail($message)
{
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    staff_edit_fail('Invalid request.');
}

$id = (int) url_token_value('user', $_POST['ref'] ?? '');
if ($id <= 0) {
    staff_edit_fail('Invalid request.');
}

$stmt = $conn->prepare("SELECT id, position, status FROM user_table WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (!$user || strtolower(trim($user['position'])) === 'member') {
    staff_edit_fail('Staff account not found.');
}

$in = array_map(function ($v) { return is_string($v) ? trim($v) : ''; }, $_POST);

$error = validate_fields($in, [
    'first_name'  => ['name',   'First name',     true],
    'middle_name' => ['name',   'Middle name',    false],
    'last_name'   => ['name',   'Last name',      true],
    'osca_id'     => ['osca',   'OSCA ID',        true],
    'place_birth' => ['text',   'Place of birth', false],
    'mobileno'    => ['mobile', 'Mobile number',  false],
]);
if ($error) {
    staff_edit_fail($error);
}

$position = strtolower($in['position'] ?? '');
$status   = $in['status'] ?? '';
if (!in_array($position, ['president', 'treasurer', 'encoder', 'staff'], true)) {
    staff_edit_fail('Invalid position.');
}
if (!in_array($status, ['Active', 'Inactive'], true)) {
    staff_edit_fail('Invalid status.');
}

// The president cannot lock themselves out by changing their own role or status.
if ($id === (int) $_SESSION['user_id']) {
    $position = strtolower(trim($user['position']));
    $status   = ucfirst(strtolower(trim($user['status'])));
}

$account = in_array($in['account'] ?? '', ['Regular', 'Associate'], true) ? $in['account'] : null;
$civil   = in_array($in['civil_status'] ?? '', ['single', 'married', 'widowed', 'separated', 'divorced'], true) ? $in['civil_status'] : null;
$birth   = ($in['birth_date'] ?? '') !== '' ? $in['birth_date'] : null;
if ($birth !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) {
    staff_edit_fail('Invalid birth date.');
}

$chapter = $in['chapter'] ?? '';
if ($chapter !== '') {
    $c = $conn->prepare("SELECT 1 FROM chapters WHERE chapter_code = ? LIMIT 1");
    $c->bind_param("s", $chapter);
    $c->execute();
    if (!$c->get_result()->fetch_row()) {
        staff_edit_fail('Unknown chapter.');
    }
} else {
    $chapter = null;
}

// OSCA ID must stay unique
$dup = $conn->prepare("SELECT id FROM user_table WHERE osca_id = ? AND id <> ? LIMIT 1");
$dup->bind_param("si", $in['osca_id'], $id);
$dup->execute();
if ($dup->get_result()->fetch_row()) {
    staff_edit_fail('OSCA ID already exists.');
}

$middle   = $in['middle_name'] !== '' ? $in['middle_name'] : null;
$mobile   = $in['mobileno'] !== '' ? $in['mobileno'] : null;
$place    = $in['place_birth'] !== '' ? $in['place_birth'] : null;

$sql = "UPDATE user_table SET first_name = ?, middle_name = ?, last_name = ?, osca_id = ?, chapter = ?,
               position = ?, status = ?, account = ?, mobileno = ?, birth_date = ?, civil_status = ?, place_birth = ?";
$types  = "ssssssssssss";
$values = [$in['first_name'], $middle, $in['last_name'], $in['osca_id'], $chapter,
           $position, $status, $account, $mobile, $birth, $civil, $place];

$password = $_POST['password'] ?? '';
if ($password !== '') {
    if (strlen($password) < 6) {
        staff_edit_fail('New password must be at least 6 characters.');
    }
    $sql     .= ", password = ?";
    $types   .= "s";
    $values[] = password_hash($password, PASSWORD_DEFAULT);
}
$sql     .= " WHERE id = ?";
$types   .= "i";
$values[] = $id;

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$values);
$stmt->execute();

// Payment access is only for active staff accounts: drop it if that no longer applies.
if (($position !== 'staff' || $status === 'Inactive') && permissions_table_exists()) {
    $del = $conn->prepare("DELETE FROM user_permissions WHERE user_id = ? AND permission = 'payments'");
    $del->bind_param("i", $id);
    $del->execute();
}

echo json_encode(['success' => true, 'message' => 'Staff details updated.']);
