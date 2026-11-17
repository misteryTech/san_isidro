<?php
// Public endpoint: families file death-benefit claims without logging in.
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/upload.php';
header('Content-Type: application/json');

function claim_response($ok, $message)
{
    echo json_encode(['status' => $ok, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    claim_response(false, 'Invalid request.');
}

$fields = ['osca_id', 'deceased_name', 'dob', 'date_of_death', 'claimant_name', 'relationship', 'contact', 'address'];
$data = [];
foreach ($fields as $f) {
    $data[$f] = trim($_POST[$f] ?? '');
    if ($data[$f] === '') {
        claim_response(false, 'Please fill in all required fields.');
    }
}

// Stored paths stay relative to this folder ("uploads/deceased/<name>")
// because the review pages link to ../assets/js/transaction/<path>.
$dir     = __DIR__ . '/uploads/deceased';
$prefix  = 'uploads/deceased/';
$allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'];
$docs = [
    'death_certificate'  => ['Death certificate', true],
    'osca_id_file'       => ['OSCA ID', true],
    'claimant_id'        => ['Claimant valid ID', true],
    'barangay_clearance' => ['Barangay clearance', false],
];

$saved = [];
try {
    foreach ($docs as $key => [$label, $required]) {
        $name = store_upload($_FILES[$key] ?? null, $dir, $allowed, $label);
        if ($name === null && $required) {
            throw new RuntimeException("$label is required.");
        }
        $saved[$key] = $name === null ? null : $prefix . $name;
    }
} catch (RuntimeException $ex) {
    // Don't leave half of a rejected submission on disk.
    foreach ($saved as $path) {
        if ($path) @unlink(__DIR__ . '/' . $path);
    }
    claim_response(false, $ex->getMessage());
}

$stmt = $conn->prepare("
    INSERT INTO deceased_benefit_applications
    (osca_id, deceased_name, dob, date_of_death,
     claimant_name, relationship, contact, address,
     death_certificate, osca_id_file, claimant_id, barangay_clearance)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
");
$stmt->bind_param(
    "ssssssssssss",
    $data['osca_id'], $data['deceased_name'], $data['dob'], $data['date_of_death'],
    $data['claimant_name'], $data['relationship'], $data['contact'], $data['address'],
    $saved['death_certificate'], $saved['osca_id_file'], $saved['claimant_id'], $saved['barangay_clearance']
);

if ($stmt->execute()) {
    claim_response(true, 'Application submitted successfully. Please wait for approval.');
}
claim_response(false, 'Failed to submit application.');
