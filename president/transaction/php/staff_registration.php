<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('president');
include('../../../database/connection.php');
header('Content-Type: application/json');
require_once __DIR__ . '/../../../includes/avatar.php';
$photoTemp = null;

try {
    $required = ['first_name', 'middle_name', 'last_name', 'osca_id', 'position', 'password'];
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }

    // No special characters; mobile number exactly 11 digits (same rules as the form)
    require_once __DIR__ . '/../../../includes/validate.php';
    $error = validate_fields($_POST, [
        'osca_id'         => ['osca',   'OSCA ID',         true],
        'first_name'      => ['name',   'First name',      true],
        'middle_name'     => ['name',   'Middle name',     false],
        'last_name'       => ['name',   'Last name',       true],
        'place_birth'     => ['text',   'Place of birth',  false],
        'pension_details' => ['text',   'Pension details', false],
        'mobileno'        => ['mobile', 'Mobile number',   false],
    ]);
    if ($error) {
        throw new Exception($error);
    }
    if (!in_array($_POST['position'], ['encoder', 'treasurer', 'president', 'staff'], true)) {
        throw new Exception('Invalid position.');
    }

    // Required
    $first_name  = trim($_POST['first_name']);
    $middle_name = trim($_POST['middle_name']);
    $last_name   = trim($_POST['last_name']);
    $osca_id     = $_POST['osca_id'];
    $position    = $_POST['position'];
    $password    = password_hash($_POST['password'], PASSWORD_DEFAULT);

    // Optional
    $chapter          = $_POST['chapter'] ?? null;
    $birth_date       = $_POST['birth_date'] ?? null;
    $civil_status     = $_POST['civil_status'] ?? null;
    $place_birth      = $_POST['place_birth'] ?? null;
    $pensioner        = $_POST['pensioner'] ?? null;
    $pension_details  = $_POST['pension_details'] ?? null;
    $date_registration= $_POST['date_registration'] ?? date('Y-m-d H:i:s');
    $mobileno            = trim($_POST['mobileno'] ?? '') ?: null;
    $account          = $_POST['account'] ?? 'Regular';
    $status           = $_POST['status'] ?? 'Active';

    // CHECK DUPLICATE OSCA ID
    $check = $conn->prepare("SELECT id FROM user_table WHERE osca_id = ?");
    $check->bind_param("s", $osca_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        throw new Exception("OSCA ID already exists.");
    }

    // Optional profile photo (camera or upload): check it before creating the account
    $photoTemp = avatar_stage($_FILES['photo'] ?? null);   // throws RuntimeException with a user-safe message

    // INSERT
    $stmt = $conn->prepare("
        INSERT INTO user_table (
            chapter, osca_id, first_name, middle_name, last_name, birth_date,
            civil_status, place_birth, pensioner, pension_details,
            date_registration, position, password, mobileno, account, status
        ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ");

    $stmt->bind_param(
        "ssssssssssssssss",
        $chapter, $osca_id, $first_name, $middle_name, $last_name,
        $birth_date, $civil_status, $place_birth, $pensioner, $pension_details,
        $date_registration, $position, $password, $mobileno, $account, $status
    );

    $stmt->execute();
    avatar_commit($photoTemp, $stmt->insert_id);

    echo json_encode([
        'success' => true,
        'message' => 'User registered successfully.'
    ]);

} catch (Exception $e) {
    avatar_discard($photoTemp ?? null);
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
