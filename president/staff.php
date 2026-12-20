<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
ob_start();
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/paginate.php';
require_once __DIR__ . '/../includes/permissions.php';

/* Filters (kept when searching / paging) */
$positions = ['president' => 'President', 'treasurer' => 'Treasurer', 'encoder' => 'Encoder', 'staff' => 'Staff'];
$fPosition = array_key_exists($_GET['position'] ?? '', $positions) ? $_GET['position'] : '';
$fStatus   = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';

$where  = ["u.position <> 'member'"];
$params = [];
$types  = '';
if ($fPosition !== '') { $where[] = "LOWER(u.position) = ?"; $params[] = $fPosition; $types .= 's'; }
if ($fStatus !== '')   { $where[] = "LOWER(u.status) = ?";   $params[] = $fStatus;   $types .= 's'; }

// Chapter is stored as a chapter code (like members); older staff rows hold the chapter id.
$stmt = $conn->prepare("
    SELECT u.id, u.osca_id, u.first_name, u.middle_name, u.last_name, u.position, u.status, u.account,
           u.chapter, u.mobileno, u.birth_date, u.civil_status, u.place_birth, u.date_registration,
           (SELECT c.chapter_name FROM chapters c
             WHERE c.chapter_code = u.chapter OR c.chapter_name = u.chapter OR CAST(c.id AS CHAR) = u.chapter
             LIMIT 1) AS chapter_name,
           (SELECT c.chapter_code FROM chapters c
             WHERE c.chapter_code = u.chapter OR c.chapter_name = u.chapter OR CAST(c.id AS CHAR) = u.chapter
             LIMIT 1) AS chapter_code
    FROM user_table u
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(LOWER(u.position), 'president', 'treasurer', 'encoder', 'staff'), u.last_name, u.first_name");
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$staff = paginate($stmt->get_result());

$totals = $conn->query("SELECT COUNT(*) total,
                               SUM(LOWER(status) = 'active') active,
                               SUM(LOWER(position) = 'staff') staff
                        FROM user_table WHERE position <> 'member'")->fetch_assoc();
$chapters = $conn->query("SELECT chapter_code, chapter_name FROM chapters ORDER BY chapter_name")->fetch_all(MYSQLI_ASSOC);

// Staff the president has given the treasurer's payment pages (treasurer absent)
$permReady     = permissions_table_exists();
$paymentGrants = permission_grants('payments');

$positionTag = ['president' => 'primary', 'treasurer' => 'success', 'encoder' => 'info', 'staff' => 'secondary'];
$statusTag   = ['active' => 'success', 'inactive' => 'secondary'];
$me          = (int) ($_SESSION['user_id'] ?? 0);
?>

<section class="section">
  <div class="card">
    <div class="card-body">

      <!-- HEADER -->
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Staff List <span>| officers and staff accounts</span></h5>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#registerModal">
          <i class="bi bi-person-plus"></i> Register Staff Member
        </button>
      </div>
      <p class="small text-muted">
        <?= number_format($totals['total']) ?> accounts &middot; <?= number_format($totals['active']) ?> active &middot;
        <?= number_format($totals['staff']) ?> staff &middot; <?= number_format(count($paymentGrants)) ?> with payment access
      </p>

      <?php if (!$permReady): ?>
        <div class="alert alert-warning small">Payment Access is not set up yet. Run database/fixes/2026-11-19_user_permissions.sql in phpMyAdmin once.</div>
      <?php endif; ?>

      <!-- Filters -->
      <form method="GET" class="row g-2 mb-2">
        <div class="col-sm-6 col-md-3">
          <select name="position" class="form-select" onchange="this.form.submit()">
            <option value="">All positions</option>
            <?php foreach ($positions as $v => $label): ?>
              <option value="<?= $v ?>" <?= $fPosition === $v ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-md-3">
          <select name="status" class="form-select" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $fStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
        <?php if (($_GET['search'] ?? '') !== ''): ?><input type="hidden" name="search" value="<?= e($_GET['search']) ?>"><?php endif; ?>
      </form>

      <?php table_search($staff, 'Search name or OSCA ID...'); ?>
      <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th></th>
            <th>Name</th>
            <th>OSCA ID</th>
            <th>Position</th>
            <th>Chapter</th>
            <th>Mobile</th>
            <th>Status</th>
            <th>Registered</th>
            <th title="Lets a staff member use the treasurer's payment pages while the treasurer is absent">Payment Access</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($staff->num_rows > 0): ?>
          <?php while ($row = $staff->fetch_assoc()):
            $pos  = strtolower(trim($row['position'] ?? ''));
            $st   = strtolower(trim($row['status'] ?? ''));
            $name = trim(preg_replace('/\s+/', ' ', $row['first_name'] . ' ' . $row['last_name']));
            $editData = [
              'ref'          => url_token('user', $row['id']),
              'self'         => (int) $row['id'] === $me,
              'first_name'   => $row['first_name'],
              'middle_name'  => $row['middle_name'],
              'last_name'    => $row['last_name'],
              'osca_id'      => $row['osca_id'],
              'chapter'      => $row['chapter_code'] ?: $row['chapter'],
              'position'     => $pos,
              'status'       => ucfirst($st),
              'account'      => $row['account'],
              'mobileno'     => $row['mobileno'],
              'birth_date'   => $row['birth_date'],
              'civil_status' => strtolower((string) $row['civil_status']),
              'place_birth'  => $row['place_birth'],
            ]; ?>
            <tr>
              <td><img src="<?= e(avatar_url($row['id'])) ?>" alt="" class="rounded-circle" style="width:32px;height:32px;object-fit:cover;" loading="lazy"></td>
              <td><?= e(trim(preg_replace('/\s+/', ' ', $row['last_name'] . ', ' . $row['first_name'] . ' ' . $row['middle_name']))) ?></td>
              <td><?= e($row['osca_id']) ?></td>
              <td><span class="badge bg-<?= $positionTag[$pos] ?? 'secondary' ?>"><?= e(ucfirst($pos ?: '—')) ?></span></td>
              <td><?= e($row['chapter_name'] ?: ($row['chapter'] ?: '—')) ?></td>
              <td class="small"><?= e($row['mobileno'] ?: '—') ?></td>
              <td><span class="badge bg-<?= $statusTag[$st] ?? 'secondary' ?>"><?= e(ucfirst($st ?: '—')) ?></span></td>
              <td class="small"><?= e($row['date_registration'] ? date('M d, Y', strtotime($row['date_registration'])) : '—') ?></td>
              <td>
                <?php if ($pos === 'staff'): $grant = $paymentGrants[(int) $row['id']] ?? null; ?>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input perm-toggle" type="checkbox" role="switch"
                           data-user="<?= (int) $row['id'] ?>" data-name="<?= e($name) ?>"
                           <?= $grant ? 'checked' : '' ?> <?= $permReady ? '' : 'disabled' ?>>
                    <label class="form-check-label small"><?= $grant ? 'On' : 'Off' ?></label>
                  </div>
                  <?php if ($grant): ?>
                    <div class="small text-muted">since <?= e(date('M d, g:i A', strtotime($grant['granted_at']))) ?><?= $grant['granted_by_name'] ? ' by ' . e($grant['granted_by_name']) : '' ?></div>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-muted small">—</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap">
                <a href="<?= e(page_link('view_user', 'user', $row['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> View</a>
                <button type="button" class="btn btn-sm btn-outline-secondary edit-staff" data-staff="<?= e(json_encode($editData)) ?>">
                  <i class="bi bi-pencil"></i> Edit
                </button>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="10" class="text-center text-muted py-4">No staff members found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      </div>
      <?php table_pagination($staff, 'staff'); ?>

    </div>
  </div>
</section>

<!-- ===========================
     REGISTER MODAL
=========================== -->
<div class="modal fade" id="registerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <form id="registerForm" method="POST">
        <div class="modal-header">
          <h5 class="modal-title">Register Staff Member</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="row g-3">

            <?php include __DIR__ . '/../templates/photo_capture.php'; ?>

            <div class="col-md-4">
              <label class="form-label">First Name</label>
              <input type="text" name="first_name" data-rule="name" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Middle Name</label>
              <input type="text" name="middle_name" data-rule="name" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Last Name</label>
              <input type="text" name="last_name" data-rule="name" class="form-control" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Chapter</label>
              <select name="chapter" class="form-select" required>
                <option value="">Select Chapter</option>
                <?php foreach ($chapters as $c): ?>
                  <option value="<?= e($c['chapter_code']) ?>"><?= e($c['chapter_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">OSCA ID</label>
              <input type="text" name="osca_id" data-rule="osca" class="form-control" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Birth Date</label>
              <input type="date" name="birth_date" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Civil Status</label>
              <select name="civil_status" class="form-select" required>
                <option value="">Select status</option>
                <option value="single">Single</option>
                <option value="married">Married</option>
                <option value="widowed">Widowed</option>
                <option value="separated">Separated</option>
                <option value="divorced">Divorced</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Place of Birth</label>
              <input type="text" name="place_birth" data-rule="text" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Pensioner</label>
              <select name="pensioner" class="form-select">
                <option value="">Select</option>
                <option value="yes">Yes</option>
                <option value="no">No</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Pension Details</label>
              <input type="text" name="pension_details" data-rule="text" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Date of Registration</label>
              <input type="datetime-local" name="date_registration" class="form-control">
            </div>

            <div class="col-md-6">
              <label class="form-label">Position</label>
              <select name="position" class="form-select" required>
                <option value="">Select position</option>
                <?php foreach ($positions as $v => $label): ?>
                  <option value="<?= $v ?>"><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Account Type</label>
              <select name="account" class="form-select">
                <option value="">Select type</option>
                <option value="Associate">Associate</option>
                <option value="Regular">Regular</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select name="status" class="form-select">
                <option value="">Select status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Mobile Number</label>
              <input type="text" name="mobileno" data-rule="mobile" class="form-control">
            </div>

            <div class="col-md-6">
              <label class="form-label">Password</label>
              <input type="password" name="password" class="form-control" required>
            </div>

          </div>
          <div id="registerResponse" class="mt-3"></div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Register</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ===========================
     EDIT MODAL
=========================== -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <form id="editForm" method="POST" novalidate>
        <input type="hidden" name="ref">
        <div class="modal-header">
          <h5 class="modal-title">Edit Staff Member</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">First Name</label>
              <input type="text" name="first_name" data-rule="name" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Middle Name</label>
              <input type="text" name="middle_name" data-rule="name" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Last Name</label>
              <input type="text" name="last_name" data-rule="name" class="form-control" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Chapter</label>
              <select name="chapter" class="form-select">
                <option value="">— None —</option>
                <?php foreach ($chapters as $c): ?>
                  <option value="<?= e($c['chapter_code']) ?>"><?= e($c['chapter_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">OSCA ID</label>
              <input type="text" name="osca_id" data-rule="osca" class="form-control" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Position</label>
              <select name="position" class="form-select" required>
                <?php foreach ($positions as $v => $label): ?>
                  <option value="<?= $v ?>"><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select name="status" class="form-select" required>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
              </select>
            </div>
            <div class="col-12 small text-muted d-none" id="editSelfNote">
              You cannot change your own position or status.
            </div>

            <div class="col-md-6">
              <label class="form-label">Account Type</label>
              <select name="account" class="form-select">
                <option value="">—</option>
                <option value="Associate">Associate</option>
                <option value="Regular">Regular</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Mobile Number</label>
              <input type="text" name="mobileno" data-rule="mobile" class="form-control">
            </div>

            <div class="col-md-6">
              <label class="form-label">Birth Date</label>
              <input type="date" name="birth_date" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Civil Status</label>
              <select name="civil_status" class="form-select">
                <option value="">—</option>
                <option value="single">Single</option>
                <option value="married">Married</option>
                <option value="widowed">Widowed</option>
                <option value="separated">Separated</option>
                <option value="divorced">Divorced</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Place of Birth</label>
              <input type="text" name="place_birth" data-rule="text" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">New Password</label>
              <input type="password" name="password" class="form-control" autocomplete="new-password" placeholder="Leave blank to keep current">
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$stmt->close();
$conn->close();

$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>

<script src="transaction/js/staff_registration.js"></script>
<script src="transaction/js/staff_edit.js"></script>
<script src="../assets/js/input_rules.js"></script>
<script>
// Payment Access switch: give / remove the treasurer's payment pages for a staff member
document.addEventListener('change', async (event) => {
  const sw = event.target.closest('.perm-toggle');
  if (!sw) return;
  const on = sw.checked, label = sw.parentElement.querySelector('.form-check-label');
  const name = sw.dataset.name.replace(/[<>&"]/g, '');
  const ask = await Swal.fire({
    icon: 'question',
    title: on ? 'Give payment access?' : 'Remove payment access?',
    html: on ? '<b>' + name + '</b> will be able to take walk-in payments, record membership fees and confirm cashless payments while the treasurer is absent.'
             : '<b>' + name + '</b> will no longer see the treasurer payment pages.',
    showCancelButton: true, confirmButtonText: on ? 'Give access' : 'Remove access', confirmButtonColor: on ? '#198754' : '#dc3545',
  });
  if (!ask.isConfirmed) { sw.checked = !on; return; }
  sw.disabled = true;
  try {
    const res = await fetch('transaction/php/toggle_permission.php', {
      method: 'POST', body: new URLSearchParams({ user_id: sw.dataset.user, permission: 'payments', enabled: on ? '1' : '0' }),
    });
    const data = await res.json();
    if (data.status !== 'success') throw new Error(data.message);
    label.textContent = data.enabled ? 'On' : 'Off';
    Swal.fire({ icon: 'success', title: data.message, timer: 1800, showConfirmButton: false }).then(() => location.reload());
  } catch (e) {
    sw.checked = !on;
    Swal.fire('Not changed', e.message || 'Network error. Please try again.', 'error');
  } finally {
    sw.disabled = false;
  }
});
</script>
