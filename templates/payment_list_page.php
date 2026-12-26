<?php
/*
 * Payment List: which members have not paid their mortuary contributions.
 * Shared by president/, treasurer/ and staff/ so every officer sees the same
 * list (the including page checks the role). Only the president can set a
 * member Inactive or Active again.
 *
 *   GET show = all | overdue | behind | good | inactive
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/standing.php';
require_once __DIR__ . '/../includes/paginate.php';
ob_start();

// Only the president sets a member Inactive; any officer can reactivate one at the office
$canDeactivate = current_role() === 'president';
$canReactivate = in_array(current_role(), ['president', 'treasurer', 'staff'], true);

$all    = standing_rows($conn);
$counts = standing_counts($all);

$filters = [
    'all'      => ['All members', null],
    'overdue'  => ['Overdue (' . STANDING_OVERDUE . '+ missed)', fn($r) => $r['standing'] === 'overdue' && $r['status_key'] !== 'deceased'],
    'behind'   => ['Behind (1–' . (STANDING_OVERDUE - 1) . ' missed)', fn($r) => $r['standing'] === 'behind' && $r['status_key'] !== 'deceased'],
    'good'     => ['Good standing', fn($r) => $r['standing'] === 'good' && $r['status_key'] !== 'deceased'],
    'inactive' => ['Inactive', fn($r) => $r['status_key'] === 'inactive'],
];
$show = isset($filters[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';
$rows = $filters[$show][1] ? array_filter($all, $filters[$show][1]) : $all;

// Search runs on these fields
$rows = array_map(fn($r) => $r + ['name' => trim($r['first_name'] . ' ' . $r['last_name'])], $rows);
$list = paginate($rows, 15);

$statusTag = ['active' => 'success', 'inactive' => 'secondary', 'deceased' => 'dark'];
?>
<section class="section">

  <!-- Counts: click one to filter the list -->
  <div class="row">
    <?php foreach ([
        ['overdue',  'Overdue',       $counts['overdue'],  'danger',    'bi-exclamation-octagon', STANDING_OVERDUE . ' or more missed contributions'],
        ['behind',   'Behind',        $counts['behind'],   'warning',   'bi-exclamation-circle',  '1–' . (STANDING_OVERDUE - 1) . ' missed contributions'],
        ['good',     'Good standing', $counts['good'],     'success',   'bi-check-circle',        'nothing missed'],
        ['inactive', 'Inactive',      $counts['inactive'], 'secondary', 'bi-slash-circle',        'no longer covered'],
    ] as [$key, $label, $n, $color, $icon, $sub]): ?>
      <div class="col-6 col-xl-3">
        <a href="<?= e(page_url(['show' => $show === $key ? null : $key, 'page' => null])) ?>" class="text-reset text-decoration-none">
          <div class="card <?= $show === $key ? "border border-$color" : '' ?>">
            <div class="card-body py-3 d-flex align-items-center gap-3">
              <i class="bi <?= $icon ?> text-<?= $color ?> fs-2"></i>
              <div>
                <div class="small text-muted"><?= e($label) ?></div>
                <div class="fs-4 fw-bold"><?= number_format($n) ?></div>
                <div class="small text-muted"><?= e($sub) ?></div>
              </div>
            </div>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($counts['overdue_active'] > 0): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-octagon-fill fs-5"></i>
      <div>
        <strong><?= number_format($counts['overdue_active']) ?> active member<?= $counts['overdue_active'] === 1 ? ' has' : 's have' ?> missed <?= STANDING_OVERDUE ?> or more mortuary contributions.</strong>
        <?= $canDeactivate
            ? 'Remind them to pay, or set them Inactive so they are no longer covered.'
            : 'Please remind them to pay. Only the president can set a member Inactive.' ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Payment List <span>| mortuary contributions per member</span></h5>
      <p class="small text-muted">
        Each death benefit approved after a member registered is one contribution they owe.
        <strong>Inactive</strong> members cannot log in, and no death benefit can be filed or approved for them until an officer sets them Active again at the office.
      </p>

      <div class="d-flex flex-wrap gap-2 align-items-start">
        <form method="GET" class="d-flex gap-2 mb-3">
          <?php if ($list->search !== ''): ?><input type="hidden" name="search" value="<?= e($list->search) ?>"><?php endif; ?>
          <select name="show" class="form-select" onchange="this.form.submit()" aria-label="Show">
            <?php foreach ($filters as $key => [$label]): ?>
              <option value="<?= e($key) ?>" <?= $show === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <div class="flex-grow-1"><?php table_search($list, 'Search name, OSCA ID, chapter...'); ?></div>
      </div>

      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>OSCA ID</th>
              <th>Name</th>
              <th>Chapter</th>
              <th>Account</th>
              <th class="text-end">Owed</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Missed</th>
              <th>Standing</th>
              <?php if ($canReactivate): ?><th>Action</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
          <?php if ($list->num_rows > 0): ?>
            <?php while ($r = $list->fetch_assoc()): [$sLabel, $sColor, $sIcon] = STANDING_LABELS[$r['standing']]; ?>
              <tr>
                <td><?= e($r['osca_id']) ?></td>
                <td><?= e(ucwords(mb_strtolower($r['name']))) ?><div class="small text-muted">Registered <?= e($r['date_registration'] ? date('M d, Y', strtotime($r['date_registration'])) : '—') ?></div></td>
                <td><?= e($r['chapter'] ?: '—') ?></td>
                <td>
                  <span class="badge bg-<?= $statusTag[$r['status_key']] ?? 'secondary' ?>"><?= e(ucfirst($r['status_key'])) ?></span>
                  <?php if ($r['last_change'] && strtolower($r['last_change']['status']) === $r['status_key']): ?>
                    <div class="small text-muted" style="max-width:220px;"><?= e($r['last_change']['remarks']) ?>, <?= e(date('M d, Y', strtotime($r['last_change']['created_at']))) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end"><?= (int) $r['owed'] ?></td>
                <td class="text-end"><?= (int) $r['paid'] ?></td>
                <td class="text-end fw-semibold <?= $r['missed'] ? "text-$sColor" : 'text-muted' ?>"><?= (int) $r['missed'] ?></td>
                <td><span class="badge bg-<?= $sColor ?> <?= $sColor === 'warning' ? 'text-dark' : '' ?>"><i class="bi <?= $sIcon ?>"></i> <?= e($sLabel) ?></span></td>
                <?php if ($canReactivate): ?>
                <td>
                  <?php if ($r['status_key'] === 'active' && $canDeactivate): ?>
                    <button type="button" class="btn btn-sm <?= $r['standing'] === 'overdue' ? 'btn-danger' : 'btn-outline-danger' ?> status-btn"
                            data-osca="<?= e($r['osca_id']) ?>" data-name="<?= e(ucwords(mb_strtolower($r['name']))) ?>"
                            data-missed="<?= (int) $r['missed'] ?>" data-status="Inactive">
                      <i class="bi bi-slash-circle"></i> Set Inactive
                    </button>
                  <?php elseif ($r['status_key'] === 'inactive'): ?>
                    <button type="button" class="btn btn-sm btn-outline-success status-btn"
                            data-osca="<?= e($r['osca_id']) ?>" data-name="<?= e(ucwords(mb_strtolower($r['name']))) ?>"
                            data-missed="<?= (int) $r['missed'] ?>" data-status="Active">
                      <i class="bi bi-arrow-counterclockwise"></i> Set Active
                    </button>
                  <?php else: ?>
                    <span class="small text-muted">—</span>
                  <?php endif; ?>
                </td>
                <?php endif; ?>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr><td colspan="<?= $canReactivate ? 9 : 8 ?>" class="text-center text-muted py-4">No members found.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php table_pagination($list, 'members'); ?>
    </div>
  </div>
</section>
<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
if ($canReactivate): ?>
<script>
document.addEventListener('click', async (event) => {
  const b = event.target.closest('.status-btn');
  if (!b) return;
  const toInactive = b.dataset.status === 'Inactive';
  const missed = Number(b.dataset.missed);

  const r = await Swal.fire({
    titleText: toInactive ? `Set ${b.dataset.name} inactive?` : `Set ${b.dataset.name} active again?`,
    html: toInactive
      ? `They have missed <b>${missed}</b> contribution${missed === 1 ? '' : 's'}.<br>`
        + 'Once inactive they <b>cannot log in</b> and <b>no death benefit</b> can be filed or approved for them, until you set them active again.'
      : 'Only do this once they have settled their contributions. They will be able to log in again, and death benefits can be filed for them.',
    icon: toInactive ? 'warning' : 'question',
    input: 'text',
    inputLabel: toInactive ? 'Reason (required)' : 'Reason (optional)',
    inputValue: toInactive ? `Unpaid mortuary contributions (${missed} missed)` : 'Paid the missed contributions',
    inputAttributes: { maxlength: 200 },
    inputValidator: (v) => (toInactive && !v.trim() ? 'Please give the reason.' : undefined),
    showCancelButton: true,
    confirmButtonText: toInactive ? 'Set Inactive' : 'Set Active',
    confirmButtonColor: toInactive ? '#dc3545' : '#198754',
  });
  if (!r.isConfirmed) return;

  try {
    const res = await fetch(<?= json_encode(BASE_URL . 'president/transaction/php/update_user_status.php') ?>, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ osca_id: b.dataset.osca, status: b.dataset.status, reason: r.value }),
    });
    const data = await res.json();
    await Swal.fire(data.success ? 'Done' : 'Not changed', data.message, data.success ? 'success' : 'error');
    if (data.success) location.reload();
  } catch (e) {
    Swal.fire('Not changed', 'The status could not be changed. Please try again.', 'error');
  }
});
</script>
<?php endif; ?>
