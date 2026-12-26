<?php
/**
 * Claim Logs: every step of a death benefit claim, with when and who.
 *
 *   submitted          the claimant files the application (assistance_page.php)
 *   approved/rejected  the president decides on the application
 *   release_requested  the treasurer asks to release the money
 *   release_approved   the president approves the release
 *   release_declined   the president declines it, with a reason (the treasurer may ask again)
 *   released           the treasurer hands over the money, recording who received it
 *                      (the filed claimant, or someone else with an authorization letter)
 *
 * Built from the who/when columns of the claim tables themselves
 * (deceased_benefit_applications, payment_release_requests, disbursements).
 */

require_once dirname(__DIR__) . '/config.php'; // ASSETS_URL for proof links

// action => [label, badge colour]
const CLAIM_ACTIONS = [
    'submitted'         => ['Submitted',         'warning'],
    'approved'          => ['Claim Approved',    'success'],
    'rejected'          => ['Claim Rejected',    'danger'],
    'release_requested' => ['Release Requested', 'info'],
    'release_approved'  => ['Release Approved',  'primary'],
    'release_declined'  => ['Release Declined',  'danger'],
    'released'          => ['Money Released',    'success'],
];

// Relationship choices, the same as on the application form (assistance_page.php)
const CLAIM_RELATIONSHIPS = ['Spouse', 'Child', 'Sibling', 'Relative'];

// Valid IDs accepted when someone receives the money
const CLAIM_ID_TYPES = [
    'Senior Citizen / OSCA ID', 'PhilSys National ID', "Driver's License", 'Passport', 'UMID / SSS ID',
    'PhilHealth ID', "Voter's ID", 'Postal ID', 'PRC ID', 'Barangay ID', 'Other',
];

// Proof files kept with a release: key => label
const CLAIM_PROOF_FILES = [
    'authorization' => 'Authorization letter',
    'photo'         => 'Photo of receiver / signed receipt',
];

function claim_proof_dir()
{
    return dirname(__DIR__) . '/assets/uploads/claims';
}

/** Has the receiver setup script (2026-12-26_claim_receiver.sql) been run? */
function claim_receiver_ready(mysqli $conn)
{
    static $ready = null;
    if ($ready === null) {
        $ready = $conn->query("SHOW COLUMNS FROM disbursements LIKE 'claimed_as_filed'")->num_rows > 0;
    }
    return $ready;
}

/** ['authorization' => 'file.pdf', 'photo' => 'file.jpg'] from the claim_proof column. */
function claim_proof_files($value)
{
    $list = json_decode((string) $value, true);
    return is_array($list) ? array_filter($list, fn($f, $k) => isset(CLAIM_PROOF_FILES[$k]) && is_string($f) && basename($f) === $f, ARRAY_FILTER_USE_BOTH) : [];
}

/** Same person? Compares names ignoring case, extra spaces and periods. */
function claim_same_name($a, $b)
{
    $n = fn($s) => preg_replace('/\s+/u', ' ', trim(mb_strtolower(str_replace('.', '', (string) $s))));
    return $n($a) !== '' && $n($a) === $n($b);
}

/** "Juan Dela Cruz (Son) · Driver's License N01-23" for logs and lists. */
function claim_receiver_text(array $d)
{
    if (empty($d['claimed_by_name'])) {
        return '';
    }
    $text = $d['claimed_by_name'];
    if (!empty($d['claimed_by_relationship'])) $text .= ' (' . $d['claimed_by_relationship'] . ')';
    if (!empty($d['claimed_by_id_type']))      $text .= ' · ' . $d['claimed_by_id_type'] . ' ' . ($d['claimed_by_id_no'] ?? '');
    return trim($text);
}

/** Has the decline setup script (2026-12-21_decline_release.sql) been run? */
function decline_ready(mysqli $conn)
{
    return $conn->query("SHOW COLUMNS FROM payment_release_requests LIKE 'decline_reason'")->num_rows > 0;
}

/**
 * One entry per step, newest first. $action: '' or a CLAIM_ACTIONS key.
 * $from / $to: '' or YYYY-MM-DD (inclusive).
 */
function claim_logs(mysqli $conn, $action = '', $from = '', $to = '')
{
    $claims = [];
    foreach ($conn->query("SELECT id, osca_id, deceased_name, claimant_name, relationship, status, created_at, updated_at, updated_by, remarks
                           FROM deceased_benefit_applications ORDER BY id") as $c) {
        $claims[(int) $c['id']] = $c;
    }
    $requests      = $conn->query("SELECT * FROM payment_release_requests ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $disbursements = $conn->query("SELECT * FROM disbursements ORDER BY id")->fetch_all(MYSQLI_ASSOC);

    // Names of the accounts saved as ids
    $names = [];
    foreach ($conn->query("SELECT id, first_name, last_name, position FROM user_table WHERE position <> 'member'") as $u) {
        $names[(int) $u['id']] = trim($u['first_name'] . ' ' . $u['last_name']) . ' (' . ucfirst($u['position']) . ')';
    }
    $who = function ($v) use ($names) {
        $v = trim((string) $v);
        return ctype_digit($v) ? ($names[(int) $v] ?? 'Account #' . $v) : ucfirst($v);   // older rows hold only the role
    };

    // A release request names only the OSCA ID: find its claim through the
    // disbursement, or else the approved claim for that OSCA ID.
    $claimOfRequest = [];
    foreach ($disbursements as $d) $claimOfRequest[(int) $d['prr_id']] = (int) $d['dba_id'];
    $approvedClaim = [];
    foreach ($claims as $id => $c) if ($c['status'] === 'Approved') $approvedClaim[$c['osca_id']] = $id;

    $logs = [];
    $add = function ($step, $what, $at, $by, $claimId, $oscaId, $amount = null, $note = '', array $receiver = []) use (&$logs, $claims, $action, $from, $to) {
        if (!$at) return;
        $day = substr($at, 0, 10);
        if (($action !== '' && $action !== $what) || ($from !== '' && $day < $from) || ($to !== '' && $day > $to)) return;
        $c = $claims[$claimId] ?? [];
        $logs[] = [
            'claim_no'   => $claimId ?: '',
            'osca_id'    => $oscaId,
            'deceased'   => $c['deceased_name'] ?? '',
            'claimant'   => $c['claimant_name'] ?? '',
            'relationship' => $c['relationship'] ?? '',
            'amount'     => $amount === null ? '' : number_format((float) $amount, 2),
            'note'       => trim((string) $note),
            'log_action' => $what,
            'log_label'  => CLAIM_ACTIONS[$what][0],
            'log_side'   => $what === 'submitted' ? 'claimant' : 'staff',   // claimants only submit; the office does the rest
            'log_by'     => $by,
            'log_raw'    => $at,
            'log_step'   => $step,
            'log_at'     => date('F j, Y g:i A', strtotime($at)),
            // Released only: who took the money, and whether it was the filed claimant
            'received_by' => $receiver ? claim_receiver_text($receiver) : '',
            'as_filed'    => isset($receiver['claimed_as_filed']) ? (int) $receiver['claimed_as_filed'] : null,
            'proof'       => $receiver ? claim_proof_files($receiver['claim_proof'] ?? '') : [],
        ];
    };

    foreach ($claims as $id => $c) {
        $add(0, 'submitted', $c['created_at'], $c['claimant_name'] . ' (' . $c['relationship'] . ')', $id, $c['osca_id']);
        if ($c['status'] !== 'Pending') {
            $add(1, $c['status'] === 'Approved' ? 'approved' : 'rejected', $c['updated_at'], $who($c['updated_by']), $id, $c['osca_id'], null, $c['remarks']);
        }
    }
    foreach ($requests as $r) {
        $claimId = $claimOfRequest[(int) $r['id']] ?? ($approvedClaim[$r['osca_id']] ?? 0);
        $add(2, 'release_requested', $r['requested_at'], $who($r['requested_by']), $claimId, $r['osca_id'], $r['release_amount'], $r['released_method']);
        if ($r['status'] === 'Declined') {
            $add(3, 'release_declined', $r['declined_at'] ?? null, $who($r['declined_by'] ?? ''), $claimId, $r['osca_id'], $r['release_amount'], $r['decline_reason'] ?? '');
        }
    }
    foreach ($disbursements as $d) {
        $add(3, 'release_approved', $d['created_at'], $who($d['approved_by']), (int) $d['dba_id'], $d['osca_id'], $d['amount']);
        if ((int) $d['released'] === 1) {
            $add(4, 'released', $d['released_date'], $who($d['released_by']), (int) $d['dba_id'], $d['osca_id'], $d['amount'], $d['claim_note'] ?? '', $d);
        }
    }

    usort($logs, fn($a, $b) => strcmp($b['log_raw'], $a['log_raw']) ?: $b['log_step'] <=> $a['log_step'] ?: (int) $b['claim_no'] <=> (int) $a['claim_no']);
    return $logs;
}
