<?php
// Public endpoint: families file death-benefit claims without logging in.
// Each document may have several files (pages, front/back of an ID).
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/upload.php';
require_once __DIR__ . '/../../../includes/deceased_docs.php';
header('Content-Type: application/json');

function claim_response($ok, $message)
{
    echo json_encode(['status' => $ok, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    claim_response(false, 'Invalid request.');
}

// Everything over the server's size limit arrives empty
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    claim_response(false, 'The files are too large together. Please use smaller files (for example photos instead of scans) and try again.');
}

$fields = ['osca_id', 'deceased_first_name', 'deceased_last_name', 'dob', 'date_of_death',
           'claimant_first_name', 'claimant_last_name', 'relationship', 'contact', 'address'];
$data = [];
foreach ($fields as $f) {
    $data[$f] = trim($_POST[$f] ?? '');
    if ($data[$f] === '') {
        claim_response(false, 'Please fill in all required fields.');
    }
}

// Same rules as the form
require_once __DIR__ . '/../../../includes/validate.php';
$ruleError = validate_fields($data, [
    'osca_id'             => ['osca',   'OSCA ID',             true],
    'deceased_first_name' => ['name',   'Deceased first name', true],
    'deceased_last_name'  => ['name',   'Deceased last name',  true],
    'claimant_first_name' => ['name',   'Claimant first name', true],
    'claimant_last_name'  => ['name',   'Claimant last name',  true],
    'contact'             => ['mobile', 'Contact number',      true],
    'address'             => ['text',   'Address',             true],
]);
if ($ruleError) {
    claim_response(false, $ruleError);
}

// A member set Inactive (e.g. for unpaid contributions) is no longer covered
require_once __DIR__ . '/../../../includes/standing.php';
if (member_is_inactive($conn, $data['osca_id'])) {
    claim_response(false, 'This member is not eligible for the death benefit (membership inactive). Please contact the association office.');
}

// The table keeps one name column for each person
$data['deceased_name'] = $data['deceased_first_name'] . ' ' . $data['deceased_last_name'];
$data['claimant_name'] = $data['claimant_first_name'] . ' ' . $data['claimant_last_name'];

// Stored paths stay relative to this folder ("uploads/deceased/<name>")
// because the review pages link to ../assets/js/transaction/<path>.
$dir     = __DIR__ . '/uploads/deceased';
$prefix  = 'uploads/deceased/';
$allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'];

$saved = [];      // column => [paths]
$all   = [];      // every file saved, to clean up on failure
try {
    foreach (DECEASED_DOCS as $key => $doc) {
        $files = uploaded_files_list($key);
        if (count($files) > DECEASED_DOCS_MAX_FILES) {
            throw new RuntimeException("{$doc['label']}: up to " . DECEASED_DOCS_MAX_FILES . " files only.");
        }
        $saved[$key] = [];
        foreach ($files as $i => $file) {
            $label = $doc['label'] . (count($files) > 1 ? ' (file ' . ($i + 1) . ')' : '');
            $name  = store_upload($file, $dir, $allowed, $label);
            if ($name !== null) {
                $saved[$key][] = $all[] = $prefix . $name;
            }
        }
        if ($doc['required'] && !$saved[$key]) {
            throw new RuntimeException("{$doc['label']} is required.");
        }
    }
} catch (RuntimeException $ex) {
    // Don't leave half of a rejected submission on disk.
    foreach ($all as $path) {
        @unlink(__DIR__ . '/' . $path);
    }
    claim_response(false, $ex->getMessage());
}

$values = array_map('deceased_doc_value', $saved);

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
    $values['death_certificate'], $values['osca_id_file'], $values['claimant_id'], $values['barangay_clearance']
);

try {
    $stmt->execute();
} catch (mysqli_sql_exception $ex) {
    foreach ($all as $path) {
        @unlink(__DIR__ . '/' . $path);
    }
    error_log('submit_deceased_documents: ' . $ex->getMessage());
    claim_response(false, 'Failed to submit application. Please try again.');
}

$count = count($all);
claim_response(true, "Application submitted with $count document file" . ($count === 1 ? '' : 's') . '. Please wait for approval.');
