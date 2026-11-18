<?php
/**
 * Serves a profile photo: avatar.php?ref=<user token>
 * Logged-in users only. Shows a default picture when the user has no photo.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/avatar.php';

if (current_role() === null) {
    http_response_code(401);
    exit;
}

$file = avatar_file((int) ref_value('user'));

// Private: only the logged-in user's browser may cache it.
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');

if ($file === null) {
    header('Content-Type: image/svg+xml');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">'
       . '<rect width="120" height="120" fill="#e0e6f1"/>'
       . '<circle cx="60" cy="46" r="22" fill="#9aa9c4"/>'
       . '<path d="M20 112c4-24 20-36 40-36s36 12 40 36z" fill="#9aa9c4"/></svg>';
    exit;
}

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))]);
header('Content-Length: ' . filesize($file));
readfile($file);
