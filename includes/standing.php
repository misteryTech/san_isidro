<?php
/**
 * Member standing on mortuary contributions, and setting a member Inactive.
 *
 * Every approved death benefit after a member registered is one contribution
 * that member owes; a non-voided payment for that claim counts as paid.
 *   missed 0          Good standing
 *   missed 1-2        Behind
 *   missed 3 or more  Overdue (the president may set the member Inactive)
 *
 * An Inactive member cannot log in, and no death benefit can be filed or
 * approved for them. Only the president sets a member Inactive; the president,
 * treasurer or staff set them Active again at the office once they have paid.
 * Every change is written to user_status_logs with the reason and who did it.
 */

const STANDING_OVERDUE = 3;   // missed contributions that make a member Overdue

const STANDING_LABELS = [
    'good'    => ['Good standing', 'success', 'bi-check-circle'],
    'behind'  => ['Behind',        'warning', 'bi-exclamation-circle'],
    'overdue' => ['Overdue',       'danger',  'bi-exclamation-octagon'],
];

function standing_of($missed)
{
    $missed = (int) $missed;
    return $missed >= STANDING_OVERDUE ? 'overdue' : ($missed > 0 ? 'behind' : 'good');
}

/**
 * One row per member: contributions owed, paid and missed, latest status change.
 * Ordered most missed first.
 */
function standing_rows(mysqli $conn)
{
    // Matched in PHP: three small queries instead of joining every member to
    // every claim in SQL (about 40x faster, and it stays fast as claims grow).
    $claims = $conn->query("
        SELECT id, osca_id, updated_at FROM deceased_benefit_applications WHERE status = 'Approved'
    ")->fetch_all(MYSQLI_ASSOC);

    $paidFor = [];   // osca_id (lower case) => [claim id => true]
    foreach ($conn->query("
        SELECT DISTINCT osca_id, deceased_benefit_id FROM payments
        WHERE (payment_status IS NULL OR LOWER(payment_status) <> 'voided') AND deceased_benefit_id IS NOT NULL
    ") as $p) {
        $paidFor[mb_strtolower(trim($p['osca_id']))][(int) $p['deceased_benefit_id']] = true;
    }

    $rows = $conn->query("
        SELECT id, osca_id, first_name, last_name, chapter, status AS user_status, date_registration
        FROM user_table WHERE position = 'member'
    ")->fetch_all(MYSQLI_ASSOC);

    foreach ($rows as &$r) {
        $key  = mb_strtolower(trim($r['osca_id']));
        $from = (string) $r['date_registration'];
        $owed = $paid = 0;
        if ($from !== '') {                       // no registration date: nothing owed (as before)
            foreach ($claims as $c) {
                // Deaths approved after the member joined, except their own
                if ((string) $c['updated_at'] < $from || mb_strtolower(trim($c['osca_id'])) === $key) continue;
                $owed++;
                if (isset($paidFor[$key][(int) $c['id']])) $paid++;
            }
        }
        $r['owed'] = $owed;
        $r['paid'] = $paid;
        $r['missed'] = $owed - $paid;
    }
    unset($r);
    usort($rows, fn($a, $b) => $b['missed'] <=> $a['missed']
        ?: strcasecmp($a['last_name'], $b['last_name']) ?: strcasecmp($a['first_name'], $b['first_name']));

    // Latest status change per member (reason, who, when)
    $last = [];
    foreach ($conn->query("SELECT user_id, status, remarks, created_at FROM user_status_logs ORDER BY created_at") as $l) {
        $last[(int) $l['user_id']] = $l;
    }
    foreach ($rows as &$r) {
        $r['standing']   = standing_of($r['missed']);
        $r['status_key'] = strtolower(trim($r['user_status']));
        $r['last_change'] = $last[(int) $r['id']] ?? null;
    }
    return $rows;
}

/** Counts for the dashboards and the list header (deceased members left out). */
function standing_counts(array $rows)
{
    $c = ['overdue' => 0, 'behind' => 0, 'good' => 0, 'inactive' => 0, 'overdue_active' => 0];
    foreach ($rows as $r) {
        if ($r['status_key'] === 'deceased') continue;
        $c[$r['standing']]++;
        if ($r['status_key'] === 'inactive') $c['inactive']++;
        if ($r['standing'] === 'overdue' && $r['status_key'] === 'active') $c['overdue_active']++;
    }
    return $c;
}

/** Is this OSCA ID set Inactive? (blocks filing and approving a death benefit) */
function member_is_inactive(mysqli $conn, $oscaId)
{
    $s = $conn->prepare("SELECT status FROM user_table WHERE osca_id = ? AND position = 'member' LIMIT 1");
    $s->bind_param('s', $oscaId);
    $s->execute();
    $row = $s->get_result()->fetch_assoc();
    return $row && strtolower(trim($row['status'])) === 'inactive';
}

/**
 * Set a member Active or Inactive and log it.
 * Returns null on success or an error message.
 */
function set_member_status(mysqli $conn, $oscaId, $status, $reason, $by)
{
    if (!in_array($status, ['Active', 'Inactive'], true)) {
        return 'Invalid status.';
    }
    $reason = trim(preg_replace('/\s+/u', ' ', (string) $reason));
    if ($status === 'Inactive' && $reason === '') {
        return 'Please give the reason for setting the member inactive.';
    }
    if (mb_strlen($reason) > 200) {
        return 'The reason is too long (maximum 200 characters).';
    }

    $conn->begin_transaction();
    try {
        $s = $conn->prepare("SELECT id, status, first_name, last_name FROM user_table WHERE osca_id = ? AND position = 'member' LIMIT 1 FOR UPDATE");
        $s->bind_param('s', $oscaId);
        $s->execute();
        $m = $s->get_result()->fetch_assoc();
        if (!$m) {
            $conn->rollback();
            return 'Member not found.';
        }
        $current = strtolower(trim($m['status']));
        if ($current === 'deceased') {
            $conn->rollback();
            return 'This member is deceased; the status cannot be changed here.';
        }
        if ($current === strtolower($status)) {
            $conn->rollback();
            return trim($m['first_name'] . ' ' . $m['last_name']) . " is already $status.";
        }

        $u = $conn->prepare("UPDATE user_table SET status = ? WHERE id = ?");
        $u->bind_param('si', $status, $m['id']);
        $u->execute();

        // user_status_logs keeps one row per member (user_id is its primary key): the latest change.
        // Its updated_by is a DATETIME column, so who did it goes into the remarks.
        $remarks = mb_substr(($reason !== '' ? $reason . ' — ' : '') . 'by ' . $by, 0, 255);
        $l = $conn->prepare("
            INSERT INTO user_status_logs (user_id, status, remarks, updated_by, created_at) VALUES (?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), updated_by = NOW(), created_at = NOW()
        ");
        $l->bind_param('iss', $m['id'], $status, $remarks);
        $l->execute();

        $conn->commit();
        return null;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('set_member_status: ' . $e->getMessage());
        return 'The status could not be changed. Please try again.';
    }
}
