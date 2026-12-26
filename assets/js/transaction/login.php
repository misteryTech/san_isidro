<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../database/connection.php';
header('Content-Type: application/json');

function login_response($status, $message, $position = null)
{
    echo json_encode(['status' => $status, 'message' => $message, 'position' => $position]);
    exit;
}

$osca_id  = trim($_POST['osca_id'] ?? '');
$password = $_POST['password'] ?? '';

if ($osca_id === '' || $password === '') {
    login_response('error', 'Please enter your OSCA ID and password.');
}

$stmt = $conn->prepare("SELECT * FROM user_table WHERE osca_id = ? LIMIT 1");
$stmt->bind_param("s", $osca_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Same message whether the OSCA ID or the password is wrong, so the form
// can't be used to find out which OSCA IDs have accounts.
if (!$user || !password_verify($password, $user['password'])) {
    login_response('error', 'Invalid OSCA ID or password.');
}

// Account status is only revealed to someone who knows the password.
$status = strtolower(trim($user['status'] ?? ''));
if ($status === 'deceased') {
    login_response('error', 'This account is marked as deceased. Login not allowed.');
}
if ($status === 'inactive') {
    // Members are set inactive for unpaid contributions; only the office can reactivate them.
    login_response('error', strtolower(trim($user['position'] ?? '')) === 'member'
        ? 'Your membership is inactive. Please visit the association office to settle your contributions and have your account reactivated.'
        : 'This account is inactive. Please contact the president.');
}

// New session ID on login (prevents session fixation).
session_regenerate_id(true);

$_SESSION['user_id']           = $user['id'];
$_SESSION['osca_id']           = $user['osca_id'];
$_SESSION['first_name']        = $user['first_name'];
$_SESSION['last_name']         = $user['last_name'];
$_SESSION['position']          = strtolower(trim($user['position']));
$_SESSION['chapter']           = $user['chapter'];
$_SESSION['account']           = $user['account'];
$_SESSION['date_registration'] = $user['date_registration'];

$conn->close();
login_response('success', 'Login successful!', $_SESSION['position']);
