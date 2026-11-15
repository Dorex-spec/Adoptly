<?php
declare(strict_types=1);

/**
 * Adoptly Database Configuration for XAMPP Localhost & MySQL
 * Default XAMPP settings: host=127.0.0.1, port=3306, user=root, pass=""
 */
return [
    'host'    => getenv('DB_HOST') ?: '127.0.0.1',
    'port'    => (int)(getenv('DB_PORT') ?: 3306),
    'user'    => getenv('DB_USER') ?: 'root',
    'pass'    => getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '',
    'db_name' => getenv('DB_NAME') ?: 'adoptly_db',
];
