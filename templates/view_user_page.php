<?php
/*
 * Member profile + payment history (two columns).
 * Shared by staff/view_user.php and president/view_user.php; the including
 * page has already checked the role.
 */
ob_start();

require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/fees.php';
require_once __DIR__ . '/../includes/paginate.php';

$id   = (int) ref_value('user');   // from the link token, never a plain id
$user = null;
if ($id > 0) {
    $stmt = $conn->prepare("SELECT * FROM user_table WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
}

if ($user) {
    // Chapter: members store the code (a few older records store the name)
    $stmt = $conn->prepare("SELECT chapter_code, chapter_name FROM chapters WHERE chapter_code = ? OR chapter_name = ? LIMIT 1");
    $stmt->bind_param("ss", $user['chapter'], $user['chapter']);
    $stmt->execute();
    $chapter = $stmt->get_result()->fetch_assoc();

    // Contact person (from the Regular membership application), if any
    $stmt = $conn->prepare("SELECT * FROM membership_table WHERE osca_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $user['osca_id']);
    $stmt->execute();
    $contact = $stmt->get_result()->fetch_assoc();

    // Payment history (all types, voided ones shown but not counted)
    $payments = payment_records_for($conn, $user['osca_id']);
    $active   = array_values(array_filter($payments, fn($p) => !$p['voided'] && in_array($p['status_raw'], ['paid', 'completed'], true)));
    $sumBy    = fn($type) => array_sum(array_map(fn($p) => $p['amount_raw'], array_filter($active, fn($p) => $p['type'] === $type)));
    $countBy  = fn($type) => count(array_filter($active, fn($p) => $p['type'] === $type));
    $totalPaid = array_sum(array_column($active, 'amount_raw'));

    // Mortuary contributions due: approved deceased applications since registration
    $stmt = $conn->prepare("SELECT COUNT(*) c FROM deceased_benefit_applications WHERE status = 'Approved' AND updated_at >= ?");
    $since = $user['date_registration'] ?: '1900-01-01';
    $stmt->bind_param("s", $since);
    $stmt->execute();
    $mortuaryDue  = (int) $stmt->get_result()->fetch_assoc()['c'];
    // distinct deceased members paid for (two payments for the same one count once)
    $mortuaryPaid = count(array_unique(array_map(fn($p) => $p['benefit_id'], array_filter($active, fn($p) => $p['type'] === 'mortuary'))));

    $thisYear     = date('Y');
    $monthlyThisYear = count(array_filter($active, fn($p) => $p['type'] === 'monthly' && $p['date_raw'] && date('Y', strtotime($p['date_raw'])) === $thisYear));

    $history = paginate($payments);
    $conn->close();
}

$status    = strtolower(trim($user['status'] ?? ''));
$statusTag = ['active' => 'success', 'inactive' => 'secondary', 'deceased' => 'dark'][$status] ?? 'secondary';
$fmtDate   = fn($d) => $d ? date('F j, Y', strtotime($d)) : '—';
$detail    = function ($label, $value) {
    echo '<div class="row mb-2"><div class="col-5 text-muted small">' . e($label) . '</div><div class="col-7">' . ($value !== '' && $value !== null ? e($value) : '<span class="text-muted">—</span>') . '</div></div>';
};
?>

<section class="section profile">
  <?php if (!$user): ?>
    <div class="alert alert-warning">Member not found. <a href="member_list.php">Back to Member List</a></div>
  <?php else: ?>
  <div class="row">

    <!-- ===================== Column 1: Profile ===================== -->
    <div class="col-xl-4">
      <div class="card">
        <div class="card-body profile-card pt-4 d-flex flex-column align-items-center text-center">
          <img src="<?= e(avatar_url($user['id'])) ?>" alt="Profile photo" class="rounded-circle border"
               style="width:110px;height:110px;object-fit:cover;">
          <h2 class="mt-2 mb-0"><?= e(trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name'])) ?></h2>
          <div class="text-muted">OSCA ID <?= e($user['osca_id']) ?></div>
          <div class="mt-2">
            <span class="badge bg-<?= $statusTag ?>"><?= e(ucfirst($status ?: 'unknown')) ?></span>
            <span class="badge bg-<?= ($user['account'] ?? '') === 'Regular' ? 'primary' : 'secondary' ?>"><?= e($user['account'] ?: 'Associate') ?></span>
            <span class="badge bg-light text-dark border"><?= e(ucfirst($user['position'] ?? '')) ?></span>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body pt-3">
          <h5 class="card-title pb-1">Profile Details</h5>
          <?php
            $detail('Birth Date', $user['birth_date'] ? $fmtDate($user['birth_date']) : '');
            $detail('Civil Status', $user['civil_status']);
            $detail('Address / Place of Birth', $user['place_birth']);
            $detail('Mobile No.', $user['mobileno']);
            $detail('Pensioner', ucfirst(strtolower((string) $user['pensioner'])) . ($user['pension_details'] ? ' — ' . $user['pension_details'] : ''));
          ?>

          <h5 class="card-title pb-1 pt-2">Account</h5>
          <?php
            $detail('Chapter', $chapter ? $chapter['chapter_name'] . ' (' . $chapter['chapter_code'] . ')' : ($user['chapter'] ?: ''));
            $detail('Account Type', $user['account'] ?: 'Associate');
            $detail('Registered', $fmtDate($user['date_registration']));
          ?>

          <?php if ($contact): ?>
            <h5 class="card-title pb-1 pt-2">Contact Person</h5>
            <?php
              $detail('Name', trim($contact['cp_firstname'] . ' ' . $contact['cp_lastname']));
              $detail('Relationship', $contact['cp_relationship']);
              $detail('Mobile No.', $contact['cp_contact']);
              $detail('Email', $contact['cp_email']);
              $detail('Occupation', $contact['cp_occupation']);
              $detail('Regular Membership', $contact['status']);
            ?>
          <?php endif; ?>

          <hr>
          <a href="javascript:history.length > 1 ? history.back() : location.assign('member_list.php')" class="btn btn-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Back
          </a>
        </div>
      </div>
    </div>

    <!-- ===================== Column 2: Payment history ===================== -->
    <div class="col-xl-8">
      <div class="card">
        <div class="card-body pt-3">
          <h5 class="card-title">Payment History</h5>

          <!-- Summary -->
          <div class="row g-2 mb-3 text-center">
            <div class="col-6 col-md-3">
              <div class="border rounded p-2 h-100">
                <div class="small text-muted">Total Paid</div>
                <div class="fs-5 fw-bold">&#8369;<?= number_format($totalPaid, 2) ?></div>
                <div class="small text-muted"><?= count($active) ?> payment(s)</div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="border rounded p-2 h-100">
                <div class="small text-muted">Mortuary Contributions</div>
                <div class="fs-5 fw-bold <?= $mortuaryPaid < $mortuaryDue ? 'text-danger' : 'text-success' ?>"><?= $mortuaryPaid ?> / <?= $mortuaryDue ?></div>
                <div class="small text-muted"><?= $mortuaryDue > $mortuaryPaid ? ($mortuaryDue - $mortuaryPaid) . ' missed' : 'up to date' ?></div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="border rounded p-2 h-100">
                <div class="small text-muted">Membership Fee</div>
                <div class="fs-5 fw-bold <?= $countBy('membership') ? 'text-success' : 'text-danger' ?>"><?= $countBy('membership') ? 'Paid' : 'Not paid' ?></div>
                <div class="small text-muted">&#8369;<?= number_format($sumBy('membership'), 2) ?></div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="border rounded p-2 h-100">
                <div class="small text-muted">Monthly Dues <?= $thisYear ?></div>
                <div class="fs-5 fw-bold"><?= $monthlyThisYear ?> / 12</div>
                <div class="small text-muted">regional: <?= $countBy('regional') ?></div>
              </div>
            </div>
          </div>

          <?php table_search($history, 'Search payment, receipt no...'); ?>
          <table class="table">
            <thead>
              <tr>
                <th>Date</th>
                <th>Payment</th>
                <th>Receipt No.</th>
                <th class="text-end">Amount</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
            <?php if ($history->num_rows > 0): ?>
              <?php while ($p = $history->fetch_assoc()): ?>
                <tr class="<?= $p['voided'] ? 'text-muted' : '' ?>">
                  <td class="small"><?= e($p['paid_at'] ?: '—') ?></td>
                  <td><?= e($p['fee']) ?><?php if ($p['period']): ?><div class="small text-muted"><?= e($p['period']) ?></div><?php endif; ?>
                      <?php if ($p['type'] === 'mortuary' && $p['method']): ?><div class="small text-muted"><?= e($p['method']) ?></div><?php endif; ?></td>
                  <td><?= e($p['receipt_no'] ?: '—') ?></td>
                  <td class="text-end <?= $p['voided'] ? 'text-decoration-line-through' : '' ?>">&#8369;<?= e($p['amount']) ?></td>
                  <td>
                    <?php if ($p['voided']): ?>
                      <span class="badge bg-danger">Voided</span><div class="small"><?= e($p['void_reason']) ?></div>
                    <?php else: ?>
                      <span class="badge bg-<?= in_array($p['status_raw'], ['paid', 'completed'], true) ? 'success' : 'warning' ?>"><?= e($p['status']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><button type="button" class="btn btn-sm btn-outline-primary" data-receipt="<?= e(url_token('pay', $p['type'] . ':' . $p['id'])) ?>"><i class="bi bi-receipt"></i> View</button></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="6" class="text-center text-muted py-4">No payments recorded for this member yet.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
          <?php table_pagination($history, 'payments'); ?>
        </div>
      </div>
    </div>

  </div>
  <?php endif; ?>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
<script src="../assets/js/receipt.js"></script>
