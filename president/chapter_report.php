<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
// Paid / unpaid members per chapter, with chart (shared with the treasurer)
include __DIR__ . '/../templates/chapter_report_page.php';
