<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
// Who has not paid their mortuary contributions (same list for president, treasurer and staff)
include __DIR__ . '/../templates/payment_list_page.php';
