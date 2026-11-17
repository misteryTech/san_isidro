<?php
/**
 * Shared authentication / authorization helpers.
 *
 * Pages:     require_role_page('treasurer');
 * Handlers:  require_role_api('president');
 *            require_role_api('member', 'staff');   // several roles allowed
 *
 * Roles are compared case-insensitively against $_SESSION['position'],
 * which is set by assets/js/transaction/login.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const APP_ROLES = ['member', 'staff', 'treasurer', 'president'];

/** Lower-cased role of the logged-in user, or null if not logged in. */
function current_role()
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['position'])) {
        return null;
    }
    return strtolower(trim($_SESSION['position']));
}

function role_allowed($role, array $roles)
{
    return $role !== null && in_array($role, array_map('strtolower', $roles), true);
}

/**
 * Guard for HTML pages living one folder deep (member/, staff/, ...).
 * Not logged in  -> login page.
 * Wrong role     -> the user's own dashboard.
 */
function require_role_page(...$roles)
{
    $role = current_role();

    if ($role === null || !in_array($role, APP_ROLES, true)) {
        header('Location: ../login.php');
        exit;
    }

    if (!role_allowed($role, $roles)) {
        header('Location: ../' . $role . '/dashboard.php');
        exit;
    }
}

/**
 * Guard for AJAX / form handlers. Responds with JSON 401/403 and stops.
 * Both "status"/"message" and "success"/"error" keys are sent because the
 * existing front-end scripts read different ones.
 */
function require_role_api(...$roles)
{
    $role = current_role();

    if ($role === null) {
        auth_fail(401, 'You are not logged in. Please log in again.');
    }

    if (!role_allowed($role, $roles)) {
        auth_fail(403, 'You are not allowed to perform this action.');
    }
}

function auth_fail($code, $message)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode([
        'status'  => 'error',
        'success' => false,
        'message' => $message,
        'error'   => $message,
    ]);
    exit;
}
