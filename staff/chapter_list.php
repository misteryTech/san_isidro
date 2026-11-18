<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('staff');
ob_start();
require_once __DIR__ . '/../database/connection.php';

/* Search & Pagination config */
$search      = trim($_GET['search'] ?? '');
$perPage     = 10;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset      = ($currentPage - 1) * $perPage;

/* Total count for pagination (with search) */
$countStmt = $conn->prepare("
    SELECT COUNT(*) FROM chapters
    WHERE chapter_code LIKE ? OR chapter_name LIKE ?
");
$searchParam = "%$search%";
$countStmt->bind_param("ss", $searchParam, $searchParam);
$countStmt->execute();
$totalRows  = $countStmt->get_result()->fetch_row()[0];
$totalPages = ceil($totalRows / $perPage);

/* Clamp currentPage to valid range */
$currentPage = min($currentPage, max(1, $totalPages));
$offset      = ($currentPage - 1) * $perPage;

/* Fetch paginated + filtered chapters */
$chapters = [];
$stmt = $conn->prepare("
    SELECT id, chapter_code, chapter_name, created_at,
           (SELECT COUNT(*) FROM user_table u
             WHERE u.position = 'member' AND (u.chapter = chapters.chapter_code OR u.chapter = chapters.chapter_name)) AS member_count
    FROM chapters
    WHERE chapter_code LIKE ? OR chapter_name LIKE ?
    ORDER BY chapter_name ASC
    LIMIT ? OFFSET ?
");
$stmt->bind_param("ssii", $searchParam, $searchParam, $perPage, $offset);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $chapters[] = $row;
}
?>

<section class="section">
  <div class="row">
    <div class="col-lg-12">
      <div class="card">
        <div class="card-body">

          <h5 class="card-title">Chapters</h5>
          <?php
            // Overall member numbers for the summary line
            $memberTotal = (int) $conn->query("SELECT COUNT(*) c FROM user_table WHERE position = 'member'")->fetch_assoc()['c'];
            $noChapter   = (int) $conn->query("SELECT COUNT(*) c FROM user_table u WHERE u.position = 'member'
                AND NOT EXISTS (SELECT 1 FROM chapters ch WHERE ch.chapter_code = u.chapter OR ch.chapter_name = u.chapter)")->fetch_assoc()['c'];
          ?>
          <p class="small text-muted"><?= number_format($memberTotal) ?> registered members<?= $noChapter ? ' &middot; ' . $noChapter . ' without a chapter' : '' ?></p>

          <!-- Toolbar -->
          <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">

            <!-- Search -->
            <form method="GET" class="d-flex gap-2" style="max-width: 400px; width: 100%;">
              <input
                type="text"
                name="search"
                class="form-control"
                placeholder="Search by code or name…"
                value="<?= htmlspecialchars($search) ?>"
              >
              <button type="submit" class="btn btn-outline-primary">Search</button>
              <?php if ($search): ?>
                <a href="?" class="btn btn-outline-secondary">Clear</a>
              <?php endif; ?>
            </form>

            <!-- Add Chapter -->
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#chapterModal"
                    onclick="resetModal()">
              Add Chapter
            </button>

          </div>

          <!-- Search result info -->
          <?php if ($search): ?>
            <p class="text-muted small mb-2">
              Showing results for: <strong><?= htmlspecialchars($search) ?></strong>
              — <?= $totalRows ?> record(s) found.
            </p>
          <?php endif; ?>

          <table class="table">
            <thead>
              <tr>
                <th>#</th>
                <th>Chapter Code</th>
                <th>Chapter Name</th>
                <th>Members</th>
                <th>Date Created</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($chapters): ?>
              <?php foreach ($chapters as $i => $c): ?>
                <tr>
                  <td><?= $offset + $i + 1 ?></td>
                  <td><?= htmlspecialchars($c['chapter_code']) ?></td>
                  <td><?= htmlspecialchars($c['chapter_name']) ?></td>
                  <td class="text-nowrap">
                    <span class="badge bg-<?= $c['member_count'] ? 'primary' : 'secondary' ?> me-1"><?= (int) $c['member_count'] ?></span>
                    <button type="button" class="btn btn-sm btn-outline-primary chapter-members"
                            data-ref="<?= e(url_token('chapter', $c['id'])) ?>" data-name="<?= e($c['chapter_name']) ?>" <?= $c['member_count'] ? '' : 'disabled' ?>>
                      <i class="bi bi-people"></i> View
                    </button>
                  </td>
                  <td><?= date('M d, Y', strtotime($c['created_at'])) ?></td>
                  <td>
                    <button class="btn btn-sm btn-warning"
                      onclick="editChapter(
                        '<?= $c['id'] ?>',
                        '<?= htmlspecialchars($c['chapter_code'], ENT_QUOTES) ?>',
                        '<?= htmlspecialchars($c['chapter_name'], ENT_QUOTES) ?>'
                      )">
                      Edit
                    </button>
                    <button class="btn btn-sm btn-danger"
                      onclick="deleteChapter(<?= $c['id'] ?>)">
                      Delete
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" class="text-center text-muted py-3">
                  <?= $search ? 'No chapters matched your search.' : 'No chapters found.' ?>
                </td>
              </tr>
            <?php endif; ?>
            </tbody>
          </table>

          <!-- Pagination -->
          <?php if ($totalPages > 1): ?>
          <nav aria-label="Chapter pagination">
            <ul class="pagination justify-content-end mb-0">

              <!-- Previous -->
              <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $currentPage - 1 ?>&search=<?= urlencode($search) ?>">
                  &laquo; Prev
                </a>
              </li>

              <!-- Page numbers -->
              <?php
                $start = max(1, $currentPage - 2);
                $end   = min($totalPages, $currentPage + 2);
              ?>

              <?php if ($start > 1): ?>
                <li class="page-item">
                  <a class="page-link" href="?page=1&search=<?= urlencode($search) ?>">1</a>
                </li>
                <?php if ($start > 2): ?>
                  <li class="page-item disabled"><span class="page-link">…</span></li>
                <?php endif; ?>
              <?php endif; ?>

              <?php for ($p = $start; $p <= $end; $p++): ?>
                <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                  <a class="page-link" href="?page=<?= $p ?>&search=<?= urlencode($search) ?>"><?= $p ?></a>
                </li>
              <?php endfor; ?>

              <?php if ($end < $totalPages): ?>
                <?php if ($end < $totalPages - 1): ?>
                  <li class="page-item disabled"><span class="page-link">…</span></li>
                <?php endif; ?>
                <li class="page-item">
                  <a class="page-link" href="?page=<?= $totalPages ?>&search=<?= urlencode($search) ?>"><?= $totalPages ?></a>
                </li>
              <?php endif; ?>

              <!-- Next -->
              <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $currentPage + 1 ?>&search=<?= urlencode($search) ?>">
                  Next &raquo;
                </a>
              </li>

            </ul>
          </nav>

          <!-- Page info -->
          <p class="text-muted small mt-2 text-end">
            Showing <?= $totalRows > 0 ? $offset + 1 : 0 ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= $totalRows ?> chapters
          </p>
          <?php endif; ?>

        </div>
      </div>
    </div>
  </div>
</section>

<!-- ADD / EDIT MODAL -->
<div class="modal fade" id="chapterModal" tabindex="-1">
  <div class="modal-dialog">
    <form id="chapterForm">
      <input type="hidden" name="id" id="chapter_id">

      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalTitle">Add Chapter</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Chapter Code</label>
            <input type="text" class="form-control" name="chapter_code" id="chapter_code" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Chapter Name</label>
            <input type="text" class="form-control" name="chapter_name" id="chapter_name" required>
          </div>

          <div id="chapterMessage" class="alert d-none"></div>
        </div>

        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Save</button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>

<script>
const modal = new bootstrap.Modal(document.getElementById('chapterModal'));

function resetModal() {
  document.getElementById('modalTitle').innerText = 'Add Chapter';
  document.getElementById('chapter_id').value = '';
  document.getElementById('chapter_code').value = '';
  document.getElementById('chapter_name').value = '';
  document.getElementById('chapterMessage').classList.add('d-none');
}

function editChapter(id, code, name) {
  document.getElementById('modalTitle').innerText = 'Edit Chapter';
  document.getElementById('chapter_id').value = id;
  document.getElementById('chapter_code').value = code;
  document.getElementById('chapter_name').value = name;
  document.getElementById('chapterMessage').classList.add('d-none');
  modal.show();
}

function deleteChapter(id) {
  if (!confirm('Delete this chapter?')) return;

  fetch('transaction/php/chapter_handler.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: 'action=delete&id=' + id
  })
  .then(res => res.json())
  .then(data => {
    alert(data.message);
    if (data.status === 'success') location.reload();
  });
}

document.getElementById('chapterForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  formData.append('action', 'save');

  fetch('transaction/php/chapter_handler.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    const msg = document.getElementById('chapterMessage');
    msg.classList.remove('d-none', 'alert-success', 'alert-danger');
    msg.classList.add(data.status === 'success' ? 'alert-success' : 'alert-danger');
    msg.textContent = data.message;

    if (data.status === 'success') {
      setTimeout(() => location.reload(), 600);
    }
  });
});
</script>

<!-- Members of a chapter -->
<div class="modal fade" id="chapterMembersModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-people"></i> <span id="cmTitle">Members</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="text" id="cmSearch" class="form-control mb-2" placeholder="Search name or OSCA ID...">
        <p class="small text-muted mb-2" id="cmCount"></p>
        <table class="table table-sm">
          <thead><tr><th>#</th><th>Name</th><th>OSCA ID</th><th>Account</th><th>Status</th><th>Registered</th><th></th></tr></thead>
          <tbody id="cmBody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<script>
// "View" in the Members column: who is registered to that chapter
(() => {
  const modalEl = document.getElementById('chapterMembersModal');
  const body = document.getElementById('cmBody'), count = document.getElementById('cmCount'), search = document.getElementById('cmSearch');
  let members = [];

  const cell = (tr, text) => { const td = document.createElement('td'); td.textContent = text; tr.appendChild(td); return td; };
  const render = () => {
    const q = search.value.trim().toLowerCase();
    const list = q ? members.filter(m => (m.name + ' ' + m.osca_id).toLowerCase().includes(q)) : members;
    body.innerHTML = '';
    list.forEach((m, i) => {
      const tr = document.createElement('tr');
      cell(tr, i + 1); cell(tr, m.name); cell(tr, m.osca_id);
      const acc = cell(tr, ''); const b = document.createElement('span');
      b.className = 'badge bg-' + (m.account === 'Regular' ? 'success' : 'secondary'); b.textContent = m.account; acc.appendChild(b);
      cell(tr, m.status); cell(tr, m.registered);
      const act = cell(tr, ''); const a = document.createElement('a');
      a.href = m.profile; a.className = 'btn btn-sm btn-outline-secondary'; a.textContent = 'Profile'; act.appendChild(a);
      body.appendChild(tr);
    });
    if (!list.length) { const tr = document.createElement('tr'); const td = cell(tr, q ? 'No member matches your search.' : 'No members in this chapter.'); td.colSpan = 7; td.className = 'text-center text-muted'; body.appendChild(tr); }
    count.textContent = q ? list.length + ' of ' + members.length + ' members' : members.length + ' member' + (members.length === 1 ? '' : 's');
  };

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.chapter-members');
    if (!btn) return;
    document.getElementById('cmTitle').textContent = btn.dataset.name;
    members = []; search.value = ''; count.textContent = '';
    body.innerHTML = '<tr><td colspan="7" class="text-center py-4"><div class="spinner-border text-primary"></div></td></tr>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    try {
      const data = await fetch('transaction/php/chapter_members.php?ref=' + encodeURIComponent(btn.dataset.ref)).then(r => r.json());
      if (data.status !== 'success') throw new Error(data.message);
      members = data.members;
      render();
    } catch (err) {
      body.innerHTML = '';
      const tr = document.createElement('tr'); const td = cell(tr, err.message || 'Could not load the members.'); td.colSpan = 7; td.className = 'text-danger'; body.appendChild(tr);
    }
  });
  search.addEventListener('input', render);
})();
</script>
