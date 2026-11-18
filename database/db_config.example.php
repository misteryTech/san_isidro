<?php
// Copy this file to db_config.php and fill in the real values.
// db_config.php is ignored by Git so the password never gets committed.
return [
    'host'     => 'localhost',
    'username' => 'your_db_user',
    'password' => 'your_db_password',
    'database' => 'your_db_name',
    // Secret for the encrypted ids in links (any long random text). Optional: if
    // missing, database/app_key.php is created automatically. Changing it breaks old links.
    'app_key'  => 'paste-64-random-characters-here',
];
