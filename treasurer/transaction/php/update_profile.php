<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('treasurer');

header('Content-Type: application/json');


require_once __DIR__ . '/../../../database/connection.php';
// Ensure POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

// Collect POST data safely
$osca_id = $_SESSION['osca_id']; // always edit your own profile, never one named in the form
$chapter = $_POST['chapter'] ?? '';
$first_name = trim($_POST['first_name'] ?? '');
$last_name = trim($_POST['last_name'] ?? '');
$birth_date = $_POST['birth_date'] ?? '';
$place_birth = $_POST['place_birth'] ?? '';
$civil_status = $_POST['civil_status'] ?? '';
$pensioner = $_POST['pensioner'] ?? '';
$pension_details = $_POST['pension_details'] ?? '';
$mobileno = trim($_POST['mobileno'] ?? '');

// Validate required fields
if (empty($osca_id) || empty($first_name) || empty($last_name) || empty($mobileno)) {
    echo json_encode(['status' => 'error', 'message' => 'Required fields missing']);
    exit;
}

// No special characters; mobile number exactly 11 digits (same rules as registration)
require_once __DIR__ . '/../../../includes/validate.php';
$ruleError = validate_fields($_POST, [
    'first_name'      => ['name',   'First name',      true],
    'last_name'       => ['name',   'Last name',       true],
    'civil_status'    => ['name',   'Civil status',    false],
    'place_birth'     => ['text',   'Place of birth',  false],
    'pension_details' => ['text',   'Pension details', false],
    'mobileno'        => ['mobile', 'Mobile number',   true],
]);
if ($ruleError) {
    echo json_encode(['status' => 'error', 'message' => $ruleError]);
    exit;
}

// Prepare update statement
$stmt = $conn->prepare("UPDATE user_table
    SET chapter=?, first_name=?, last_name=?, birth_date=?, place_birth=?,
        civil_status=?, pensioner=?, pension_details=?, mobileno=?
    WHERE osca_id=?");

if (!$stmt) {
    echo json_encode(['status' => 'error', 'message' => 'Prepare failed: '.$conn->error]);
    exit;
}

$stmt->bind_param(
    "ssssssssss",
    $chapter,
    $first_name,
    $last_name,
    $birth_date,
    $place_birth,
    $civil_status,
    $pensioner,
    $pension_details,
    $mobileno,
    $osca_id
);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully!']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Update failed: '.$stmt->error]);
}

$stmt->close();
$conn->close();
exit; // ensure nothing else is output
