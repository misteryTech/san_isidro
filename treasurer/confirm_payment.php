<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('treasurer');
ob_start();
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/claims.php';
require_once __DIR__ . '/../includes/deceased_docs.php';

$receiverReady = claim_receiver_ready($conn);

/* Disbursements with the claim they pay out (the filed claimant is on the application) */
$stmt = $conn->prepare("
    SELECT d.*,
           dba.deceased_name, dba.claimant_name, dba.relationship, dba.contact, dba.claimant_id
    FROM disbursements d
    LEFT JOIN deceased_benefit_applications dba ON dba.id = d.dba_id
    ORDER BY d.created_at DESC
");
$stmt->execute();
$result = $stmt->get_result();
// Server-side search + paging (only this page's rows are rendered)
require_once __DIR__ . '/../includes/paginate.php';
$result = paginate($result);
?>

<div class="section section-dashboard">
  <?php foreach (['success' => 'success', 'error' => 'danger'] as $key => $color): if (!empty($_SESSION[$key])): ?>
    <div class="alert alert-<?= $color ?>"><?= e($_SESSION[$key]) ?></div>
  <?php unset($_SESSION[$key]); endif; endforeach; ?>
  <?php if (!$receiverReady): ?>
    <div class="alert alert-warning small">
      Recording <strong>who received the money</strong> is not set up yet: run
      <code>database/fixes/2026-12-26_claim_receiver.sql</code> once in phpMyAdmin. Releasing still works meanwhile.
    </div>
  <?php endif; ?>
  <div class="row">
    <div class="col-12">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Disbursement List <span>| release the money and record who received it</span></h5>

          <div class="table-responsive">
            <?php table_search($result); ?>
            <table class="table align-middle">
              <thead>
                <tr>
                  <th>Batch ID</th>
                  <th>Deceased Member</th>
                  <th>Filed Claimant</th>
                  <th class="text-end">Amount</th>
                  <th>Approved</th>
                  <th>Received By</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($result->num_rows > 0): ?>
                  <?php while ($row = $result->fetch_assoc()): ?>
                    <?php
                      $isReleased = (int) $row['released'] === 1;
                      $claimantIds = array_map(fn($p) => '../assets/js/transaction/' . $p, deceased_doc_files($row['claimant_id'] ?? ''));
                    ?>
                    <tr>
                      <td><?= e($row['id']) ?><div class="small text-muted">PRR <?= e($row['prr_id']) ?> · Claim <?= e($row['dba_id']) ?></div></td>
                      <td><?= e($row['deceased_name'] ?: '—') ?><div class="small text-muted"><?= e($row['osca_id']) ?></div></td>
                      <td><?= e($row['claimant_name'] ?: '—') ?><div class="small text-muted"><?= e(trim(($row['relationship'] ?? '') . ' ' . ($row['contact'] ?? ''))) ?></div></td>
                      <td class="text-end">₱<?= number_format($row['amount'], 2) ?></td>
                      <td class="small"><?= e(date('M d, Y h:i A', strtotime($row['created_at']))) ?><div class="text-muted"><?= e($row['approved_by']) ?></div></td>
                      <td class="small">
                        <?php if (!$isReleased): ?>
                          <span class="text-muted">Not released yet</span>
                        <?php elseif (!empty($row['claimed_by_name'])): ?>
                          <strong><?= e($row['claimed_by_name']) ?></strong>
                          <?php if ((int) $row['claimed_as_filed'] === 1): ?>
                            <span class="badge bg-success">As filed</span>
                          <?php else: ?>
                            <span class="badge bg-warning text-dark">Not the filed claimant</span>
                          <?php endif; ?>
                          <div class="text-muted"><?= e(trim(($row['claimed_by_relationship'] ?? '') . ' · ' . $row['claimed_by_id_type'] . ' ' . $row['claimed_by_id_no'], ' ·')) ?></div>
                          <div class="text-muted"><?= e(date('M d, Y h:i A', strtotime($row['released_date']))) ?> by <?= e($row['released_by']) ?></div>
                          <?php foreach (claim_proof_files($row['claim_proof']) as $k => $f): ?>
                            <a href="<?= e(ASSETS_URL . 'uploads/claims/' . rawurlencode($f)) ?>" target="_blank" rel="noopener" class="me-2"><i class="bi bi-paperclip"></i><?= e(CLAIM_PROOF_FILES[$k]) ?></a>
                          <?php endforeach; ?>
                          <?php if (!empty($row['claim_note'])): ?><div class="fst-italic"><?= e($row['claim_note']) ?></div><?php endif; ?>
                        <?php else: ?>
                          <span class="text-muted">Not recorded</span>
                          <div class="text-muted"><?= e($row['released_date'] ? date('M d, Y h:i A', strtotime($row['released_date'])) : '') ?> <?= e($row['released_by']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if (!$isReleased): ?>
                          <button
                            class="btn btn-sm btn-success release-btn"
                            data-id="<?= (int) $row['id'] ?>"
                            data-deceased="<?= e($row['deceased_name'] ?? '') ?>"
                            data-amount="<?= e(number_format($row['amount'], 2)) ?>"
                            data-claimant="<?= e($row['claimant_name'] ?? '') ?>"
                            data-relationship="<?= e($row['relationship'] ?? '') ?>"
                            data-contact="<?= e($row['contact'] ?? '') ?>"
                            data-ids="<?= e(json_encode($claimantIds)) ?>"
                            data-bs-toggle="modal"
                            data-bs-target="#releaseModal"
                          >
                            Release
                          </button>
                        <?php else: ?>
                          <span class="text-success fw-semibold">Released</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="7" class="text-center">No disbursements found.</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
            <?php table_pagination($result, 'disbursements'); ?>
          </div>

        </div>
      </div>
    </div>
  </div>
</div>

<!-- RELEASE MODAL: who is receiving the money -->
<div class="modal fade" id="releaseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered <?= $receiverReady ? 'modal-lg' : '' ?>">
    <form method="POST" action="transaction/php/release_disburstment.php" enctype="multipart/form-data" id="releaseForm" novalidate>
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Release Money</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <input type="hidden" name="disbursement_id" id="releaseDisbursementId">
          <div class="alert alert-light border mb-3">
            <div><strong>₱<span id="rAmount"></span></strong> for the death of <strong id="rDeceased"></strong></div>
            <div class="small mt-1">Filed claimant: <strong id="rClaimant"></strong> <span id="rClaimantInfo" class="text-muted"></span></div>
            <div class="small mt-1" id="rIds"></div>
          </div>

          <?php if (!$receiverReady): ?>
            <p class="mb-0">Are you sure you want to <strong>release this disbursement</strong>?</p>
          <?php else: ?>
            <label class="form-label fw-semibold">Who is receiving the money?</label>
            <div class="mb-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="claimed_as" id="asFiled" value="filed" checked>
                <label class="form-check-label" for="asFiled">The filed claimant, <strong id="rClaimant2"></strong></label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="claimed_as" id="asOther" value="other">
                <label class="form-check-label" for="asOther">Someone else (needs an authorization letter from the claimant)</label>
              </div>
            </div>

            <div id="otherFields" class="row g-2 mb-3 d-none">
              <div class="col-md-6">
                <label class="form-label" for="rFirst">First name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="first_name" id="rFirst" data-rule="name" maxlength="50">
              </div>
              <div class="col-md-6">
                <label class="form-label" for="rLast">Last name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="last_name" id="rLast" data-rule="name" maxlength="50">
              </div>
              <div class="col-md-6">
                <label class="form-label" for="rRel">Relationship to the deceased <span class="text-danger">*</span></label>
                <select class="form-select" name="relationship" id="rRel">
                  <option value="">Select</option>
                  <?php foreach (CLAIM_RELATIONSHIPS as $r): ?><option><?= e($r) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="rContact">Mobile number</label>
                <input type="text" class="form-control" name="contact" id="rContact" data-rule="mobile" maxlength="11" placeholder="09XXXXXXXXX">
              </div>
              <div class="col-12">
                <label class="form-label" for="rAuth">Authorization letter <span class="text-danger">*</span> <small class="text-muted">(JPG/PNG/PDF, up to 5 MB)</small></label>
                <input type="file" class="form-control" name="authorization" id="rAuth" accept=".jpg,.jpeg,.png,.webp,.pdf">
              </div>
            </div>

            <div class="row g-2">
              <div class="col-md-6">
                <label class="form-label" for="rIdType">ID presented <span class="text-danger">*</span></label>
                <select class="form-select" name="id_type" id="rIdType" required>
                  <option value="">Select</option>
                  <?php foreach (CLAIM_ID_TYPES as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="rIdNo">ID number <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="id_no" id="rIdNo" data-rule="osca" maxlength="30" required>
              </div>
              <div class="col-12">
                <label class="form-label" for="rPhoto">Photo of the receiver or signed receipt <small class="text-muted">(optional)</small></label>
                <input type="file" class="form-control" name="photo" id="rPhoto" accept=".jpg,.jpeg,.png,.webp,.pdf">
              </div>
              <div class="col-12">
                <label class="form-label" for="rNote">Remarks <small class="text-muted">(optional)</small></label>
                <input type="text" class="form-control" name="claim_note" id="rNote" data-rule="text" maxlength="255">
              </div>
            </div>
          <?php endif; ?>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success">Release Money</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('releaseForm');
  const $ = (id) => document.getElementById(id);
  const other = $('otherFields');
  const otherRequired = ['rFirst', 'rLast', 'rRel', 'rAuth'];

  function toggleOther() {
    if (!other) return;
    const isOther = $('asOther').checked;
    other.classList.toggle('d-none', !isOther);
    otherRequired.forEach((id) => { $(id).required = isOther; });
  }

  // Delegated: keeps working after the table is sorted or paged
  document.addEventListener('click', (event) => {
    const b = event.target.closest('.release-btn');
    if (!b) return;
    form.reset();
    form.classList.remove('was-validated');
    $('releaseDisbursementId').value = b.dataset.id;
    $('rAmount').textContent = b.dataset.amount;
    $('rDeceased').textContent = b.dataset.deceased || '—';
    $('rClaimant').textContent = b.dataset.claimant || 'none on record';
    $('rClaimantInfo').textContent = [b.dataset.relationship, b.dataset.contact].filter(Boolean).join(' · ');
    const ids = JSON.parse(b.dataset.ids || '[]');
    $('rIds').innerHTML = '';
    if (ids.length) {
      $('rIds').append('Claimant ID on file: ');
      ids.forEach((url, i) => {
        const a = document.createElement('a');
        a.href = url; a.target = '_blank'; a.rel = 'noopener'; a.className = 'me-2';
        a.textContent = 'View' + (ids.length > 1 ? ' ' + (i + 1) : '');
        $('rIds').append(a);
      });
      $('rIds').append(' — compare it with the person in front of you.');
    }
    if ($('rClaimant2')) {
      $('rClaimant2').textContent = b.dataset.claimant || 'none on record';
      // No filed claimant: the receiver must be entered
      $('asFiled').disabled = !b.dataset.claimant;
      if (!b.dataset.claimant) $('asOther').checked = true;
    }
    toggleOther();
  });

  if (other) {
    $('asFiled').addEventListener('change', toggleOther);
    $('asOther').addEventListener('change', toggleOther);
    form.addEventListener('submit', (e) => {
      const tooBig = ['rAuth', 'rPhoto'].some((id) => $(id).files[0] && $(id).files[0].size > 5 * 1024 * 1024);
      if (!form.checkValidity() || tooBig) {
        e.preventDefault();
        form.classList.add('was-validated');
        if (tooBig) Swal.fire('File too large', 'Each file must be 5 MB or smaller.', 'warning');
      }
    });
  }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
