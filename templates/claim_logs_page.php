<?php
/*
 * Claim Logs: one line for every step of a death benefit claim.
 * Shared by treasurer/ and president/ (the including page checks the role).
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/claims.php';
require_once __DIR__ . '/../includes/paginate.php';
ob_start();

$validDate = function ($v) {
    $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    return $d && $d->format('Y-m-d') === $v ? $v : '';
};
$fAction = is_string($_GET['action'] ?? null) && isset(CLAIM_ACTIONS[$_GET['action']]) ? $_GET['action'] : '';
$fFrom   = $validDate($_GET['from'] ?? '');
$fTo     = $validDate($_GET['to'] ?? '');
// Releases: given to the filed claimant, or to someone else
$fRecv   = in_array($_GET['received'] ?? '', ['filed', 'other'], true) ? $_GET['received'] : '';

// Staff and claimant activity are listed separately
$sides  = ['staff' => 'Staff Activity', 'claimant' => 'Claimant Activity'];
$side   = ($_GET['by'] ?? '') === 'claimant' ? 'claimant' : 'staff';
$logs   = paginate(array_filter(claim_logs($conn, $fAction, $fFrom, $fTo), fn($r) => $r['log_side'] === $side
    && ($fRecv === '' || ($r['log_action'] === 'released' && $r['as_filed'] === ($fRecv === 'filed' ? 1 : 0)))), 15);
?>
<section class="section">
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Claim Logs <span>| death benefit claims: who did what, and when</span></h5>

      <ul class="nav nav-tabs mb-3">
        <?php foreach ($sides as $key => $label): ?>
          <li class="nav-item">
            <a class="nav-link <?= $side === $key ? 'active' : '' ?>" href="<?= e(page_url(['by' => $key, 'action' => null, 'page' => null])) ?>"><?= e($label) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="small text-muted">
        <?= $side === 'staff'
            ? 'Claims approved or rejected by the president, and money requested, approved, declined or released.'
            : 'Applications submitted by the families.' ?>
      </p>

      <!-- Filters (kept when searching / paging) -->
      <form method="GET" class="row g-2 mb-3 align-items-end">
        <input type="hidden" name="by" value="<?= e($side) ?>">
        <?php if ($side === 'staff'): // claimants only ever submit ?>
        <div class="col-sm-6 col-lg-3">
          <label class="form-label small mb-1" for="logAction">Action</label>
          <select name="action" id="logAction" class="form-select">
            <option value="">All actions</option>
            <?php foreach (CLAIM_ACTIONS as $key => [$label]): if ($key === 'submitted') continue; ?>
              <option value="<?= e($key) ?>" <?= $fAction === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-lg-3">
          <label class="form-label small mb-1" for="logRecv">Money received by</label>
          <select name="received" id="logRecv" class="form-select">
            <option value="">Anyone</option>
            <option value="filed" <?= $fRecv === 'filed' ? 'selected' : '' ?>>The filed claimant</option>
            <option value="other" <?= $fRecv === 'other' ? 'selected' : '' ?>>Someone else (not as filed)</option>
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
          <a href="claim_logs?by=<?= e($side) ?>" class="btn btn-outline-secondary">Reset</a>
        </div>
        <?php if ($logs->search !== ''): ?><input type="hidden" name="search" value="<?= e($logs->search) ?>"><?php endif; ?>
      </form>

      <?php table_search($logs, 'Search name, OSCA ID, claimant...'); ?>
      <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date &amp; Time</th>
            <th>Action</th>
            <th>Claim No.</th>
            <th>Deceased Member</th>
            <th>Filed Claimant</th>
            <?php if ($side === 'staff'): ?>
            <th class="text-end">Amount</th>
            <th>Handled By</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($logs->num_rows > 0): ?>
          <?php while ($r = $logs->fetch_assoc()): ?>
            <tr>
              <td class="small"><?= e($r['log_at']) ?></td>
              <td>
                <span class="badge bg-<?= e(CLAIM_ACTIONS[$r['log_action']][1]) ?>"><?= e($r['log_label']) ?></span>
                <?php if ($r['received_by'] !== ''): ?>
                  <div class="small mt-1">
                    Received by <strong><?= e($r['received_by']) ?></strong>
                    <?= $r['as_filed'] === 1 ? '<span class="badge bg-success">As filed</span>' : '<span class="badge bg-warning text-dark">Not the filed claimant</span>' ?>
                  </div>
                  <?php foreach ($r['proof'] as $k => $f): ?>
                    <a class="small me-2" href="<?= e(ASSETS_URL . 'uploads/claims/' . rawurlencode($f)) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i><?= e(CLAIM_PROOF_FILES[$k]) ?></a>
                  <?php endforeach; ?>
                <?php elseif ($r['log_action'] === 'released'): ?>
                  <div class="small text-muted">Receiver not recorded</div>
                <?php endif; ?>
                <?php if ($r['note'] !== ''): ?><div class="small text-muted"><?= e($r['note']) ?></div><?php endif; ?>
              </td>
              <td><?= e($r['claim_no'] ?: '—') ?></td>
              <td><?= e($r['deceased'] ?: '—') ?><div class="small text-muted"><?= e($r['osca_id']) ?></div></td>
              <td><?= e($r['claimant'] ?: '—') ?><div class="small text-muted"><?= e($r['relationship']) ?></div></td>
              <?php if ($side === 'staff'): ?>
              <td class="text-end"><?= $r['amount'] !== '' ? '&#8369;' . e($r['amount']) : '—' ?></td>
              <td><?= e($r['log_by'] ?: 'Not recorded') ?></td>
              <?php endif; ?>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="<?= $side === 'staff' ? 7 : 5 ?>" class="text-center text-muted py-3">No claim logs found.</td></tr>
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
