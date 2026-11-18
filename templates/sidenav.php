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
            ['associate_member', 'Associate Member'],
            ['member_request', 'Member Request'],
            ['regular_member', 'Regular Member'],
            ['deceased_member', 'Deceased Member'],
            ['password_requests', 'Password Requests'],
        ]],
        ['Staff', 'bi bi-person', [
            ['staff', 'Staff List'],
        ]],
        ['Payment', 'bi bi-currency-dollar', [
            ['payment_list', 'Payment List'],
        ]],
        ['Transaction', 'bi bi-folder', [
            ['chapter_report', 'Chapter Report'],
            ['deceased_table', 'Deceased Request'],
            ['payment_request', 'Payment Release'],
        ], ['view_payment_request']],
    ],

    'treasurer' => [
        ['Member', 'bi bi-person', [
            ['member_list', 'Member List'],
            ['member_request', 'Member Request'],
            ['deceased_member', 'Deceased Member'],
        ], ['view_deceased_profile']],
        ['Payment', 'bi bi-cash', [
            ['walkin_payment', 'Walkin Payment'],
            ['membership_payment', 'Membership Payment'],
        ], ['view_payment_details', 'payment_request']],
        ['Transaction', 'bi bi-cash', [
            ['transaction_payment', 'Release Payment'],
            ['confirm_payment', 'Confirm Payment'],
        ]],
        ['Reports', 'bi bi-folder', [
            ['chapter_report', 'Chapter Report'],
            ['disburstment_list', 'Disburstment'],
            ['transaction_reports', 'Transaction Logs'],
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
?>
<!-- ======= Sidebar ======= -->
<aside id="sidebar" class="sidebar">
  <ul class="sidebar-nav" id="sidebar-nav">

    <li class="nav-item">
      <a class="nav-link <?= $current_page === 'dashboard' ? '' : 'collapsed' ?>" href="dashboard">
        <i class="bi bi-house"></i>
        <span>Dashboard</span>
      </a>
    </li>

    <?php foreach ($groups as $g => $group):
        [$label, $icon, $items] = $group;
        $related = $group[3] ?? [];
        $pages   = array_merge(array_column($items, 0), $related);
        $open    = in_array($current_page, $pages, true);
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
          <a href="<?= $page ?>" class="<?= $current_page === $page ? 'active' : '' ?>">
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
