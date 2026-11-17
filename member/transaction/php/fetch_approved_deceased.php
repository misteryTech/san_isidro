<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('member');
include('../../../database/connection.php');

$query = "
    SELECT
        dba.id,
        dba.osca_id,
        dba.created_at,
        CONCAT(ut.first_name, ' ', ut.last_name) AS fullname
    FROM deceased_benefit_applications dba
    LEFT JOIN user_table ut
        ON dba.osca_id = ut.osca_id
    WHERE dba.status = 'approved'
      AND YEAR(dba.created_at) = YEAR(CURDATE())
      AND MONTH(dba.created_at) = MONTH(CURDATE())
    ORDER BY dba.created_at DESC
";

$result = $conn->query($query);

$data = [];

while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

echo json_encode($data);
