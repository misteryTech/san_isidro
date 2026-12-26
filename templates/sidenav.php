<?php
/*
 * Sidebar menu, one list per role.
 *
 * A group opens and its link is highlighted automatically when the current
 * page is one of its items, or one of its 'related' detail pages (pages you
 * reach from inside the group, e.g. "View" screens). To add a page, add it
 * to the right group below; nothing else needs changing.
 *
 *   [label, icon, [ [page, label], ... ], related pages]
 */
$menus = [
    'staff' => [
        ['Members', 'bi bi-person', [
            ['member_list', 'Member List'],
            ['member_registration', 'Member Registration'],
            ['password_requests', 'Password Requests'],
        ], ['view_user', 'view_deceased_profile']],
        ['Payment', 'bi bi-currency-dollar', [
            ['payment_list', 'Payment List'],
        ]],
        ['Chapter', 'bi bi-shop', [
            ['chapter_list', 'Chapter List'],
        ]],
    ],

    'president' => [
        ['Members', 'bi bi-person', [
            ['member_list', 'Member List'],
            ['associate_member', 'Associate Member'],
            ['member_request', 'Member Request'],
            ['regular_member', 'Regular Member'],
            ['deceased_member', 'Deceased Member'],
            ['password_requests', 'Password Requests'],
        ], ['view_user']],
        ['Staff', 'bi bi-person', [
            ['staff', 'Staff List'],
        ]],
        ['Payment', 'bi bi-currency-dollar', [
            ['payment_list', 'Payment List'],
            ['payment_records', 'Payment Records'],
            ['payment_logs', 'Payment Logs'],
        ]],
        ['Transaction', 'bi bi-folder', [
            ['chapter_report', 'Chapter Report'],
            ['deceased_table', 'Deceased Request'],
            ['payment_request', 'Payment Release'],
            ['claim_logs', 'Claim Logs'],
        ], ['view_payment_request']],
        ['Announcements', 'bi bi-megaphone', [
            ['announcements', 'Post Announcements'],
        ]],
        ['System', 'bi bi-gear', [
            ['backup', 'System Backup'],
        ]],
    ],

    'treasurer' => [
        ['Member', 'bi bi-person', [
            ['member_list', 'Member List'],
            ['member_request', 'Member Request'],
            ['deceased_member', 'Deceased Member'],
        ], ['view_deceased_profile']],
        ['Payment', 'bi bi-cash', [
            ['payment_list', 'Payment List'],
            ['walkin_payment', 'Walkin Payment'],
            ['membership_payment', 'Membership Payment'],
            ['payment_records', 'Payment Records'],
            ['payment_logs', 'Payment Logs'],
        ], ['view_payment_details', 'payment_request']],
        ['Transaction', 'bi bi-cash', [
            ['transaction_payment', 'Release Payment'],
            ['confirm_payment', 'Confirm Payment'],
            ['claim_logs', 'Claim Logs'],
        ]],
        ['Reports', 'bi bi-folder', [
            ['chapter_report', 'Chapter Report'],
            ['disburstment_list', 'Disburstment'],
            ['transaction_reports', 'Registration Report'],
            ['collection_reports', 'Collection Reports'],
        ]],
    ],

    // Associate members only see the Dashboard until they become Regular.
    'member' => ($account === 'Regular') ? [
        ['Payments', 'bx bxs-dollar-circle', [
            ['payment_list', 'Mortuary Payment'],
            ['membership_payment', 'Membership Payment'],
        ]],
    ] : [],
];

$groups = $menus[$position] ?? [];

// Extra menu for staff the president granted payment access (treasurer absent).
// The 5th value is the folder the pages live in.
require_once __DIR__ . '/../includes/permissions.php';
if (user_has_permission('payments')) {
    $groups[] = ['Treasurer Payments', 'bi bi-cash-coin', [
        ['walkin_payment', 'Walk-in Payment'],
        ['membership_payment', 'Membership Payment'],
        ['payment_request', 'Cashless Payments'],
        ['payment_logs', 'Payment Logs'],
    ], ['view_payment_details'], 'treasurer'];
}

// Links always name their folder, so they work from any page
// (e.g. staff menu links while a staff member is on a treasurer page).
$current_folder = basename(dirname($_SERVER['SCRIPT_FILENAME']));
?>
<!-- ======= Sidebar ======= -->
<aside id="sidebar" class="sidebar">
  <ul class="sidebar-nav" id="sidebar-nav">

    <li class="nav-item">
      <a class="nav-link <?= ($current_page === 'dashboard' && $current_folder === $position) ? '' : 'collapsed' ?>" href="../<?= e($position) ?>/dashboard">
        <i class="bi bi-house"></i>
        <span>Dashboard</span>
      </a>
    </li>

    <?php foreach ($groups as $g => $group):
        [$label, $icon, $items] = $group;
        $related = $group[3] ?? [];
        $folder  = $group[4] ?? $position;
        $pages   = array_merge(array_column($items, 0), $related);
        $open    = $current_folder === $folder && in_array($current_page, $pages, true);
        $navId   = 'nav-group-' . $g;
    ?>
    <li class="nav-item">
      <a class="nav-link <?= $open ? '' : 'collapsed' ?>"
         data-bs-target="#<?= $navId ?>" data-bs-toggle="collapse" href="#"
         aria-expanded="<?= $open ? 'true' : 'false' ?>">
        <i class="<?= $icon ?>"></i>
        <span><?= e($label) ?></span>
        <i class="bi bi-chevron-down ms-auto"></i>
      </a>
      <ul id="<?= $navId ?>" class="nav-content collapse <?= $open ? 'show' : '' ?>" data-bs-parent="#sidebar-nav">
        <?php foreach ($items as [$page, $text]): ?>
        <li>
          <a href="../<?= e($folder) ?>/<?= $page ?>" class="<?= ($current_folder === $folder && $current_page === $page) ? 'active' : '' ?>">
            <i class="bi bi-circle"></i>
            <span><?= e($text) ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </li>
    <?php endforeach; ?>

  </ul>
</aside><!-- End Sidebar -->
