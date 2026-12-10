<?php
/**
 * Copy this file to config/env.php on your cPanel server and fill in your MySQL credentials.
 * config/env.php is gitignored and will NOT be pushed to GitHub.
 */
return [
    'DB_DRIVER' => 'mysql', // 'mysql' or 'sqlite'
    'DB_HOST'   => '127.0.0.1',
    'DB_PORT'   => '3306',
    'DB_NAME'   => 'your_cpanel_dbname',
    'DB_USER'   => 'your_cpanel_dbuser',
    'DB_PASS'   => 'your_cpanel_dbpass',
];
