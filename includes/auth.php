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

require_once __DIR__ . '/url_token.php'; // opaque ids in links

if (session_status() === PHP_SESSION_NONE) {
    // HttpOnly: JS can't read the session cookie.
    // SameSite=Lax: other sites can't POST to our handlers with the user's
    // session (blocks most cross-site request forgery).
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Escape a value for safe output inside HTML text or attributes. */
function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Dashboard URL (relative to the site root) for the logged-in user, or null. */
function dashboard_for_current_user()
{
    $role = current_role();
    return in_array($role, APP_ROLES, true) ? $role . '/dashboard.php' : null;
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
    page_access_ok(true);
}

/**
 * Guard for pages a role owns but that can also be opened by a user the
 * president granted an extra permission (e.g. staff covering the treasurer's
 * payments). Example: require_access_page('treasurer', 'payments');
 */
function require_access_page($role, $permission)
{
    $current = current_role();
    if ($current === $role) {
        page_access_ok(true);
        return;
    }
    require_once __DIR__ . '/permissions.php';
    if ($current !== null && user_has_permission($permission)) {
        page_access_ok(true);
        return;
    }
    require_role_page($role); // redirects with the normal rules
}

/** Same as require_access_page(), for AJAX / form handlers (JSON 401/403). */
function require_access_api($role, $permission)
{
    $current = current_role();
    if ($current === $role) {
        return;
    }
    require_once __DIR__ . '/permissions.php';
    if ($current !== null && user_has_permission($permission)) {
        return;
    }
    require_role_api($role);
}

/** Remembers that this request's page check already passed (used by layout.php). */
function page_access_ok($set = null)
{
    static $ok = false;
    if ($set !== null) {
        $ok = (bool) $set;
    }
    return $ok;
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
