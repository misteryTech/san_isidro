<?php
/*
 * Password reset requests (shared by staff/ and president/ pages).
 * The including page has already checked the role.
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/paginate.php';
ob_start();

$ready = reset_table_exists($conn);
if ($ready) {
    $pending = paginate($conn->query("
        SELECT r.id, r.requested_at, u.first_name, u.last_name, u.osca_id, u.mobileno, u.chapter
        FROM " . RESET_TABLE . " r
        JOIN user_table u ON u.id = r.user_id
        WHERE r.status = 'Pending'
        ORDER BY r.requested_at ASC
    "));
    $history = $conn->query("
        SELECT r.status, r.requested_at, r.handled_at, r.remarks, u.first_name, u.last_name, u.osca_id,
               h.first_name AS h_first, h.last_name AS h_last, h.position AS h_position
        FROM " . RESET_TABLE . " r
        JOIN user_table u ON u.id = r.user_id
        LEFT JOIN user_table h ON h.id = r.handled_by
        WHERE r.status <> 'Pending'
        ORDER BY r.handled_at DESC
        LIMIT 20
    ");
}
?>
<section class="section">
  <div class="row">
    <div class="col-lg-12">

      <?php if (!$ready): ?>
        <div class="alert alert-warning"><?= e(reset_setup_message()) ?></div>
      <?php else: ?>

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Password Reset Requests <span>| Pending</span></h5>
          <div class="alert alert-info small">
            <i class="bi bi-shield-check"></i>
            Before approving, <strong>check the member's identity</strong> (valid ID in person, or a call to the
            registered mobile number). Approving creates a temporary password that is shown <strong>once</strong>:
            give it to the member and ask them to change it under <em>My Profile → Change Password</em>.
          </div>

          <?php table_search($pending); ?>
          <table class="table">
            <thead>
              <tr>
                <th>Requested</th>
                <th>Member</th>
                <th>OSCA ID</th>
                <th>Registered Mobile</th>
                <th>Chapter</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($pending->num_rows > 0): ?>
              <?php while ($row = $pending->fetch_assoc()): ?>
                <tr>
                  <td><?= e(date('M d, Y g:i A', strtotime($row['requested_at']))) ?></td>
                  <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                  <td><?= e($row['osca_id']) ?></td>
                  <td><?= e($row['mobileno']) ?></td>
                  <td><?= e($row['chapter']) ?></td>
                  <td class="text-nowrap">
                    <button type="button" class="btn btn-success btn-sm reset-approve"
                            data-id="<?= (int) $row['id'] ?>" data-name="<?= e($row['first_name'] . ' ' . $row['last_name']) ?>">
                      <i class="bi bi-key"></i> Approve
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm reset-reject"
                            data-id="<?= (int) $row['id'] ?>" data-name="<?= e($row['first_name'] . ' ' . $row['last_name']) ?>">
                      Reject
                    </button>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="6" class="text-center text-muted py-3">No pending password requests.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
          <?php table_pagination($pending, 'requests'); ?>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Recent Decisions <span>| last 20</span></h5>
          <table class="table">
            <thead>
              <tr><th>Member</th><th>OSCA ID</th><th>Requested</th><th>Decision</th><th>By</th><th>Remarks</th></tr>
            </thead>
            <tbody>
            <?php if ($history->num_rows > 0): ?>
              <?php while ($h = $history->fetch_assoc()): ?>
                <tr>
                  <td><?= e($h['first_name'] . ' ' . $h['last_name']) ?></td>
                  <td><?= e($h['osca_id']) ?></td>
                  <td><?= e(date('M d, Y', strtotime($h['requested_at']))) ?></td>
                  <td>
                    <span class="badge bg-<?= $h['status'] === 'Approved' ? 'success' : 'danger' ?>"><?= e($h['status']) ?></span>
                    <div class="small text-muted"><?= e($h['handled_at'] ? date('M d, Y g:i A', strtotime($h['handled_at'])) : '') ?></div>
                  </td>
                  <td><?= e(trim(($h['h_first'] ?? '') . ' ' . ($h['h_last'] ?? ''))) ?>
                      <div class="small text-muted"><?= e(ucfirst($h['h_position'] ?? '')) ?></div></td>
                  <td><?= e($h['remarks'] ?? '') ?></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="6" class="text-center text-muted py-3">No decisions yet.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <?php endif; ?>
    </div>
  </div>
</section>

<script>
document.addEventListener('click', async (event) => {
  const approve = event.target.closest('.reset-approve');
  const reject  = event.target.closest('.reset-reject');
  if (!approve && !reject) return;
  const btn = approve || reject;
  const send = (data) => fetch('../password_reset_action.php', { method: 'POST', body: new URLSearchParams(data) }).then(r => r.json());

  try {
    if (approve) {
      const ok = await Swal.fire({
        icon: 'question', title: 'Reset password?',
        html: 'Reset the password of <b>' + btn.dataset.name.replace(/[<>&"]/g, '') + '</b>?<br><small>Only continue if you have checked the member\'s identity.</small>',
        showCancelButton: true, confirmButtonText: 'Yes, identity checked — reset', confirmButtonColor: '#198754',
      });
      if (!ok.isConfirmed) return;
      btn.disabled = true;
      const data = await send({ action: 'approve', id: btn.dataset.id });
      if (data.status !== 'success') { btn.disabled = false; return Swal.fire('Not reset', data.message, 'error'); }
      await Swal.fire({
        icon: 'success', title: 'Temporary password',
        html: '<p class="mb-1">Give this to <b>' + data.member.replace(/[<>&"]/g, '') + '</b> (OSCA ID ' + data.osca_id.replace(/[<>&"]/g, '') + '):</p>'
            + '<div class="fs-2 fw-bold font-monospace my-2" style="letter-spacing:.15em">' + data.temp_password + '</div>'
            + '<p class="small text-muted mb-0">It is shown only once. Ask the member to change it after logging in.</p>',
        confirmButtonText: 'Done — I have given it to the member', allowOutsideClick: false,
      });
      location.reload();
    } else {
      const res = await Swal.fire({
        icon: 'warning', title: 'Reject request',
        input: 'text', inputLabel: 'Reason (shown in the history)', inputPlaceholder: 'e.g. Could not verify identity',
        showCancelButton: true, confirmButtonText: 'Reject', confirmButtonColor: '#dc3545',
        inputValidator: (v) => (!v || !v.trim()) ? 'Please give a reason.' : null,
      });
      if (!res.isConfirmed) return;
      btn.disabled = true;
      const data = await send({ action: 'reject', id: btn.dataset.id, remarks: res.value });
      if (data.status !== 'success') { btn.disabled = false; return Swal.fire('Not rejected', data.message, 'error'); }
      location.reload();
    }
  } catch (e) {
    btn.disabled = false;
    Swal.fire('Error', 'Network error. Please try again.', 'error');
  }
});
</script>
<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
