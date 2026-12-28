<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only be run from the command line.\n");
    exit(1);
}

$command = $argv[1] ?? '';
$username = $argv[2] ?? '';
$settings = require __DIR__ . '/config.php';
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $settings['host'],
    $settings['port'],
    $settings['database']
);

try {
    $db = new PDO($dsn, $settings['username'], $settings['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    if ($command === 'list') {
        $admins = $db->query('SELECT username FROM admin_users ORDER BY username')->fetchAll();
        if ($admins === []) {
            echo "No admin accounts found.\n";
        } else {
            foreach ($admins as $admin) {
                echo $admin['username'] . PHP_EOL;
            }
        }
        exit(0);
    }

    if ($command === 'reset' && $username !== '') {
        $password = getenv('SAFE_CAMPUS_RESET_PASSWORD');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 200) {
            throw new RuntimeException('The new password must be between 12 and 200 characters.');
        }
        $update = $db->prepare('UPDATE admin_users SET password_hash = ? WHERE username = ?');
        $update->execute([password_hash($password, PASSWORD_DEFAULT), $username]);
        if ($update->rowCount() === 0) {
            $check = $db->prepare('SELECT 1 FROM admin_users WHERE username = ?');
            $check->execute([$username]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException(sprintf('No admin account found for username "%s".', $username));
            }
        }
        echo sprintf('Password reset for admin "%s".%s', $username, PHP_EOL);
        exit(0);
    }

    throw new RuntimeException('Usage: php manage-admin.php <list|reset> [username]');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
