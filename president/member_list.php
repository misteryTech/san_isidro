<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
ob_start();
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/paginate.php';

/* Filters (kept when searching / paging) */
$fAccount = in_array($_GET['account'] ?? '', ['Regular', 'Associate'], true) ? $_GET['account'] : '';
$fStatus  = in_array($_GET['status'] ?? '', ['active', 'inactive', 'deceased'], true) ? $_GET['status'] : '';
$fChapter = trim($_GET['chapter'] ?? '');

$where  = ["u.position = 'member'"];
$params = [];
$types  = '';
if ($fAccount === 'Regular')   { $where[] = "u.account = 'Regular'"; }
if ($fAccount === 'Associate') { $where[] = "(u.account IS NULL OR u.account <> 'Regular')"; }
if ($fStatus !== '')           { $where[] = "LOWER(u.status) = ?"; $params[] = $fStatus; $types .= 's'; }
if ($fChapter !== '')          { $where[] = "u.chapter = ?"; $params[] = $fChapter; $types .= 's'; }

$stmt = $conn->prepare("
    SELECT u.id, u.osca_id, u.first_name, u.middle_name, u.last_name, u.account, u.status, u.chapter, u.date_registration,
           (SELECT c.chapter_name FROM chapters c WHERE c.chapter_code = u.chapter OR c.chapter_name = u.chapter LIMIT 1) AS chapter_name
    FROM user_table u
    WHERE " . implode(' AND ', $where) . "
    ORDER BY u.last_name, u.first_name");
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$members = paginate($stmt->get_result());

$chapters = $conn->query("SELECT chapter_code, chapter_name FROM chapters ORDER BY chapter_name")->fetch_all(MYSQLI_ASSOC);
$totals   = $conn->query("SELECT COUNT(*) total,
                                 SUM(account = 'Regular') regular,
                                 SUM(LOWER(status) = 'deceased') deceased
                          FROM user_table WHERE position = 'member'")->fetch_assoc();
$statusTag = ['active' => 'success', 'inactive' => 'secondary', 'deceased' => 'dark'];
?>

<section class="section">
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Member List <span>| all registered members</span></h5>
      <p class="small text-muted">
        <?= number_format($totals['total']) ?> members &middot; <?= number_format($totals['regular']) ?> Regular &middot;
        <?= number_format($totals['total'] - $totals['regular']) ?> Associate &middot; <?= number_format($totals['deceased']) ?> deceased
      </p>

      <!-- Filters -->
      <form method="GET" class="row g-2 mb-2">
        <div class="col-sm-4 col-md-3">
          <select name="account" class="form-select" onchange="this.form.submit()">
            <option value="">All accounts</option>
            <option value="Regular" <?= $fAccount === 'Regular' ? 'selected' : '' ?>>Regular</option>
            <option value="Associate" <?= $fAccount === 'Associate' ? 'selected' : '' ?>>Associate</option>
          </select>
        </div>
        <div class="col-sm-4 col-md-3">
          <select name="status" class="form-select" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'deceased' => 'Deceased'] as $v => $label): ?>
              <option value="<?= $v ?>" <?= $fStatus === $v ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-4 col-md-4">
          <select name="chapter" class="form-select" onchange="this.form.submit()">
            <option value="">All chapters</option>
            <?php foreach ($chapters as $c): ?>
              <option value="<?= e($c['chapter_code']) ?>" <?= $fChapter === $c['chapter_code'] ? 'selected' : '' ?>><?= e($c['chapter_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if (($_GET['search'] ?? '') !== ''): ?><input type="hidden" name="search" value="<?= e($_GET['search']) ?>"><?php endif; ?>
      </form>

      <?php table_search($members, 'Search name or OSCA ID...'); ?>
      <table class="table">
        <thead>
          <tr>
            <th></th>
            <th>Name</th>
            <th>OSCA ID</th>
            <th>Chapter</th>
            <th>Account</th>
            <th>Status</th>
            <th>Registered</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($members->num_rows > 0): ?>
          <?php while ($m = $members->fetch_assoc()): $st = strtolower(trim($m['status'] ?? '')); ?>
            <tr>
              <td><img src="<?= e(avatar_url($m['id'])) ?>" alt="" class="rounded-circle" style="width:32px;height:32px;object-fit:cover;" loading="lazy"></td>
              <td><?= e(trim(preg_replace('/\s+/', ' ', $m['last_name'] . ', ' . $m['first_name'] . ' ' . $m['middle_name']))) ?></td>
              <td><?= e($m['osca_id']) ?></td>
              <td><?= e($m['chapter_name'] ?: ($m['chapter'] ?: '—')) ?></td>
              <td><span class="badge bg-<?= ($m['account'] ?? '') === 'Regular' ? 'primary' : 'secondary' ?>"><?= e($m['account'] ?: 'Associate') ?></span></td>
              <td><span class="badge bg-<?= $statusTag[$st] ?? 'secondary' ?>"><?= e(ucfirst($st ?: '—')) ?></span></td>
              <td class="small"><?= e($m['date_registration'] ? date('M d, Y', strtotime($m['date_registration'])) : '—') ?></td>
              <td><a href="<?= e(page_link('view_user', 'user', $m['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> View</a></td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="8" class="text-center text-muted py-3">No members found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      <?php table_pagination($members, 'members'); ?>
    </div>
  </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
