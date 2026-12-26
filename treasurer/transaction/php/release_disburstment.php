<?php
/**
 * Treasurer: hand over an approved death benefit and record who received it.
 *   POST disbursement_id
 *        claimed_as = filed | other
 *        id_type, id_no                          (always)
 *        other: first_name, last_name, relationship, contact, authorization (file, required)
 *        photo (file, optional), claim_note (optional)
 * Receiver details are saved once database/fixes/2026-12-26_claim_receiver.sql
 * has been run; before that the money is released without them.
 */
require_once __DIR__ . '/../../../includes/auth.php';
require_role_api('treasurer');
require_once __DIR__ . '/../../../database/connection.php';
require_once __DIR__ . '/../../../includes/fees.php';
require_once __DIR__ . '/../../../includes/claims.php';
require_once __DIR__ . '/../../../includes/validate.php';
require_once __DIR__ . '/../../../includes/upload.php';

function release_back($error = null, $success = null)
{
    if ($error)   $_SESSION['error']   = $error;
    if ($success) $_SESSION['success'] = $success;
    header('Location: ../../confirm_payment.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    release_back('Invalid request.');
}
// Files bigger than post_max_size empty $_POST entirely
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    release_back('The attached files are too large (maximum 5 MB each).');
}

$disbursement_id = (int) ($_POST['disbursement_id'] ?? 0);
$released_by     = fee_recorder(); // "Name (Treasurer)", for the claim logs

$stmt = $conn->prepare("
    SELECT d.id, d.released, dba.claimant_name, dba.relationship, dba.contact
    FROM disbursements d
    LEFT JOIN deceased_benefit_applications dba ON dba.id = d.dba_id
    WHERE d.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $disbursement_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row) {
    release_back('Disbursement not found.');
}
if ((int) $row['released'] === 1) {
    release_back('Disbursement already released.');
}

/* ---------- Before the setup script: release without receiver details ---------- */
if (!claim_receiver_ready($conn)) {
    $upd = $conn->prepare("
        UPDATE disbursements SET released = 1, released_by = ?, released_date = NOW()
        WHERE id = ? AND (released IS NULL OR released = 0)
    ");
    $upd->bind_param("si", $released_by, $disbursement_id);
    $upd->execute();
    $upd->affected_rows === 1 ? release_back(null, 'Disbursement successfully released.') : release_back('Failed to release disbursement.');
}

/* ---------- Who is receiving the money ---------- */
$in = array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST);
$asFiled = ($in['claimed_as'] ?? '') === 'filed';
if (!$asFiled && ($in['claimed_as'] ?? '') !== 'other') {
    release_back('Choose who is receiving the money.');
}
if ($asFiled && trim((string) $row['claimant_name']) === '') {
    release_back('This claim has no filed claimant on record. Choose "Someone else" and enter the receiver.');
}

if ($asFiled) {
    $name         = trim($row['claimant_name']);
    $relationship = $row['relationship'];
    $contact      = $row['contact'];
} else {
    $error = validate_fields($in, [
        'first_name' => ['name',   'Receiver first name', true],
        'last_name'  => ['name',   'Receiver last name',  true],
        'contact'    => ['mobile', 'Receiver mobile number', false],
    ]);
    if ($error) release_back($error);
    if (!in_array($in['relationship'] ?? '', CLAIM_RELATIONSHIPS, true)) {
        release_back("Choose the receiver's relationship to the deceased.");
    }
    $name         = $in['first_name'] . ' ' . $in['last_name'];
    $relationship = $in['relationship'];
    $contact      = $in['contact'] !== '' ? $in['contact'] : null;
    // Typed the filed claimant's own name: that's the filed claimant after all
    if (claim_same_name($name, $row['claimant_name'])) {
        $asFiled = true;
    }
}

$idType = $in['id_type'] ?? '';
if (!in_array($idType, CLAIM_ID_TYPES, true)) {
    release_back("Choose the type of ID the receiver presented.");
}
$error = validate_fields($in, ['id_no' => ['osca', 'ID number', true]]);
if ($error) release_back($error);
$idNo = $in['id_no'];

$note = $in['claim_note'] ?? '';
if (mb_strlen($note) > 255) {
    release_back('Remarks are too long (maximum 255 characters).');
}
$error = validate_fields(['n' => $note], ['n' => ['text', 'Remarks', false]]);
if ($error) release_back($error);

/* ---------- Proof files ---------- */
$saved = [];
$cleanup = function () use (&$saved) {
    foreach ($saved as $f) @unlink(claim_proof_dir() . '/' . $f);
};
try {
    foreach (CLAIM_PROOF_FILES as $key => $label) {
        $f = store_upload($_FILES[$key] ?? null, claim_proof_dir(), ['jpg', 'jpeg', 'png', 'webp', 'pdf'], $label);
        if ($f !== null) $saved[$key] = $f;
    }
} catch (RuntimeException $e) {
    $cleanup();
    release_back($e->getMessage());
}
if (!$asFiled && empty($saved['authorization'])) {
    $cleanup();
    release_back('Someone other than the filed claimant is receiving the money: attach the authorization letter.');
}

/* ---------- Release ---------- */
$proof   = $saved ? json_encode($saved) : null;
$filed   = $asFiled ? 1 : 0;
$noteVal = $note !== '' ? $note : null;
$upd = $conn->prepare("
    UPDATE disbursements
    SET released = 1, released_by = ?, released_date = NOW(),
        claimed_by_name = ?, claimed_by_relationship = ?, claimed_by_contact = ?,
        claimed_by_id_type = ?, claimed_by_id_no = ?, claimed_as_filed = ?, claim_proof = ?, claim_note = ?
    WHERE id = ? AND (released IS NULL OR released = 0)
");
$upd->bind_param("ssssssissi", $released_by, $name, $relationship, $contact, $idType, $idNo, $filed, $proof, $noteVal, $disbursement_id);

// New disbursements have released = NULL. The check also stops two clicks at the same moment both releasing.
if ($upd->execute() && $upd->affected_rows === 1) {
    release_back(null, "Released to $name" . ($asFiled ? ' (the filed claimant).' : ' — not the filed claimant; authorization letter saved.'));
}
$cleanup();
release_back('Failed to release disbursement.');
