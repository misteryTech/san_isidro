<?php
/**
 * Dashboard card with the announcements this role should see.
 * Needs: $conn. Optional: $feedManage (true = show the "Manage posts" link).
 */
require_once __DIR__ . '/../includes/announcements.php';

$feedPosts  = announcements_for($conn, current_role(), 10);
$feedManage = !empty($feedManage);
?>
<div class="card announcements-feed">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center">
      <h5 class="card-title">Announcements <span>| latest posts</span></h5>
      <?php if ($feedManage): ?>
        <a href="announcements" class="btn btn-sm btn-primary"><i class="bi bi-megaphone"></i> Manage posts</a>
      <?php endif; ?>
    </div>

    <?php if (!$feedPosts): ?>
      <p class="text-muted text-center py-4 mb-0">
        No announcements right now.
        <?php if ($feedManage): ?><br><a href="announcements">Post the first one</a>.<?php endif; ?>
      </p>
    <?php else: ?>
      <div class="announcements-list">
        <?php foreach ($feedPosts as $i => $p): ?>
          <article class="<?= $i ? 'border-top pt-3 mt-3' : '' ?>">
            <?php if (announce_is_image($p['attachment'])): ?>
              <a href="<?= e(announce_file_url($p['attachment'])) ?>" target="_blank" rel="noopener">
                <img src="<?= e(announce_file_url($p['attachment'])) ?>" alt="" class="img-fluid rounded mb-2 w-100" style="max-height:320px;object-fit:cover;">
              </a>
            <?php endif; ?>
            <h6 class="fw-bold mb-1">
              <?php if ($p['is_pinned']): ?><i class="bi bi-pin-angle-fill text-danger" title="Pinned"></i><?php endif; ?>
              <?= e($p['title']) ?>
            </h6>
            <div class="small text-muted mb-2">
              <?= e(date('M d, Y', strtotime($p['show_from'] ?: $p['created_at']))) ?>
              <?php if ($p['audience'] !== 'all'): ?> · <?= e(ANNOUNCE_AUDIENCES[$p['audience']] ?? '') ?><?php endif; ?>
            </div>
            <div class="mb-1" style="white-space:pre-line;"><?= e($p['body']) ?></div>
            <?php if ($p['attachment'] && !announce_is_image($p['attachment'])): ?>
              <a href="<?= e(announce_file_url($p['attachment'])) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary mt-1">
                <i class="bi bi-file-earmark-pdf"></i> Open attached PDF
              </a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<style>.announcements-list{max-height:640px;overflow-y:auto;}</style>
