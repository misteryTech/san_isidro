<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
ob_start();
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/backup.php';

[$progCount, $progBytes] = backup_size('program');
[$upCount, $upBytes]     = backup_size('uploads');
$dbRows = 0;
$dbTables = 0;
foreach ($conn->query("SHOW TABLE STATUS") as $t) {
    if (($t['Comment'] ?? '') === 'VIEW') continue;
    $dbTables++;
    $dbRows += (int) $conn->query("SELECT COUNT(*) FROM `" . str_replace('`', '``', $t['Name']) . "`")->fetch_row()[0];
}
$parts = [
    'database' => ['Database', "All $dbTables tables, " . number_format($dbRows) . ' rows (members, payments, claims, logs)', 'bi-database'],
    'uploads'  => ['Uploaded files', number_format($upCount) . ' files, ' . backup_human($upBytes) . ' (photos, receipts, claim documents)', 'bi-images'],
    'program'  => ['Program files', number_format($progCount) . ' files, ' . backup_human($progBytes) . ' (the system itself)', 'bi-code-square'],
];
$zipReady = class_exists('ZipArchive');
?>
<section class="section">
  <div class="row">
    <div class="col-lg-8">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">System Backup <span>| everything needed to move or restore the site</span></h5>

          <?php foreach (['success_message' => 'success', 'error_message' => 'danger'] as $key => $color): if (!empty($_SESSION[$key])): ?>
            <div class="alert alert-<?= $color ?>"><?= e($_SESSION[$key]) ?></div>
          <?php unset($_SESSION[$key]); endif; endforeach; ?>

          <?php if (!$zipReady): ?>
            <div class="alert alert-danger">This server cannot make zip files (the PHP zip extension is off).</div>
          <?php endif; ?>

          <form method="POST" action="transaction/php/backup_download.php" id="backupForm">
            <p class="mb-2">Include:</p>
            <?php foreach ($parts as $key => [$label, $detail, $icon]): ?>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="parts[]" value="<?= e($key) ?>" id="part_<?= e($key) ?>" checked>
                <label class="form-check-label" for="part_<?= e($key) ?>">
                  <i class="bi <?= e($icon) ?>"></i> <strong><?= e($label) ?></strong>
                  <div class="small text-muted"><?= e($detail) ?></div>
                </label>
              </div>
            <?php endforeach; ?>

            <div class="alert alert-warning small mt-3">
              The backup holds every member's personal data. Keep it private, never upload it to GitHub,
              and delete old copies. The database password is never included.
            </div>

            <div class="row g-2 align-items-end">
              <div class="col-sm-6">
                <label class="form-label" for="backupPassword">Your password</label>
                <input type="password" name="password" id="backupPassword" class="form-control" autocomplete="current-password" required>
              </div>
              <div class="col-sm-6">
                <button type="submit" class="btn btn-primary w-100" <?= $zipReady ? '' : 'disabled' ?>>
                  <i class="bi bi-download"></i> Download Backup
                </button>
              </div>
            </div>
            <p class="small text-muted mt-2 mb-0" id="backupWait" hidden>
              <span class="spinner-border spinner-border-sm"></span>
              Preparing the backup. This can take a minute; the download starts by itself.
            </p>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Put it on Hostinger</h5>
          <ol class="small ps-3 mb-0">
            <li>Create a database and user in hPanel.</li>
            <li>phpMyAdmin &gt; Import <code>database/san_isidro_database.sql</code> from the zip.</li>
            <li>File Manager: upload the zip to <code>public_html</code> and Extract.</li>
            <li>Copy <code>database/db_config.example.php</code> to <code>db_config.php</code> and enter the new database login.</li>
            <li>Delete the zip and the .sql file from the server.</li>
          </ol>
          <p class="small text-muted mt-2 mb-0">The same steps are in INSTALL-HOSTINGER.txt inside the zip.</p>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Recent Backups</h5>
          <?php $history = backup_history(); ?>
          <?php if (!$history): ?>
            <p class="small text-muted mb-0">No backups downloaded yet.</p>
          <?php else: ?>
            <ul class="list-unstyled small mb-0">
              <?php foreach ($history as $h): ?>
                <li class="mb-2">
                  <?= e(date('M j, Y g:i A', strtotime($h[0]))) ?> &middot; <?= e($h[3] ?? '') ?><br>
                  <span class="text-muted"><?= e($h[1] ?? '') ?> &middot; <?= e(str_replace('+', ', ', $h[2] ?? '')) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>
<script>
  // The page stays open while the zip downloads: show a note and re-enable for another try
  document.getElementById('backupForm').addEventListener('submit', (e) => {
    const form = e.target;
    if (!form.querySelector('[name="parts[]"]:checked')) {
      e.preventDefault();
      Swal.fire('Nothing selected', 'Choose at least one part to back up.', 'warning');
      return;
    }
    const btn = form.querySelector('[type=submit]');
    document.getElementById('backupWait').hidden = false;
    btn.disabled = true;
    setTimeout(() => { btn.disabled = false; form.password.value = ''; }, 8000);
  });
</script>
<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
