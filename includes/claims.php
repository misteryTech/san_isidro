<?php
/**
 * Claim Logs: every step of a death benefit claim, with when and who.
 *
 *   submitted          the claimant files the application (assistance_page.php)
 *   approved/rejected  the president decides on the application
 *   release_requested  the treasurer asks to release the money
 *   release_approved   the president approves the release
 *   release_declined   the president declines it, with a reason (the treasurer may ask again)
 *   released           the treasurer hands over the money
 *
 * Built from the who/when columns of the claim tables themselves
 * (deceased_benefit_applications, payment_release_requests, disbursements).
 */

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
    $add = function ($step, $what, $at, $by, $claimId, $oscaId, $amount = null, $note = '') use (&$logs, $claims, $action, $from, $to) {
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
            $add(4, 'released', $d['released_date'], $who($d['released_by']), (int) $d['dba_id'], $d['osca_id'], $d['amount']);
        }
    }

    usort($logs, fn($a, $b) => strcmp($b['log_raw'], $a['log_raw']) ?: $b['log_step'] <=> $a['log_step'] ?: (int) $b['claim_no'] <=> (int) $a['claim_no']);
    return $logs;
}
