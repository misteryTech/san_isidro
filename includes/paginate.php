<?php
/**
 * Server-side search + paging for list tables (same behaviour as the
 * staff Chapter List): only the current page's rows are sent to the
 * browser, so the table never renders big and then shrinks.
 *
 * Usage:
 *   $result = paginate($stmt->get_result());        // or an array of rows
 *   table_search($result);                           // above the table
 *   while ($row = $result->fetch_assoc()) { ... }    // loop is unchanged
 *   table_pagination($result);                       // below the table
 *
 * URL: ?search=...&page=N   (other GET filters such as month/year are kept)
 */

class PagedResult implements IteratorAggregate, Countable
{
    public $num_rows;   // rows on this page (like mysqli_result::num_rows)
    public $total;      // rows matching the search, all pages
    public $page;
    public $pages;
    public $perPage;
    public $offset;     // rows before this page (for "#" counters)
    public $search;
    private $rows;
    private $pos = 0;

    public function __construct(array $rows, $total, $page, $pages, $perPage, $search)
    {
        $this->rows     = $rows;
        $this->num_rows = count($rows);
        $this->total    = $total;
        $this->page     = $page;
        $this->pages    = $pages;
        $this->perPage  = $perPage;
        $this->offset   = ($page - 1) * $perPage;
        $this->search   = $search;
    }

    public function fetch_assoc()        { return $this->rows[$this->pos++] ?? null; }
    public function data_seek($offset)   { $this->pos = (int) $offset; return true; }
    public function free()               {}
    public function close()              {}
    #[\ReturnTypeWillChange]
    public function getIterator()        { return new ArrayIterator($this->rows); }
    #[\ReturnTypeWillChange]
    public function count()              { return $this->num_rows; }
}

/** @param mysqli_result|array $source */
function paginate($source, $perPage = 10)
{
    $rows = is_array($source) ? array_values($source) : $source->fetch_all(MYSQLI_ASSOC);

    $search = trim($_GET['search'] ?? '');
    if ($search !== '') {
        $needle = mb_strtolower($search);
        $rows = array_values(array_filter($rows, function ($row) use ($needle) {
            $values = [];
            foreach ($row as $key => $value) {
                if (is_scalar($value) && stripos($key, 'password') === false) {
                    $values[] = $value;
                }
            }
            // Lets "Juan Dela Cruz" match even when columns are split.
            if (isset($row['first_name'])) {
                $values[] = $row['first_name'] . ' ' . ($row['last_name'] ?? '');
            }
            return mb_strpos(mb_strtolower(implode(' ', $values)), $needle) !== false;
        }));
    }

    $total = count($rows);
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);

    return new PagedResult(array_slice($rows, ($page - 1) * $perPage, $perPage), $total, $page, $pages, $perPage, $search);
}

/** Current URL with some query values changed (keeps month/year/etc.). */
function page_url(array $changes)
{
    $query = array_merge($_GET, $changes);
    foreach ($query as $k => $v) {
        if ($v === '' || $v === null) unset($query[$k]);
    }
    return '?' . http_build_query($query);
}

/** Search box above a table (same layout as Chapter List). */
function table_search(PagedResult $r, $placeholder = 'Search...')
{
    $keep = $_GET;
    unset($keep['search'], $keep['page']);
    ?>
    <form method="GET" class="d-flex gap-2 mb-3" style="max-width: 400px; width: 100%;">
      <?php foreach ($keep as $k => $v): if (is_scalar($v)): ?>
        <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
      <?php endif; endforeach; ?>
      <input type="text" name="search" class="form-control" placeholder="<?= e($placeholder) ?>" value="<?= e($r->search) ?>">
      <button type="submit" class="btn btn-outline-primary">Search</button>
      <?php if ($r->search !== ''): ?>
        <a href="<?= e(page_url(['search' => null, 'page' => null])) ?>" class="btn btn-outline-secondary">Clear</a>
      <?php endif; ?>
    </form>
    <?php if ($r->search !== ''): ?>
      <p class="text-muted small mb-2">
        Showing results for: <strong><?= e($r->search) ?></strong> — <?= $r->total ?> record(s) found.
      </p>
    <?php endif;
}

/** Pagination + "Showing x–y of z" below a table (same layout as Chapter List). */
function table_pagination(PagedResult $r, $noun = 'records')
{
    pagination_links($r->page, $r->pages, $r->total, $r->perPage, $noun);
}

/**
 * Compact pager: « Prev 1 … 6 7 8 … 161 Next »  and  "Showing 71–80 of 1,610".
 * For pages that page in SQL themselves (current page, page count, total rows).
 * Links keep the other URL filters (search, month, ...).
 */
function pagination_links($page, $pages, $total, $perPage, $noun = 'records')
{
    $page  = max(1, (int) $page);
    $pages = max(1, (int) $pages);
    $total = (int) $total;
    if ($total === 0) {
        return; // the page's own "No ... found" row is shown
    }
    if ($pages > 1):
        $start = max(1, $page - 2);
        $end   = min($pages, $page + 2);
        $link  = function ($p, $label = null, $active = false, $disabled = false) {
            $cls = 'page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '');
            echo '<li class="' . $cls . '"><a class="page-link" href="' . e(page_url(['page' => $p])) . '">' . ($label ?? $p) . '</a></li>';
        };
        ?>
        <nav aria-label="Table pagination">
          <ul class="pagination justify-content-end flex-wrap mb-0">
            <?php $link($page - 1, '&laquo; Prev', false, $page <= 1); ?>
            <?php if ($start > 1): $link(1); if ($start > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; endif; ?>
            <?php for ($p = $start; $p <= $end; $p++) $link($p, null, $p === $page); ?>
            <?php if ($end < $pages): if ($end < $pages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; $link($pages); endif; ?>
            <?php $link($page + 1, 'Next &raquo;', false, $page >= $pages); ?>
          </ul>
        </nav>
    <?php endif;
    $from = ($page - 1) * $perPage + 1;
    $to   = min($page * $perPage, $total);
    ?>
    <p class="text-muted small mt-2 text-end">
      Showing <?= number_format($from) ?>–<?= number_format($to) ?> of <?= number_format($total) ?> <?= e($noun) ?>
    </p>
    <?php
}
