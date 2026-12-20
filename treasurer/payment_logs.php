<?php
require_once __DIR__ . '/../includes/auth.php';
require_access_page('treasurer', 'payments'); // treasurer, or staff granted payment access
require __DIR__ . '/../templates/payment_logs_page.php';
