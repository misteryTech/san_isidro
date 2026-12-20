<?php
/**
 * Payments: membership fees (membership / monthly / regional) and mortuary
 * contributions (payments table: walk-in + cashless). Receipts, the Payment
 * Records list, and voiding.
 *
 * Works before and after the setup scripts in database/fixes/
 * (2026-11-19_fee_receipts.sql, 2026-11-19_void_payments.sql): optional
 * columns are only used when they exist.
 */

const FEE_TYPES = [
    'membership' => ['table' => 'membership_fees', 'label' => 'Membership Fee',        'status' => 'status',         'ok' => 'paid'],
    'monthly'    => ['table' => 'monthly_dues',    'label' => 'Monthly Dues',          'status' => 'status',         'ok' => 'paid'],
    'regional'   => ['table' => 'regional_fees',   'label' => 'Regional Fee',          'status' => 'status',         'ok' => 'paid'],
    'mortuary'   => ['table' => 'payments',        'label' => 'Mortuary Contribution', 'status' => 'payment_status', 'ok' => 'completed'],
];

// Payment Logs: action => [label, badge colour]
const PAYMENT_ACTIONS = [
    'recorded'  => ['Recorded',  'success'],   // cash taken at the office
    'submitted' => ['Submitted', 'warning'],   // cashless payment sent by the member
    'confirmed' => ['Confirmed', 'primary'],   // cashless payment accepted
    'voided'    => ['Voided',    'danger'],
];

const VOID_ROLES = ['treasurer', 'president'];

/** Column name => SQL type for a table (cached per request). */
function fee_columns(mysqli $conn, $table)
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $cache[$table] = [];
        $r = $conn->query("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "`");
        while ($c = $r->fetch_assoc()) {
            $cache[$table][$c['Field']] = strtolower($c['Type']);
        }
    }
    return $cache[$table];
}

/** "Name (Role)" of the logged-in user, for recorded_by / voided_by. */
function fee_recorder()
{
    return trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')) . ' (' . ucfirst($_SESSION['position'] ?? '') . ')';
}

/** Has the void setup script been run for this table? */
function void_ready(mysqli $conn, $type)
{
    return isset(FEE_TYPES[$type]) && isset(fee_columns($conn, FEE_TYPES[$type]['table'])['void_reason']);
}

/**
 * One payment as a plain array (same shape for every type), or null.
 */
function payment_record(mysqli $conn, $type, $id)
{
    if (!isset(FEE_TYPES[$type])) {
        return null;
    }
    $table = FEE_TYPES[$type]['table'];
    if ($type === 'mortuary') {
        $sql = "SELECT f.*, d.deceased_name FROM payments f
                LEFT JOIN deceased_benefit_applications d ON d.id = f.deceased_benefit_id
                WHERE f.id = ? LIMIT 1";
    } else {
        $sql = "SELECT f.* FROM `$table` f WHERE f.id = ? LIMIT 1";
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    return $f ? payment_normalize($type, $f) : null;
}

/** Turn a row from any payment table into the common shape. */
function payment_normalize($type, array $f)
{
    $status = strtolower((string) ($f[FEE_TYPES[$type]['status']] ?? ''));

    if ($type === 'monthly') {
        $period = empty($f['month']) ? '' : (preg_match('/^\d{4}$/', (string) $f['month'])
            ? 'Year ' . $f['month']                               // old YEAR column
            : date('F Y', strtotime($f['month'])));
    } elseif ($type === 'regional') {
        $period = trim((string) ($f['region'] ?? ''));
    } elseif ($type === 'mortuary') {
        $period = trim((string) ($f['deceased_name'] ?? ''));
        $period = $period !== '' ? 'for ' . $period : '';
    } else {
        $period = '';
    }

    $date = $f['paid_at'] ?? $f['payment_date'] ?? $f['due_date'] ?? null;
    $online = ($f['transaction_type'] ?? '') === 'online';   // sent by the member, confirmed later
    $hasTime = isset($f['paid_at']) || isset($f['payment_date']);

    return [
        'type'        => $type,
        'id'          => (int) $f['id'],
        'fee'         => FEE_TYPES[$type]['label'],
        'period'      => $period,
        'method'      => $type === 'mortuary' ? (['walkin' => 'Walk-in', 'cashless' => 'Cashless'][strtolower((string) ($f['payment_method'] ?? ''))] ?? ucfirst((string) ($f['payment_method'] ?? ''))) : 'Cash',
        'receipt_no'  => (string) ($f['receipt_no'] ?? ($f['reference_no'] ?? '')),
        'reference_no'=> (string) ($f['reference_no'] ?? ''),
        'amount_raw'  => (float) $f['amount'],
        'amount'      => number_format((float) $f['amount'], 2),
        'status_raw'  => $status,
        'status'      => ucfirst($status ?: 'paid'),
        'date_raw'    => $date,
        'paid_at'     => $date ? date($hasTime ? 'F j, Y g:i A' : 'F j, Y', strtotime($date)) : '',
        'osca_id'     => (string) $f['osca_id'],
        // who received the money; for cashless that is whoever confirmed it
        'recorded_by' => (string) ($online ? ($f['confirmed_by'] ?? '') : ($f['recorded_by'] ?? ($f['transact_by'] ?? ''))),
        'online'      => $online,
        'submitted_by'=> $online ? (string) ($f['transact_by'] ?? '') : '',
        'confirmed_raw' => (string) ($f['confirmed_at'] ?? ''),
        'voided_raw'  => (string) ($f['voided_at'] ?? ''),
        'released'    => !empty($f['payment_released']),
        'benefit_id'  => (int) ($f['deceased_benefit_id'] ?? 0),   // mortuary: which deceased member it is for
        'voided'      => $status === 'voided',
        'voided_at'   => !empty($f['voided_at']) ? date('F j, Y g:i A', strtotime($f['voided_at'])) : '',
        'voided_by'   => (string) ($f['voided_by'] ?? ''),
        'void_reason' => (string) ($f['void_reason'] ?? ''),
    ];
}

/** Add member name + chapter to records (one query for all of them). */
function payment_add_members(mysqli $conn, array $records)
{
    $ids = array_values(array_unique(array_column($records, 'osca_id')));
    $people = [];
    foreach (array_chunk($ids, 500) as $chunk) {
        $stmt = $conn->prepare("SELECT osca_id, first_name, middle_name, last_name, chapter FROM user_table
                                WHERE osca_id IN (" . implode(',', array_fill(0, count($chunk), '?')) . ")");
        $stmt->bind_param(str_repeat('s', count($chunk)), ...$chunk);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $u) {
            $people[$u['osca_id']] = $u;
        }
    }
    foreach ($records as &$r) {
        $u = $people[$r['osca_id']] ?? null;
        $r['member']  = $u ? trim(preg_replace('/\s+/', ' ', $u['first_name'] . ' ' . $u['middle_name'] . ' ' . $u['last_name'])) : '';
        $r['chapter'] = (string) ($u['chapter'] ?? '');
    }
    return $records;
}

/** Can the logged-in user void this payment? Returns [bool, reason-if-not]. */
function payment_can_void(mysqli $conn, array $r)
{
    if (!in_array(current_role(), VOID_ROLES, true)) return [false, 'Only the treasurer or president can void payments.'];
    if (!void_ready($conn, $r['type']))              return [false, 'Voiding is not set up yet. Run database/fixes/2026-11-19_void_payments.sql in phpMyAdmin once.'];
    if ($r['voided'])                                return [false, 'This payment is already voided.'];
    if ($r['released'])                              return [false, 'This contribution was already released in a disbursement and cannot be voided.'];
    return [true, ''];
}

/** Receipt data for receipt_data.php (record + member + void permission). */
function fee_receipt(mysqli $conn, $type, $id)
{
    $r = payment_record($conn, $type, $id);
    if (!$r) {
        return null;
    }
    $r = payment_add_members($conn, [$r])[0];
    [$r['can_void'], $r['void_block']] = payment_can_void($conn, $r);
    return $r;
}

/**
 * Every payment of every type (newest first) for the Payment Records page.
 * $type: '' or a FEE_TYPES key. $status: '' | 'active' | 'voided'.
 */
function payment_records(mysqli $conn, $type = '', $status = '')
{
    $all = [];
    foreach (FEE_TYPES as $t => $cfg) {
        if ($type !== '' && $type !== $t) continue;
        $sql = $t === 'mortuary'
            ? "SELECT f.*, d.deceased_name FROM payments f LEFT JOIN deceased_benefit_applications d ON d.id = f.deceased_benefit_id"
            : "SELECT f.* FROM `{$cfg['table']}` f";
        foreach ($conn->query($sql)->fetch_all(MYSQLI_ASSOC) as $row) {
            $rec = payment_normalize($t, $row);
            if ($status === 'voided' && !$rec['voided']) continue;
            if ($status === 'active' && $rec['voided']) continue;
            $all[] = $rec;
        }
    }
    usort($all, fn($a, $b) => strcmp((string) $b['date_raw'], (string) $a['date_raw']) ?: $b['id'] <=> $a['id']);
    return payment_add_members($conn, $all);
}

/**
 * Payment Logs: one entry per action on every payment, newest first. Built from
 * the who/when columns of the payments themselves, so it can't disagree with them.
 * $action: '' or a PAYMENT_ACTIONS key. log_side says who acted: 'member' or 'staff'. $from / $to: '' or YYYY-MM-DD (inclusive).
 */
function payment_logs(mysqli $conn, $type = '', $action = '', $from = '', $to = '')
{
    $logs = [];
    foreach (payment_records($conn, $type) as $r) {
        $events = [];
        if ($r['online']) {
            // Older cashless payments were saved as 'System'; only the member can submit them
            $by = in_array($r['submitted_by'], ['', 'System'], true) ? trim($r['member'] . ' (Member)') : $r['submitted_by'];
            $events[] = ['submitted', $r['date_raw'], $by];
        } else {
            $events[] = ['recorded', $r['date_raw'], $r['recorded_by']];
        }
        if ($r['confirmed_raw'] !== '') $events[] = ['confirmed', $r['confirmed_raw'], $r['recorded_by']];
        if ($r['voided_raw'] !== '')    $events[] = ['voided', $r['voided_raw'], $r['voided_by']];

        foreach ($events as $step => [$what, $at, $by]) {
            $day = substr((string) $at, 0, 10);
            if (($action !== '' && $action !== $what) || ($from !== '' && $day < $from) || ($to !== '' && $day > $to)) continue;
            $logs[] = $r + [
                'log_action' => $what,
                'log_label'  => PAYMENT_ACTIONS[$what][0],
                'log_side'   => $what === 'submitted' ? 'member' : 'staff', // only members submit; the office does the rest
                'log_by'     => $by,
                'log_raw'    => (string) $at,
                'log_step'   => $step,
                'log_at'     => $at ? date(strlen($at) > 10 ? 'F j, Y g:i A' : 'F j, Y', strtotime($at)) : '',
            ];
        }
    }
    usort($logs, fn($a, $b) => strcmp($b['log_raw'], $a['log_raw']) ?: $b['log_step'] <=> $a['log_step'] ?: $b['id'] <=> $a['id']);
    return $logs;
}

/**
 * All payments of ONE member (every type), newest first. Includes voided ones
 * (check $r['voided']); the caller decides whether to show or count them.
 */
function payment_records_for(mysqli $conn, $osca_id)
{
    $all = [];
    foreach (FEE_TYPES as $t => $cfg) {
        $sql = $t === 'mortuary'
            ? "SELECT f.*, d.deceased_name FROM payments f LEFT JOIN deceased_benefit_applications d ON d.id = f.deceased_benefit_id WHERE f.osca_id = ?"
            : "SELECT f.* FROM `{$cfg['table']}` f WHERE f.osca_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $osca_id);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $all[] = payment_normalize($t, $row);
        }
    }
    usort($all, fn($a, $b) => strcmp((string) $b['date_raw'], (string) $a['date_raw']) ?: $b['id'] <=> $a['id']);
    return $all;
}

/**
 * Void a payment. Returns [ok, message]. Never deletes anything.
 */
function payment_void(mysqli $conn, $type, $id, $reason)
{
    $r = payment_record($conn, $type, $id);
    if (!$r) {
        return [false, 'Payment not found.'];
    }
    [$ok, $why] = payment_can_void($conn, $r);
    if (!$ok) {
        return [false, $why];
    }
    $cfg = FEE_TYPES[$type];
    $by  = fee_recorder();
    $stmt = $conn->prepare("UPDATE `{$cfg['table']}`
        SET `{$cfg['status']}` = 'voided', voided_at = NOW(), voided_by = ?, void_reason = ?
        WHERE id = ? AND (`{$cfg['status']}` IS NULL OR `{$cfg['status']}` <> 'voided')"
        . ($type === 'mortuary' ? " AND (payment_released IS NULL OR payment_released = 0)" : ""));
    $stmt->bind_param("ssi", $by, $reason, $id);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        return [false, 'This payment was changed by someone else. Refresh the page.'];
    }
    return [true, 'Payment voided.'];
}
