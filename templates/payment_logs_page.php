<?php
/*
 * Payment Logs: one line for every payment action (recorded, submitted,
 * confirmed, voided) with the date, the member and who did it.
 * Shared by treasurer/ and president/ (the including page checks the role).
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/fees.php';
require_once __DIR__ . '/../includes/paginate.php';
ob_start();

$validDate = function ($v) {
    $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    return $d && $d->format('Y-m-d') === $v ? $v : '';
};
$fType   = is_string($_GET['type'] ?? null) && isset(FEE_TYPES[$_GET['type']]) ? $_GET['type'] : '';
$fAction = is_string($_GET['action'] ?? null) && isset(PAYMENT_ACTIONS[$_GET['action']]) ? $_GET['action'] : '';
$fFrom   = $validDate($_GET['from'] ?? '');
$fTo     = $validDate($_GET['to'] ?? '');


// Staff and member activity are listed separately
$sides = ['staff' => 'Staff Activity', 'member' => 'Member Activity'];
$side  = ($_GET['by'] ?? '') === 'member' ? 'member' : 'staff';
$bySide = ['staff' => [], 'member' => []];
foreach (payment_logs($conn, $fType, $fAction, $fFrom, $fTo) as $log) $bySide[$log['log_side']][] = $log;
$logs = paginate($bySide[$side], 15);
$confirmSetup = isset(fee_columns($conn, 'payments')['confirmed_by']);
?>
<section class="section">
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Payment Logs <span>| who did what, and when</span></h5>

      <?php if (!$confirmSetup): ?>
        <div class="alert alert-warning small">Cashless confirmations are not logged yet. Run database/fixes/2026-12-20_payment_confirmed_by.sql in phpMyAdmin once.</div>
      <?php endif; ?>

      <ul class="nav nav-tabs mb-3">
        <?php foreach ($sides as $key => $label): ?>
          <li class="nav-item">
            <a class="nav-link <?= $side === $key ? 'active' : '' ?>" href="<?= e(page_url(['by' => $key, 'action' => null, 'page' => null])) ?>"><?= e($label) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="small text-muted">
        <?= $side === 'staff'
            ? 'Payments received, confirmed or voided by the president, treasurer or staff.'
            : 'Cashless payments sent by the members themselves.' ?>
      </p>

      <!-- Filters (kept when searching / paging) -->
      <form method="GET" class="row g-2 mb-3 align-items-end">
        <input type="hidden" name="by" value="<?= e($side) ?>">
        <div class="col-sm-6 col-lg-3">
          <label class="form-label small mb-1" for="logType">Payment</label>
          <select name="type" id="logType" class="form-select">
            <option value="">All payment types</option>
            <?php foreach (FEE_TYPES as $key => $cfg): ?>
              <option value="<?= e($key) ?>" <?= $fType === $key ? 'selected' : '' ?>><?= e($cfg['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if ($side === 'staff'): // members only ever submit ?>
        <div class="col-sm-6 col-lg-2">
          <label class="form-label small mb-1" for="logAction">Action</label>
          <select name="action" id="logAction" class="form-select">
            <option value="">All actions</option>
            <?php foreach (PAYMENT_ACTIONS as $key => [$label]): if ($key === 'submitted') continue; ?>
              <option value="<?= e($key) ?>" <?= $fAction === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="col-sm-6 col-lg-2">
          <label class="form-label small mb-1" for="logFrom">From</label>
          <input type="date" name="from" id="logFrom" class="form-control" value="<?= e($fFrom) ?>">
        </div>
        <div class="col-sm-6 col-lg-2">
          <label class="form-label small mb-1" for="logTo">To</label>
          <input type="date" name="to" id="logTo" class="form-control" value="<?= e($fTo) ?>">
        </div>
        <div class="col-auto">
          <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Filter</button>
          <a href="payment_logs?by=<?= e($side) ?>" class="btn btn-outline-secondary">Reset</a>
        </div>
        <?php if ($logs->search !== ''): ?><input type="hidden" name="search" value="<?= e($logs->search) ?>"><?php endif; ?>
      </form>

      <?php table_search($logs, 'Search member, OSCA ID, receipt no' . ($side === 'staff' ? ', staff...' : '...')); ?>
      <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date &amp; Time</th>
            <th>Action</th>
            <th>Member</th>
            <th>Payment</th>
            <th>Receipt / Ref. No.</th>
            <th class="text-end">Amount</th>
            <th><?= $side === 'staff' ? 'Handled By' : 'Submitted By' ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($logs->num_rows > 0): ?>
          <?php while ($r = $logs->fetch_assoc()): ?>
            <tr>
              <td class="small"><?= e($r['log_at']) ?></td>
              <td>
                <span class="badge bg-<?= e(PAYMENT_ACTIONS[$r['log_action']][1]) ?>"><?= e($r['log_label']) ?></span>
                <?php if ($r['log_action'] === 'voided'): ?><div class="small text-muted"><?= e($r['void_reason']) ?></div><?php endif; ?>
              </td>
              <td><?= e($r['member'] ?: '—') ?><div class="small text-muted"><?= e($r['osca_id']) ?></div></td>
              <td><?= e($r['fee']) ?><div class="small text-muted"><?= e(trim($r['method'] . ($r['period'] !== '' ? ' · ' . $r['period'] : ''))) ?></div></td>
              <td><?= e($r['receipt_no'] ?: ($r['reference_no'] ?: '—')) ?></td>
              <td class="text-end">&#8369;<?= e($r['amount']) ?></td>
              <td><?= e($r['log_by'] ?: 'Not recorded') ?></td>
              <td><button type="button" class="btn btn-sm btn-outline-primary" data-receipt="<?= e(url_token('pay', $r['type'] . ':' . $r['id'])) ?>"><i class="bi bi-receipt"></i> View</button></td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="8" class="text-center text-muted py-3">No payment logs found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      </div>
      <?php table_pagination($logs, 'log entries'); ?>
    </div>
  </div>
</section>
<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
<script src="../assets/js/receipt.js"></script>
<script>
  // After a void, refresh the list when the receipt is closed
  let changed = false;
  window.addEventListener('payment:voided', () => (changed = true));
  document.addEventListener('hidden.bs.modal', () => { if (changed) location.reload(); });
</script>
