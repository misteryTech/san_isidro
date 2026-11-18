<?php
/**
 * Public: a member asks for a password reset (forgot_password.php).
 * The reply never says whether the OSCA ID / mobile number exist, so this
 * can't be used to find accounts. Staff or the president approve it.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/validate.php';
require_once __DIR__ . '/includes/password_reset.php';
header('Content-Type: application/json');

function forgot_response($ok, $message)
{
    echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    forgot_response(false, 'Invalid request.');
}

$error = validate_fields($_POST, [
    'osca_id'  => ['osca',   'OSCA ID',       true],
    'mobileno' => ['mobile', 'Mobile number', true],
]);
if ($error) {
    forgot_response(false, $error);
}

if (!reset_table_exists($conn)) {
    error_log(reset_setup_message());
    forgot_response(false, 'Password reset is not available yet. Please contact the office.');
}

$osca_id  = trim($_POST['osca_id']);
$mobileno = trim($_POST['mobileno']);
$ip       = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);

// Limit repeated requests from the same connection
$stmt = $conn->prepare("SELECT COUNT(*) c FROM " . RESET_TABLE . " WHERE request_ip = ? AND requested_at > NOW() - INTERVAL 1 HOUR");
$stmt->bind_param("s", $ip);
$stmt->execute();
if ((int) $stmt->get_result()->fetch_assoc()['c'] >= RESET_MAX_PER_IP_PER_HOUR) {
    forgot_response(false, 'Too many requests. Please try again later or visit the office.');
}

$sent = 'Request sent. If the OSCA ID and mobile number match a member account, the staff will contact you '
      . 'or you may visit the office to receive your temporary password. Please bring a valid ID.';

// Only active member accounts whose registered mobile number matches
$stmt = $conn->prepare("SELECT id, mobileno, position, status FROM user_table WHERE osca_id = ? LIMIT 1");
$stmt->bind_param("s", $osca_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$eligible = $user
    && strtolower(trim($user['position'])) === 'member'
    && !in_array(strtolower(trim($user['status'] ?? '')), ['deceased', 'inactive'], true)
    && hash_equals((string) $user['mobileno'], $mobileno);

if ($eligible) {
    // One open request per member is enough
    $stmt = $conn->prepare("SELECT 1 FROM " . RESET_TABLE . " WHERE user_id = ? AND status = 'Pending' LIMIT 1");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $stmt = $conn->prepare("INSERT INTO " . RESET_TABLE . " (user_id, osca_id, request_ip) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $user['id'], $osca_id, $ip);
        $stmt->execute();
    }
}

// Same answer either way
forgot_response(true, $sent);
