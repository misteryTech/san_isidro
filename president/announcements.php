<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
ob_start();
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/announcements.php';

$ready = announcements_ready($conn);
$posts = [];
$edit  = null;
if ($ready) {
    $posts = $conn->query("SELECT * FROM announcements ORDER BY is_pinned DESC, created_at DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
    $editId = (int) ($_GET['edit'] ?? 0);
    foreach ($posts as $p) {
        if ((int) $p['id'] === $editId) {
            $edit = $p;
        }
    }
}
$f = $edit ?? ['id' => '', 'title' => '', 'body' => '', 'attachment' => null, 'audience' => 'all',
               'status' => 'published', 'is_pinned' => 0, 'show_from' => '', 'show_until' => ''];
?>
<section class="section">
  <?php foreach (['success_message' => 'success', 'error_message' => 'danger'] as $key => $color): if (!empty($_SESSION[$key])): ?>
    <div class="alert alert-<?= $color ?> alert-dismissible fade show">
      <?= e($_SESSION[$key]) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php unset($_SESSION[$key]); endif; endforeach; ?>

  <?php if (!$ready): ?>
    <div class="alert alert-warning">
      <strong>Announcements are not set up yet.</strong>
      Run <code>database/fixes/2026-12-26_announcements.sql</code> once in phpMyAdmin (SQL tab), then reload this page.
    </div>
  <?php else: ?>
  <div class="row">
    <!-- ===== Form ===== -->
    <div class="col-lg-5">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title"><?= $edit ? 'Edit post' : 'New post' ?> <span>| shown on the dashboards</span></h5>

          <form method="POST" action="transaction/php/announcement_save.php" enctype="multipart/form-data" id="postForm" class="needs-validation" novalidate>
            <input type="hidden" name="id" value="<?= e($f['id']) ?>">

            <div class="mb-3">
              <label class="form-label" for="title">Title <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="title" name="title" maxlength="150" required value="<?= e($f['title']) ?>" placeholder="e.g. General assembly on January 10">
              <div class="invalid-feedback">Title is required.</div>
            </div>

            <div class="mb-3">
              <label class="form-label" for="body">Message <span class="text-danger">*</span></label>
              <textarea class="form-control" id="body" name="body" rows="6" maxlength="5000" required placeholder="What do members need to know?"><?= e($f['body']) ?></textarea>
              <div class="invalid-feedback">Message is required.</div>
            </div>

            <div class="mb-3">
              <label class="form-label" for="attachment">Picture or PDF <small class="text-muted">(optional, JPG/PNG/WEBP/PDF, up to 5 MB)</small></label>
              <?php if ($f['attachment']): ?>
                <div class="border rounded p-2 mb-2 d-flex align-items-center gap-2">
                  <?php if (announce_is_image($f['attachment'])): ?>
                    <img src="<?= e(announce_file_url($f['attachment'])) ?>" alt="" style="height:60px;width:90px;object-fit:cover;" class="rounded">
                  <?php else: ?>
                    <a href="<?= e(announce_file_url($f['attachment'])) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf fs-3"></i> Current PDF</a>
                  <?php endif; ?>
                  <div class="form-check ms-auto">
                    <input class="form-check-input" type="checkbox" name="remove_attachment" value="1" id="remove_attachment">
                    <label class="form-check-label small" for="remove_attachment">Remove</label>
                  </div>
                </div>
                <div class="small text-muted mb-1">Choosing a new file replaces the current one.</div>
              <?php endif; ?>
              <input type="file" class="form-control" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
              <img id="attachPreview" alt="" class="img-fluid rounded mt-2 d-none" style="max-height:180px;">
            </div>

            <div class="row g-2 mb-3">
              <div class="col-sm-6">
                <label class="form-label" for="audience">Who can see it</label>
                <select class="form-select" id="audience" name="audience">
                  <?php foreach (ANNOUNCE_AUDIENCES as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $f['audience'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                  <option value="published" <?= $f['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                  <option value="hidden" <?= $f['status'] === 'hidden' ? 'selected' : '' ?>>Hidden (draft)</option>
                </select>
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="show_from">Show from <small class="text-muted">(optional)</small></label>
                <input type="date" class="form-control" id="show_from" name="show_from" value="<?= e($f['show_from']) ?>">
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="show_until">Show until <small class="text-muted">(optional)</small></label>
                <input type="date" class="form-control" id="show_until" name="show_until" value="<?= e($f['show_until']) ?>">
              </div>
            </div>

            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" name="is_pinned" value="1" id="is_pinned" <?= $f['is_pinned'] ? 'checked' : '' ?>>
              <label class="form-check-label" for="is_pinned">Pin to the top</label>
            </div>

            <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> <?= $edit ? 'Save changes' : 'Post' ?></button>
            <?php if ($edit): ?><a href="announcements" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
          </form>
        </div>
      </div>
    </div>

    <!-- ===== List ===== -->
    <div class="col-lg-7">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">All posts <span>| <?= count($posts) ?></span></h5>
          <?php if (!$posts): ?>
            <p class="text-muted text-center py-4">Nothing posted yet.</p>
          <?php endif; ?>

          <?php foreach ($posts as $p): [$state, $color] = announce_state($p); ?>
            <div class="border rounded p-3 mb-3 <?= $edit && $edit['id'] === $p['id'] ? 'border-primary' : '' ?>">
              <div class="d-flex gap-3">
                <?php if (announce_is_image($p['attachment'])): ?>
                  <img src="<?= e(announce_file_url($p['attachment'])) ?>" alt="" class="rounded flex-shrink-0" style="width:96px;height:72px;object-fit:cover;">
                <?php elseif ($p['attachment']): ?>
                  <i class="bi bi-file-earmark-pdf fs-1 text-danger flex-shrink-0"></i>
                <?php endif; ?>
                <div class="flex-grow-1" style="min-width:0;">
                  <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                    <?php if ($p['is_pinned']): ?><i class="bi bi-pin-angle-fill text-danger" title="Pinned"></i><?php endif; ?>
                    <strong><?= e($p['title']) ?></strong>
                    <span class="badge bg-<?= $color ?>"><?= e($state) ?></span>
                    <span class="badge bg-light text-dark border"><?= e(ANNOUNCE_AUDIENCES[$p['audience']] ?? $p['audience']) ?></span>
                  </div>
                  <div class="small text-muted text-truncate"><?= e(mb_strimwidth(str_replace("\n", ' ', $p['body']), 0, 140, '…')) ?></div>
                  <div class="small text-muted mt-1">
                    Posted <?= e(date('M d, Y g:i A', strtotime($p['created_at']))) ?> by <?= e($p['created_by']) ?>
                    <?php if ($p['show_from'] || $p['show_until']): ?>
                      · Showing <?= $p['show_from'] ? 'from ' . e(date('M d, Y', strtotime($p['show_from']))) : '' ?>
                      <?= $p['show_until'] ? 'until ' . e(date('M d, Y', strtotime($p['show_until']))) : '' ?>
                    <?php endif; ?>
                    <?php if ($p['updated_at']): ?><br>Last changed <?= e(date('M d, Y g:i A', strtotime($p['updated_at']))) ?> by <?= e($p['updated_by']) ?><?php endif; ?>
                  </div>
                </div>
              </div>
              <div class="d-flex flex-wrap gap-1 mt-2">
                <a href="announcements?edit=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Edit</a>
                <?php
                $quick = [
                    $p['status'] === 'published' ? ['hide', 'bi-eye-slash', 'Hide'] : ['publish', 'bi-eye', 'Publish'],
                    $p['is_pinned'] ? ['unpin', 'bi-pin', 'Unpin'] : ['pin', 'bi-pin-angle', 'Pin'],
                    ['delete', 'bi-trash', 'Delete'],
                ];
                foreach ($quick as [$act, $icon, $label]): ?>
                  <form method="POST" action="transaction/php/announcement_action.php" class="d-inline <?= $act === 'delete' ? 'js-delete' : '' ?>">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="action" value="<?= $act ?>">
                    <button class="btn btn-sm <?= $act === 'delete' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"><i class="bi <?= $icon ?>"></i> <?= $label ?></button>
                  </form>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</section>
<?php
$conn->close();
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
<script>
(function () {
  var form = document.getElementById('postForm');
  if (!form) return;

  form.addEventListener('submit', function (e) {
    if (!form.checkValidity()) {
      e.preventDefault();
      form.classList.add('was-validated');
      return;
    }
    var from = form.show_from.value, until = form.show_until.value;
    if (from && until && until < from) {
      e.preventDefault();
      Swal.fire('Check the dates', '"Show until" cannot be before "Show from".', 'warning');
    }
  });

  var file = document.getElementById('attachment'), preview = document.getElementById('attachPreview');
  file.addEventListener('change', function () {
    var f = file.files[0];
    if (f && f.size > 5 * 1024 * 1024) {
      Swal.fire('File too large', 'Please choose a file up to 5 MB.', 'warning');
      file.value = '';
      f = null;
    }
    if (f && /^image\//.test(f.type)) {
      preview.src = URL.createObjectURL(f);
      preview.classList.remove('d-none');
    } else {
      preview.classList.add('d-none');
    }
  });

  document.querySelectorAll('form.js-delete').forEach(function (del) {
    del.addEventListener('submit', function (e) {
      if (del.dataset.ok) return;
      e.preventDefault();
      Swal.fire({
        title: 'Delete this post?',
        text: 'It will be removed from every dashboard. This cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        confirmButtonText: 'Delete'
      }).then(function (r) {
        if (r.isConfirmed) { del.dataset.ok = '1'; del.submit(); }
      });
    });
  });
})();
</script>
