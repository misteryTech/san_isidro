<?php
/**
 * Announcements: posts the president publishes on the dashboards.
 * The table is created by database/fixes/2026-12-26_announcements.sql;
 * until then announcements_ready() is false and nothing is shown.
 */
require_once dirname(__DIR__) . '/config.php'; // ASSETS_URL

const ANNOUNCE_AUDIENCES = [
    'all'     => 'Everyone',
    'members' => 'Members only',
    'staff'   => 'Officers and staff only',
];
const ANNOUNCE_FILE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
const ANNOUNCE_IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'webp'];

function announce_dir()
{
    return dirname(__DIR__) . '/assets/uploads/announcements';
}

function announce_file_url($name)
{
    return ASSETS_URL . 'uploads/announcements/' . rawurlencode($name);
}

function announce_is_image($name)
{
    return $name !== null && $name !== ''
        && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ANNOUNCE_IMAGE_TYPES, true);
}

function announcements_ready(mysqli $conn)
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = $conn->query("SELECT 1 FROM announcements LIMIT 0") !== false;
        } catch (mysqli_sql_exception $e) {
            $ready = false; // table not created yet
        }
    }
    return $ready;
}

/** The audience key a role sees besides "all". */
function announce_role_audience($role)
{
    return $role === 'member' ? 'members' : 'staff';
}

/**
 * Posts showing today for a role, pinned first, newest first.
 */
function announcements_for(mysqli $conn, $role, $limit = 10)
{
    if (!announcements_ready($conn)) {
        return [];
    }
    $today    = date('Y-m-d');
    $audience = announce_role_audience($role);
    $limit    = max(1, (int) $limit);
    $stmt = $conn->prepare("
        SELECT * FROM announcements
        WHERE status = 'published'
          AND audience IN ('all', ?)
          AND (show_from  IS NULL OR show_from  <= ?)
          AND (show_until IS NULL OR show_until >= ?)
        ORDER BY is_pinned DESC, COALESCE(show_from, DATE(created_at)) DESC, id DESC
        LIMIT $limit
    ");
    $stmt->bind_param('sss', $audience, $today, $today);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Label + badge colour for the management list. */
function announce_state(array $a)
{
    $today = date('Y-m-d');
    if ($a['status'] !== 'published') {
        return ['Hidden', 'secondary'];
    }
    if (!empty($a['show_from']) && $a['show_from'] > $today) {
        return ['Scheduled', 'info'];
    }
    if (!empty($a['show_until']) && $a['show_until'] < $today) {
        return ['Ended', 'dark'];
    }
    return ['Showing', 'success'];
}

function announce_delete_file($name)
{
    if ($name !== null && $name !== '' && basename($name) === $name) {
        $path = announce_dir() . '/' . $name;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
