<?php
/**
 * Dashboard warning for officers: members who have not paid their mortuary
 * contributions. Shown only when someone is behind. Needs: $conn.
 */
require_once __DIR__ . '/../includes/standing.php';

$standing = standing_counts(standing_rows($conn));
if ($standing['overdue_active'] > 0 || $standing['behind'] > 0): ?>
  <div class="alert <?= $standing['overdue_active'] ? 'alert-danger' : 'alert-warning' ?> d-flex flex-wrap align-items-center gap-2">
    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
    <div class="flex-grow-1">
      <strong>Unpaid mortuary contributions:</strong>
      <?php if ($standing['overdue_active']): ?>
        <?= number_format($standing['overdue_active']) ?> active member<?= $standing['overdue_active'] === 1 ? ' is' : 's are' ?> overdue (<?= STANDING_OVERDUE ?>+ missed)<?= $standing['behind'] ? ',' : '.' ?>
      <?php endif; ?>
      <?php if ($standing['behind']): ?>
        <?= number_format($standing['behind']) ?> member<?= $standing['behind'] === 1 ? ' is' : 's are' ?> behind (1–<?= STANDING_OVERDUE - 1 ?> missed).
      <?php endif; ?>
    </div>
    <a href="payment_list?show=<?= $standing['overdue_active'] ? 'overdue' : 'behind' ?>" class="btn btn-sm <?= $standing['overdue_active'] ? 'btn-danger' : 'btn-warning' ?>">View who has not paid</a>
  </div>
<?php endif;
