<?php
declare(strict_types=1);

return [
    'host' => getenv('SAFE_CAMPUS_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('SAFE_CAMPUS_DB_PORT') ?: '3306',
    'database' => getenv('SAFE_CAMPUS_DB_NAME') ?: 'safecampus',
    'username' => getenv('SAFE_CAMPUS_DB_USER') ?: 'root',
    'password' => getenv('SAFE_CAMPUS_DB_PASSWORD') ?: '',
    'mail_from' => getenv('SAFE_CAMPUS_MAIL_FROM') ?: 'no-reply@localhost',
];
