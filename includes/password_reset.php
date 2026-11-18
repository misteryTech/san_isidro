<?php
/**
 * Password reset requests: members ask (forgot_password.php), staff or the
 * president approve (password_requests page) and hand over a temporary
 * password. Table: database/fixes/2026-11-18_password_reset_requests.sql
 */

const RESET_TABLE = 'password_reset_requests';
const RESET_APPROVERS = ['staff', 'president'];
const RESET_MAX_PER_IP_PER_HOUR = 5;

function reset_table_exists(mysqli $conn)
{
    static $exists = null;
    if ($exists === null) {
        $exists = $conn->query("SHOW TABLES LIKE '" . RESET_TABLE . "'")->num_rows > 0;
    }
    return $exists;
}

/** Readable temporary password: 8 characters, no look-alikes (0/O, 1/I/l). */
function reset_temp_password()
{
    $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 8; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

function reset_pending_count(mysqli $conn)
{
    if (!reset_table_exists($conn)) {
        return 0;
    }
    return (int) $conn->query("SELECT COUNT(*) c FROM " . RESET_TABLE . " WHERE status = 'Pending'")->fetch_assoc()['c'];
}

/** Message shown on pages when the table hasn't been created yet. */
function reset_setup_message()
{
    return 'Password requests are not set up yet. Run database/fixes/2026-11-18_password_reset_requests.sql in phpMyAdmin once.';
}
