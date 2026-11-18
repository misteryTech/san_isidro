<?php
/**
 * Extra permissions the president can switch on/off for staff.
 * Table: database/fixes/2026-11-19_user_permissions.sql
 *
 * 'payments' -> the treasurer's payment pages (walk-in, membership fees,
 *               cashless confirmations), for when the treasurer is absent.
 */

const PERMISSIONS = [
    'payments' => [
        'label'       => 'Treasurer payments',
        'for_roles'   => ['staff'],               // who can be granted it
        'description' => 'Walk-in payments, membership fees and cashless payment confirmations',
    ],
];

function permissions_db()
{
    // Use the page's connection; open it here if the page hasn't yet.
    // ("global" so connection.php's $conn lands in the global scope, where
    // the page's own require_once of connection.php will find it.)
    global $conn;
    static $own = null;
    if (!($conn instanceof mysqli)) {
        require __DIR__ . '/../database/connection.php';
        return $conn;
    }
    // Many pages close $conn before the layout (sidebar) runs: use a
    // connection of our own in that case.
    try {
        $conn->thread_id; // throws once the connection is closed
        return $conn;
    } catch (Throwable $closed) {
        if ($own === null) {
            $own = (function () {
                require __DIR__ . '/../database/connection.php';
                return $conn;
            })();
        }
        return $own;
    }
}

function permissions_table_exists()
{
    static $exists = null;
    if ($exists === null) {
        $exists = permissions_db()->query("SHOW TABLES LIKE 'user_permissions'")->num_rows > 0;
    }
    return $exists;
}

/**
 * Does the logged-in user have this extra permission?
 * Read from the database on every request, so switching it off works at once.
 */
function user_has_permission($permission)
{
    static $cache = [];
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0 || !isset(PERMISSIONS[$permission]) || !permissions_table_exists()) {
        return false;
    }
    $role = strtolower(trim($_SESSION['position'] ?? ''));
    if (!in_array($role, PERMISSIONS[$permission]['for_roles'], true)) {
        return false;
    }
    if (!isset($cache[$permission])) {
        $stmt = permissions_db()->prepare("SELECT 1 FROM user_permissions WHERE user_id = ? AND permission = ? LIMIT 1");
        $stmt->bind_param("is", $userId, $permission);
        $stmt->execute();
        $cache[$permission] = $stmt->get_result()->num_rows > 0;
    }
    return $cache[$permission];
}

/** Grants for a permission: [user_id => ['granted_at' => ..., 'granted_by_name' => ...]] */
function permission_grants($permission)
{
    if (!permissions_table_exists()) {
        return [];
    }
    $stmt = permissions_db()->prepare("
        SELECT p.user_id, p.granted_at, g.first_name, g.last_name
        FROM user_permissions p
        LEFT JOIN user_table g ON g.id = p.granted_by
        WHERE p.permission = ?");
    $stmt->bind_param("s", $permission);
    $stmt->execute();
    $out = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[(int) $r['user_id']] = [
            'granted_at'      => $r['granted_at'],
            'granted_by_name' => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
        ];
    }
    return $out;
}
