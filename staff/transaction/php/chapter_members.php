<?php
/**
 * Members registered to one chapter: chapter_members.php?ref=<chapter token>
 * Members store the chapter code (a few older records store the name),
 * so both are matched.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('staff');
require_once __DIR__ . '/../../../database/connection.php';
header('Content-Type: application/json');

$id = (int) ref_value('chapter');   // from the token, never a plain id
$stmt = $conn->prepare("SELECT chapter_code, chapter_name FROM chapters WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$chapter = $stmt->get_result()->fetch_assoc();
if (!$chapter) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Chapter not found.']);
    exit;
}

$stmt = $conn->prepare("
    SELECT id, osca_id, first_name, middle_name, last_name, account, status, date_registration
    FROM user_table
    WHERE position = 'member' AND (chapter = ? OR chapter = ?)
    ORDER BY last_name, first_name");
$stmt->bind_param("ss", $chapter['chapter_code'], $chapter['chapter_name']);
$stmt->execute();

$members = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $m) {
    $members[] = [
        'profile'    => page_link('view_user', 'user', $m['id']),
        'name'       => trim(preg_replace('/\s+/', ' ', $m['last_name'] . ', ' . $m['first_name'] . ' ' . $m['middle_name'])),
        'osca_id'    => $m['osca_id'],
        'account'    => $m['account'] ?: 'Associate',
        'status'     => $m['status'] ?: '',
        'registered' => $m['date_registration'] ? date('M d, Y', strtotime($m['date_registration'])) : '',
    ];
}

echo json_encode([
    'status'  => 'success',
    'chapter' => $chapter,
    'members' => $members,
]);
