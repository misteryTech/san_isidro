<?php
/*
 * Chapter Report: per chapter, how many active members have paid a fee and how
 * many have not, with a chart and a table. Shared by president/ and treasurer/
 * (the including page checks the role).
 *
 *   GET fee   = membership | monthly | regional | mortuary
 *       year  = YYYY            (monthly, regional, mortuary)
 *       month = 1-12            (monthly)
 *       sort  = unpaid | rate | members | name
 *       show  = all | unpaid    (only chapters that still have unpaid members)
 */
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/../includes/fees.php';
ob_start();

// What "paid" means for each fee
$feeHelp = [
    'membership' => 'paid the one-time membership fee',
    'monthly'    => 'paid the monthly dues for the chosen month',
    'regional'   => 'paid the regional fee in the chosen year',
    'mortuary'   => 'made at least one mortuary contribution in the chosen year',
];

$fee   = isset(FEE_TYPES[$_GET['fee'] ?? '']) ? $_GET['fee'] : 'membership';
$year  = (int) ($_GET['year'] ?? date('Y'));
$year  = ($year >= 2000 && $year <= (int) date('Y') + 1) ? $year : (int) date('Y');
$month = (int) ($_GET['month'] ?? date('n'));
$month = ($month >= 1 && $month <= 12) ? $month : (int) date('n');
$sort  = in_array($_GET['sort'] ?? '', ['unpaid', 'rate', 'members', 'name'], true) ? $_GET['sort'] : 'unpaid';
$show  = ($_GET['show'] ?? '') === 'unpaid' ? 'unpaid' : 'all';

$table = FEE_TYPES[$fee]['table'];
$cols  = fee_columns($conn, $table);

/* ---------- Which payments count as "paid" for this fee and period ---------- */
$where  = '';
$period = '';
$params = [];
switch ($fee) {
    case 'membership':
        $where = "f.status = 'paid'";
        $period = 'All time';
        break;
    case 'monthly':
        if (strpos($cols['month'] ?? '', 'year') === 0) {          // before the receipts setup script: year only
            $where = "f.status = 'paid' AND f.month = ?";
            $params[] = (string) $year;
            $period = (string) $year;
        } else {
            $where = "f.status = 'paid' AND f.month = ?";
            $params[] = sprintf('%04d-%02d-01', $year, $month);
            $period = date('F Y', mktime(0, 0, 0, $month, 1, $year));
        }
        break;
    case 'regional':
        $when = isset($cols['paid_at']) ? 'COALESCE(f.paid_at, f.due_date)' : 'f.due_date';
        $where = "f.status = 'paid' AND YEAR($when) = ?";
        $params[] = $year;
        $period = (string) $year;
        break;
    case 'mortuary':
        $where = "LOWER(f.payment_status) = 'completed' AND YEAR(COALESCE(f.payment_date, f.date_transact)) = ?";
        $params[] = $year;
        $period = (string) $year;
        break;
}

$run = function ($sql) use ($conn, $params) {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...array_map('strval', $params));
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
$join = 'f.osca_id COLLATE utf8mb4_unicode_ci = u.osca_id COLLATE utf8mb4_unicode_ci';

// Active members per chapter, and how many of them have paid
$counts = $run("
    SELECT COALESCE(NULLIF(TRIM(u.chapter), ''), '') AS chapter,
           COUNT(*) AS members,
           SUM(EXISTS (SELECT 1 FROM `$table` f WHERE $join AND $where)) AS paid
    FROM user_table u
    WHERE u.position = 'member' AND u.status = 'Active'
    GROUP BY chapter
");
// Amount collected per chapter for the same fee and period
$amounts = [];
foreach ($run("
    SELECT COALESCE(NULLIF(TRIM(u.chapter), ''), '') AS chapter, SUM(f.amount) AS total
    FROM `$table` f
    JOIN user_table u ON $join AND u.position = 'member'
    WHERE $where
    GROUP BY chapter
") as $a) {
    $amounts[$a['chapter']] = (float) $a['total'];
}

// Chapter names (members store the chapter code)
$chapterNames = [];
foreach ($conn->query("SELECT chapter_code, chapter_name FROM chapters") as $c) {
    $chapterNames[mb_strtolower(trim($c['chapter_code']))] = $c['chapter_name'];
    $chapterNames[mb_strtolower(trim($c['chapter_name']))] = $c['chapter_name'];
}

$rows = [];
foreach ($counts as $c) {
    $code = $c['chapter'];
    $name = $code === '' ? 'No chapter' : ($chapterNames[mb_strtolower($code)] ?? $code);
    $members = (int) $c['members'];
    $paid    = (int) $c['paid'];
    $rows[] = [
        'code'    => $code,
        'label'   => $code !== '' && mb_strtolower($name) !== mb_strtolower($code) ? "$name ($code)" : $name,
        'members' => $members,
        'paid'    => $paid,
        'unpaid'  => $members - $paid,
        'rate'    => $members ? $paid / $members * 100 : 0,
        'amount'  => $amounts[$code] ?? 0,
    ];
}

$totals = ['members' => array_sum(array_column($rows, 'members')), 'paid' => array_sum(array_column($rows, 'paid'))];
$totals['unpaid'] = $totals['members'] - $totals['paid'];
$totals['rate']   = $totals['members'] ? $totals['paid'] / $totals['members'] * 100 : 0;
$totals['amount'] = array_sum(array_column($rows, 'amount'));
$fullyPaid = count(array_filter($rows, fn($r) => $r['unpaid'] === 0));

if ($show === 'unpaid') {
    $rows = array_values(array_filter($rows, fn($r) => $r['unpaid'] > 0));
}
usort($rows, [
    'unpaid'  => fn($a, $b) => $b['unpaid'] <=> $a['unpaid'] ?: strcasecmp($a['label'], $b['label']),
    'rate'    => fn($a, $b) => $a['rate'] <=> $b['rate'] ?: $b['members'] <=> $a['members'],
    'members' => fn($a, $b) => $b['members'] <=> $a['members'] ?: strcasecmp($a['label'], $b['label']),
    'name'    => fn($a, $b) => strcasecmp($a['label'], $b['label']),
][$sort]);

$feeLabel = FEE_TYPES[$fee]['label'];
// 1 of 2,050 is not "0.0%": keep tiny shares visible
$pct = function ($x) {
    if ($x > 0 && $x < 0.1)    return '<0.1%';
    if ($x < 100 && $x > 99.9) return '>99.9%';
    return number_format($x, 1) . '%';
};
$years = range((int) date('Y') + 1, 2024);
?>
<style>
  .chapter-report {
    --series-paid:   #257de0;   /* categorical slot 1 */
    --series-unpaid: #f47230;   /* categorical slot 2 */
  }
  .chapter-report .legend-swatch { display:inline-block; width:12px; height:12px; border-radius:3px; vertical-align:-1px; margin-right:4px; }
  .chapter-report .rate-bar { height:8px; border-radius:4px; background:var(--series-unpaid); overflow:hidden; display:flex; min-width:80px; }
  .chapter-report .rate-bar span { background:var(--series-paid); border-right:2px solid #fff; }
  .chapter-report .rate-bar span[style="width:100%"], .chapter-report .rate-bar span[style="width:0%"] { border-right:0; }
  .chapter-report .stat-value { font-size:1.6rem; font-weight:700; color:#012970; line-height:1.2; }
</style>

<section class="section chapter-report">
  <!-- Filters: one row above everything they control -->
  <div class="card">
    <div class="card-body pt-3">
      <form method="GET" class="row g-2 align-items-end" id="reportFilters">
        <div class="col-sm-6 col-lg-3">
          <label class="form-label small mb-1" for="fFee">Payment</label>
          <select name="fee" id="fFee" class="form-select">
            <?php foreach (FEE_TYPES as $key => $t): ?>
              <option value="<?= e($key) ?>" <?= $fee === $key ? 'selected' : '' ?>><?= e($t['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-sm-3 col-lg-2" id="fMonthWrap" <?= $fee === 'monthly' ? '' : 'hidden' ?>>
          <label class="form-label small mb-1" for="fMonth">Month</label>
          <select name="month" id="fMonth" class="form-select">
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-6 col-sm-3 col-lg-2" id="fYearWrap" <?= $fee === 'membership' ? 'hidden' : '' ?>>
          <label class="form-label small mb-1" for="fYear">Year</label>
          <select name="year" id="fYear" class="form-select">
            <?php foreach ($years as $y): ?><option <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-sm-3 col-lg-2">
          <label class="form-label small mb-1" for="fSort">Sort by</label>
          <select name="sort" id="fSort" class="form-select">
            <?php foreach (['unpaid' => 'Most unpaid', 'rate' => 'Lowest % paid', 'members' => 'Most members', 'name' => 'Chapter name'] as $k => $l): ?>
              <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-sm-3 col-lg-2">
          <label class="form-label small mb-1" for="fShow">Chapters</label>
          <select name="show" id="fShow" class="form-select">
            <option value="all">All chapters</option>
            <option value="unpaid" <?= $show === 'unpaid' ? 'selected' : '' ?>>Only with unpaid</option>
          </select>
        </div>
        <div class="col-auto">
          <a href="chapter_report" class="btn btn-outline-secondary">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Headline numbers -->
  <div class="row">
    <?php foreach ([
        ['Active members', number_format($totals['members']), 'in ' . number_format(count($counts)) . ' chapters'],
        ['Paid', number_format($totals['paid']), $pct($totals['rate']) . ' of members'],
        ['Unpaid', number_format($totals['unpaid']), $pct(100 - $totals['rate']) . ' of members'],
        ['Collected', '₱' . number_format($totals['amount'], 2), $fullyPaid . ' chapter' . ($fullyPaid === 1 ? '' : 's') . ' fully paid'],
    ] as [$label, $value, $sub]): ?>
      <div class="col-6 col-xl-3">
        <div class="card">
          <div class="card-body py-3">
            <div class="small text-muted"><?= e($label) ?></div>
            <div class="stat-value"><?= e($value) ?></div>
            <div class="small text-muted"><?= e($sub) ?></div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Chart -->
  <div class="card">
    <div class="card-body">
      <h5 class="card-title mb-0"><?= e($feeLabel) ?>: paid and unpaid per chapter <span>| <?= e($period) ?></span></h5>
      <p class="small text-muted mb-2">Active members who <?= e($feeHelp[$fee]) ?>. Voided payments do not count.</p>
      <div class="small mb-2">
        <span class="me-3"><span class="legend-swatch" style="background:var(--series-paid)"></span>Paid</span>
        <span><span class="legend-swatch" style="background:var(--series-unpaid)"></span>Unpaid</span>
      </div>
      <?php if (!$rows): ?>
        <p class="text-muted text-center py-4 mb-0">
          <?= $show === 'unpaid' ? 'Every chapter has fully paid.' : 'No active members found.' ?>
        </p>
      <?php else: ?>
        <div style="position:relative; height:<?= max(160, count($rows) * 26 + 50) ?>px;">
          <canvas id="chapterChart" role="img" aria-label="<?= e("$feeLabel paid and unpaid members per chapter, $period. The same numbers are in the table below.") ?>"></canvas>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Table (the same numbers as the chart) -->
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">Per chapter <span>| <?= count($rows) ?> chapters</span></h5>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>#</th>
              <th>Chapter</th>
              <th class="text-end">Members</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Unpaid</th>
              <th style="min-width:180px;">% Paid</th>
              <th class="text-end">Collected</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $i => $r): $w = round($r['rate']); ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td><?= e($r['label']) ?></td>
                <td class="text-end"><?= number_format($r['members']) ?></td>
                <td class="text-end"><?= number_format($r['paid']) ?></td>
                <td class="text-end <?= $r['unpaid'] ? 'fw-semibold' : 'text-muted' ?>"><?= number_format($r['unpaid']) ?></td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div class="rate-bar flex-grow-1" title="<?= $pct($r['rate']) ?> paid"><span style="width:<?= $w ?>%"></span></div>
                    <span class="small text-muted" style="width:3.6em;"><?= $pct($r['rate']) ?></span>
                  </div>
                </td>
                <td class="text-end">₱<?= number_format($r['amount'], 2) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <?php if ($rows): ?>
          <tfoot>
            <tr class="fw-semibold">
              <td></td>
              <td>Total (all chapters)</td>
              <td class="text-end"><?= number_format($totals['members']) ?></td>
              <td class="text-end"><?= number_format($totals['paid']) ?></td>
              <td class="text-end"><?= number_format($totals['unpaid']) ?></td>
              <td><?= $pct($totals['rate']) ?></td>
              <td class="text-end">₱<?= number_format($totals['amount'], 2) ?></td>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>
  </div>
</section>
<?php
$chartData = [
    'labels' => array_column($rows, 'label'),
    'paid'   => array_column($rows, 'paid'),
    'unpaid' => array_column($rows, 'unpaid'),
];
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
<script>
(function () {
  // Filters apply as soon as they change; month/year show only where they matter
  const form = document.getElementById('reportFilters');
  form.querySelectorAll('select').forEach((s) => s.addEventListener('change', () => form.submit()));

  const canvas = document.getElementById('chapterChart');
  if (!canvas || typeof Chart === 'undefined') return;

  const data = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const css = getComputedStyle(canvas.closest('.chapter-report'));
  const paidColor = css.getPropertyValue('--series-paid').trim();
  const unpaidColor = css.getPropertyValue('--series-unpaid').trim();
  const text2 = '#6c757d', grid = 'rgba(0,0,0,.06)';

  // 2px surface gap between the two segments; 4px rounded outer ends only
  const seg = (label, values, color, roundEnd) => ({
    label, data: values,
    // An empty segment (0) draws nothing at all, not even a hairline
    backgroundColor: (ctx) => (values[ctx.dataIndex] ? color : 'transparent'),
    hoverBackgroundColor: (ctx) => (values[ctx.dataIndex] ? color : 'transparent'),
    borderColor: '#ffffff', borderSkipped: false,
    // The gap goes only between paid and unpaid, never at the end of a bar
    borderWidth: (ctx) => (!roundEnd && values[ctx.dataIndex] && data.unpaid[ctx.dataIndex] ? { right: 2 } : 0),
    borderRadius: (ctx) => {
      const i = ctx.dataIndex;
      if (!values[i]) return 0;
      // Round the end of the bar: the unpaid segment, or paid when nothing is unpaid
      return roundEnd || !data.unpaid[i] ? { topRight: 4, bottomRight: 4 } : 0;
    },
    barThickness: 14, maxBarThickness: 14,
  });

  new Chart(canvas, {
    type: 'bar',
    data: {
      labels: data.labels,
      datasets: [seg('Paid', data.paid, paidColor, false), seg('Unpaid', data.unpaid, unpaidColor, true)],
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      interaction: { mode: 'index', axis: 'y', intersect: false },   // hover anywhere on the row
      plugins: {
        legend: { display: false },  // legend is drawn above the chart in HTML
        tooltip: {
          callbacks: {
            footer: (items) => {
              const i = items[0].dataIndex, total = data.paid[i] + data.unpaid[i];
              return total ? `${total} members · ${(data.paid[i] / total * 100).toFixed(1)}% paid` : '';
            },
          },
        },
      },
      scales: {
        x: {
          stacked: true, beginAtZero: true, position: 'top',
          title: { display: true, text: 'Active members', color: text2 },
          ticks: { precision: 0, color: text2 }, grid: { color: grid }, border: { display: false },
        },
        y: {
          stacked: true,
          ticks: { autoSkip: false, color: '#212529', font: { size: 11 } },
          grid: { display: false }, border: { display: false },
        },
      },
    },
  });
})();
</script>
