<?php
/*
 * Payment Records: every payment of every type, with receipts and Void.
 * Shared by treasurer/ and president/ (the including page checks the role).
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/fees.php';
require_once __DIR__ . '/../includes/paginate.php';
ob_start();

$fType   = isset(FEE_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : '';
$fStatus = in_array($_GET['status'] ?? '', ['active', 'voided'], true) ? $_GET['status'] : '';

$all     = payment_records($conn, $fType, $fStatus);
$active  = array_filter($all, fn($r) => !$r['voided']);
$voided  = count($all) - count($active);
$total   = array_sum(array_column($active, 'amount_raw'));
$records = paginate($all);
$voidSetup = void_ready($conn, 'membership') && void_ready($conn, 'mortuary');
?>
<section class="section">
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Payment Records <span>| all payments</span></h5>

      <?php if (!$voidSetup): ?>
        <div class="alert alert-warning small">Voiding is not set up yet. Run database/fixes/2026-11-19_void_payments.sql in phpMyAdmin once.</div>
      <?php endif; ?>

      <!-- Filters (kept when searching / paging) -->
      <form method="GET" class="row g-2 mb-2">
        <div class="col-sm-4 col-md-3">
          <select name="type" class="form-select" onchange="this.form.submit()">
            <option value="">All payment types</option>
            <?php foreach (FEE_TYPES as $key => $cfg): ?>
              <option value="<?= e($key) ?>" <?= $fType === $key ? 'selected' : '' ?>><?= e($cfg['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-4 col-md-3">
          <select name="status" class="form-select" onchange="this.form.submit()">
            <option value="">Active and voided</option>
            <option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>>Active only</option>
            <option value="voided" <?= $fStatus === 'voided' ? 'selected' : '' ?>>Voided only</option>
          </select>
        </div>
        <?php if (($_GET['search'] ?? '') !== ''): ?><input type="hidden" name="search" value="<?= e($_GET['search']) ?>"><?php endif; ?>
      </form>

      <p class="small text-muted mb-2">
        <?= count($active) ?> active payment(s) totalling <strong>&#8369;<?= number_format($total, 2) ?></strong>
        <?= $voided ? '&middot; ' . $voided . ' voided (not counted)' : '' ?>
      </p>

      <?php table_search($records, 'Search name, OSCA ID, receipt no...'); ?>
      <table class="table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Member</th>
            <th>Payment</th>
            <th>Receipt No.</th>
            <th class="text-end">Amount</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($records->num_rows > 0): ?>
          <?php while ($r = $records->fetch_assoc()): ?>
            <tr class="<?= $r['voided'] ? 'text-muted' : '' ?>">
              <td class="small"><?= e($r['paid_at']) ?></td>
              <td><?= e($r['member'] ?: '—') ?><div class="small text-muted"><?= e($r['osca_id']) ?></div></td>
              <td><?= e($r['fee']) ?><?php if ($r['period']): ?><div class="small text-muted"><?= e($r['period']) ?></div><?php endif; ?></td>
              <td><?= e($r['receipt_no'] ?: '—') ?></td>
              <td class="text-end <?= $r['voided'] ? 'text-decoration-line-through' : '' ?>">&#8369;<?= e($r['amount']) ?></td>
              <td>
                <?php if ($r['voided']): ?>
                  <span class="badge bg-danger">Voided</span>
                  <div class="small" title="<?= e($r['void_reason']) ?>"><?= e($r['void_reason']) ?></div>
                <?php else: ?>
                  <span class="badge bg-<?= in_array($r['status_raw'], ['paid', 'completed'], true) ? 'success' : 'warning' ?>"><?= e($r['status']) ?></span>
                <?php endif; ?>
              </td>
              <td><button type="button" class="btn btn-sm btn-outline-primary" data-receipt="<?= e(url_token('pay', $r['type'] . ':' . $r['id'])) ?>"><i class="bi bi-receipt"></i> View</button></td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="7" class="text-center text-muted py-3">No payments found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      <?php table_pagination($records, 'payments'); ?>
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
