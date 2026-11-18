<?php
/**
 * Membership fee records (membership / monthly / regional) and receipts.
 * Works both before and after database/fixes/2026-11-19_fee_receipts.sql
 * (which adds paid_at / recorded_by and makes monthly_dues.month a DATE).
 */

const FEE_TYPES = [
    'membership' => ['table' => 'membership_fees', 'label' => 'Membership Fee'],
    'monthly'    => ['table' => 'monthly_dues',    'label' => 'Monthly Dues'],
    'regional'   => ['table' => 'regional_fees',   'label' => 'Regional Fee'],
];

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

/** "Name (Role)" of the logged-in user, for recorded_by. */
function fee_recorder()
{
    return trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')) . ' (' . ucfirst($_SESSION['position'] ?? '') . ')';
}

/**
 * Everything a receipt shows, or null if not found.
 * $type is a FEE_TYPES key, $id the row id.
 */
function fee_receipt(mysqli $conn, $type, $id)
{
    if (!isset(FEE_TYPES[$type])) {
        return null;
    }
    $table = FEE_TYPES[$type]['table'];
    $stmt = $conn->prepare("SELECT f.*, u.first_name, u.middle_name, u.last_name, u.chapter
                            FROM `$table` f
                            LEFT JOIN user_table u ON u.osca_id = f.osca_id COLLATE utf8mb4_unicode_ci
                            WHERE f.id = ? LIMIT 1");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    if (!$f) {
        return null;
    }

    // What the payment covers
    $period = '';
    if ($type === 'monthly' && !empty($f['month'])) {
        $period = preg_match('/^\d{4}$/', (string) $f['month'])
            ? 'Year ' . $f['month']                                  // old YEAR column
            : date('F Y', strtotime($f['month']));
    } elseif ($type === 'regional') {
        $period = trim((string) ($f['region'] ?? ''));
    }

    $paid = $f['paid_at'] ?? ($f['due_date'] ?? null);

    return [
        'type'        => $type,
        'id'          => (int) $f['id'],
        'fee'         => FEE_TYPES[$type]['label'],
        'period'      => $period,
        'receipt_no'  => (string) ($f['receipt_no'] ?? ''),
        'amount'      => number_format((float) $f['amount'], 2),
        'status'      => ucfirst((string) ($f['status'] ?? 'paid')),
        'paid_at'     => $paid ? date(isset($f['paid_at']) ? 'F j, Y g:i A' : 'F j, Y', strtotime($paid)) : '',
        'osca_id'     => (string) $f['osca_id'],
        'member'      => trim(preg_replace('/\s+/', ' ', ($f['first_name'] ?? '') . ' ' . ($f['middle_name'] ?? '') . ' ' . ($f['last_name'] ?? ''))),
        'chapter'     => (string) ($f['chapter'] ?? ''),
        'recorded_by' => (string) ($f['recorded_by'] ?? ''),
    ];
}
