<?php
declare(strict_types=1);

const SESSION_TTL = 3600;
const REPORT_TYPES = [
    'Verbal bullying',
    'Physical bullying',
    'Online harassment',
    'Social exclusion',
    'Threats or intimidation',
    'Other / not sure',
];
const REPORT_STATUSES = ['Received', 'In review', 'Support offered', 'Closed'];

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header(
    "Content-Security-Policy: default-src 'self'; style-src 'self' https://fonts.googleapis.com; " .
    "font-src https://fonts.gstatic.com; img-src 'self' data:; script-src 'self'; " .
    "connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'"
);
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $value): never
{
    http_response_code($status);
    echo json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $settings = require __DIR__ . '/config.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $settings['host'],
        $settings['port'],
        $settings['database']
    );
    $connection = new PDO($dsn, $settings['username'], $settings['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $connection;
}

function request_body(): array
{
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 24000) {
        respond(413, ['error' => 'Request body is too large.']);
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 24000) {
        respond(413, ['error' => 'Request body is too large.']);
    }
    try {
        $value = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(400, ['error' => 'Invalid JSON body.']);
    }
    if (!is_array($value)) {
        respond(400, ['error' => 'Invalid JSON body.']);
    }
    return $value;
}

function text_value(mixed $value, int $maxLength): string
{
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim($value), 0, $maxLength, 'UTF-8');
}

function utc_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function valid_origin(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $parts = parse_url($origin);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $host === '') {
        return false;
    }
    if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
        return false;
    }

    $originPort = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
    $requestHost = parse_url('http://' . $host);
    $requestPort = is_array($requestHost) ? ($requestHost['port'] ?? 80) : 0;
    return is_array($requestHost)
        && isset($requestHost['host'])
        && strtolower($parts['host']) === strtolower($requestHost['host'])
        && $originPort === $requestPort;
}

function start_app_session(): void
{
    $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    if ($path === '.' || $path === '/') {
        $path = '/';
    } else {
        $path = rtrim($path, '/') . '/';
    }
    session_name('safe_campus_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $path,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();

    if (isset($_SESSION['username'])) {
        if (($_SESSION['expires_at'] ?? 0) <= time()) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['expires_at'] = time() + SESSION_TTL;
        }
    }
}

function require_staff(): void
{
    if (!isset($_SESSION['username'])) {
        respond(401, ['error' => 'Staff sign-in required.']);
    }
}

function create_admin(PDO $db, mixed $usernameInput, mixed $passwordInput): array
{
    $username = text_value($usernameInput, 40);
    if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/D', $username)) {
        return ['error' => 'Use a username with 3–40 letters, numbers, dots, underscores, or hyphens.'];
    }
    if (!is_string($passwordInput) || strlen($passwordInput) < 12 || strlen($passwordInput) > 200) {
        return ['error' => 'Choose a password between 12 and 200 characters.'];
    }

    $insert = $db->prepare(
        'INSERT INTO admin_users (id, username, password_hash, created_at) VALUES (?, ?, ?, ?)'
    );
    try {
        $insert->execute([
            uuid_value(),
            $username,
            password_hash($passwordInput, PASSWORD_DEFAULT),
            utc_now(),
        ]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return ['error' => 'That username is already in use.'];
        }
        throw $error;
    }
    return ['username' => $username];
}

function uuid_value(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return sprintf(
        '%s-%s-%s-%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 12, 4),
        substr($hex, 16, 4),
        substr($hex, 20)
    );
}

function notify_reporter(string $email, string $reference, string $status, bool $receipt): bool
{
    $settings = require __DIR__ . '/config.php';
    $from = $settings['mail_from'];
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        error_log(sprintf('SafeCampus email configuration is invalid for report %s.', $reference));
        return false;
    }

    $subject = $receipt
        ? 'SafeCampus report received'
        : 'SafeCampus report status updated';
    $message = $receipt
        ? "Your SafeCampus report was received.\n\nReference: {$reference}\nStatus: {$status}\n\nKeep this reference to check your report status."
        : "The status of your SafeCampus report has changed.\n\nReference: {$reference}\nStatus: {$status}\n\nUse your reference to check your report status.";
    $headers = [
        "From: SafeCampus <{$from}>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        $sent = mail($email, $subject, $message, implode("\r\n", $headers));
    } catch (Throwable $error) {
        error_log(sprintf('SafeCampus email failed for report %s: %s', $reference, $error->getMessage()));
        return false;
    } finally {
        restore_error_handler();
    }
    if (!$sent) {
        error_log(sprintf('SafeCampus email transport rejected report notification %s.', $reference));
    }
    return $sent;
}

function route_request(PDO $db): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $route = $_GET['route'] ?? '';
    if (!is_string($route)) {
        respond(404, ['error' => 'API route not found.']);
    }
    $routePath = parse_url($route, PHP_URL_PATH);
    $routeQuery = parse_url($route, PHP_URL_QUERY) ?? '';
    $routeParams = [];
    parse_str($routeQuery, $routeParams);
    if (!is_string($routePath) || !str_starts_with($routePath, '/api/')) {
        respond(404, ['error' => 'API route not found.']);
    }

    if (in_array($method, ['POST', 'PATCH'], true) && !valid_origin()) {
        respond(403, ['error' => 'Request origin is not allowed.']);
    }

    if ($routePath === '/api/reports' && $method === 'POST') {
        $body = request_body();
        $mode = text_value($body['mode'] ?? null, 20);
        $incidentType = text_value($body['incidentType'] ?? null, 80);
        $incidentDate = text_value($body['incidentDate'] ?? null, 10);
        $location = text_value($body['location'] ?? null, 300);
        $details = text_value($body['details'] ?? null, 10000);
        $contactName = $mode === 'named' ? text_value($body['contactName'] ?? null, 160) : '';
        $contactEmail = $mode === 'named' ? text_value($body['contactEmail'] ?? null, 254) : '';
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $incidentDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        $validDate = $parsedDate !== false
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $parsedDate->format('Y-m-d') === $incidentDate;
        $validEmail = $contactEmail === '' || filter_var($contactEmail, FILTER_VALIDATE_EMAIL) !== false;

        if (
            !in_array($mode, ['anonymous', 'named'], true)
            || !in_array($incidentType, REPORT_TYPES, true)
            || !$validDate
            || $details === ''
            || !$validEmail
        ) {
            respond(400, ['error' => 'Check the report details and try again.']);
        }

        $id = uuid_value();
        $reference = 'FUO-' . strtoupper(bin2hex(random_bytes(16)));
        $now = utc_now();
        $db->beginTransaction();
        try {
            $insert = $db->prepare(
                'INSERT INTO reports
                 (id, reference, anonymous, contact_name, contact_email, incident_type,
                  incident_date, location, details, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $id,
                $reference,
                $mode === 'anonymous' ? 1 : 0,
                $contactName,
                $contactEmail,
                $incidentType,
                $incidentDate,
                $location,
                $details,
                'Received',
                $now,
                $now,
            ]);
            $history = $db->prepare(
                'INSERT INTO report_status_history (report_id, status, changed_at) VALUES (?, ?, ?)'
            );
            $history->execute([$id, 'Received', $now]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        $emailSent = null;
        if ($mode === 'named' && $contactEmail !== '') {
            $emailSent = notify_reporter($contactEmail, $reference, 'Received', true);
        }
        respond(201, [
            'reference' => $reference,
            'status' => 'Received',
            'emailSent' => $emailSent,
        ]);
    }

    if (preg_match('/^\/api\/reports\/([A-Z0-9-]+)$/D', $routePath, $match) && $method === 'GET') {
        $query = $db->prepare(
            'SELECT id, reference, incident_type, status, created_at, updated_at
             FROM reports WHERE reference = ?'
        );
        $query->execute([$match[1]]);
        $report = $query->fetch();
        if (!$report) {
            respond(404, ['error' => 'No report was found for that reference.']);
        }

        $query = $db->prepare(
            'SELECT status, changed_at FROM report_status_history WHERE report_id = ? ORDER BY id'
        );
        $query->execute([$report['id']]);
        $history = array_map(
            static fn(array $entry): array => [
                'status' => $entry['status'],
                'changedAt' => $entry['changed_at'],
            ],
            $query->fetchAll()
        );
        respond(200, [
            'reference' => $report['reference'],
            'incidentType' => $report['incident_type'],
            'status' => $report['status'],
            'createdAt' => $report['created_at'],
            'updatedAt' => $report['updated_at'],
            'history' => $history,
        ]);
    }

    if ($routePath === '/api/staff/session' && $method === 'GET') {
        $authenticated = isset($_SESSION['username']);
        respond(200, [
            'authenticated' => $authenticated,
            'username' => $authenticated ? $_SESSION['username'] : '',
            'isAdmin' => $authenticated,
        ]);
    }

    if ($routePath === '/api/staff/setup' && $method === 'GET') {
        $count = (int)$db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
        respond(200, ['setupAvailable' => $count === 0]);
    }

    if ($routePath === '/api/staff/setup' && $method === 'POST') {
        $body = request_body();
        $db->beginTransaction();
        try {
            $db->query('SELECT lock_id FROM app_locks WHERE lock_id = 1 FOR UPDATE')->fetch();
            $count = (int)$db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
            if ($count !== 0) {
                $db->rollBack();
                respond(409, [
                    'error' => 'An admin account already exists. Sign in to create another account.',
                ]);
            }
            $account = create_admin($db, $body['username'] ?? null, $body['password'] ?? null);
            if (isset($account['error'])) {
                $db->rollBack();
                respond(400, ['error' => $account['error']]);
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        session_regenerate_id(true);
        $_SESSION['username'] = $account['username'];
        $_SESSION['expires_at'] = time() + SESSION_TTL;
        respond(201, ['authenticated' => true, 'username' => $account['username']]);
    }

    if ($routePath === '/api/staff/login' && $method === 'POST') {
        $body = request_body();
        $ipHash = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $upsert = $db->prepare(
            'INSERT INTO login_attempts (ip_hash, attempt_count, window_started_at)
             VALUES (?, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
               attempt_count = IF(window_started_at < UTC_TIMESTAMP() - INTERVAL 1 MINUTE, 1, attempt_count + 1),
               window_started_at = IF(window_started_at < UTC_TIMESTAMP() - INTERVAL 1 MINUTE, UTC_TIMESTAMP(), window_started_at)'
        );
        $upsert->execute([$ipHash]);
        $query = $db->prepare('SELECT attempt_count FROM login_attempts WHERE ip_hash = ?');
        $query->execute([$ipHash]);
        if ((int)$query->fetchColumn() > 5) {
            respond(429, ['error' => 'Too many sign-in attempts. Try again shortly.']);
        }

        $username = text_value($body['username'] ?? null, 100);
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        $query = $db->prepare('SELECT username, password_hash FROM admin_users WHERE username = ?');
        $query->execute([$username]);
        $account = $query->fetch();
        if (!$account || !password_verify($password, $account['password_hash'])) {
            respond(401, ['error' => 'Username or password is incorrect.']);
        }

        $delete = $db->prepare('DELETE FROM login_attempts WHERE ip_hash = ?');
        $delete->execute([$ipHash]);
        session_regenerate_id(true);
        $_SESSION['username'] = $account['username'];
        $_SESSION['expires_at'] = time() + SESSION_TTL;
        respond(200, ['authenticated' => true, 'username' => $account['username']]);
    }

    if ($routePath === '/api/staff/admins' && $method === 'GET') {
        require_staff();
        $admins = $db->query(
            'SELECT username, created_at FROM admin_users ORDER BY created_at'
        )->fetchAll();
        respond(200, ['admins' => array_map(
            static fn(array $admin): array => [
                'username' => $admin['username'],
                'createdAt' => $admin['created_at'],
            ],
            $admins
        )]);
    }

    if ($routePath === '/api/staff/admins' && $method === 'POST') {
        require_staff();
        $body = request_body();
        $account = create_admin($db, $body['username'] ?? null, $body['password'] ?? null);
        if (isset($account['error'])) {
            respond(
                $account['error'] === 'That username is already in use.' ? 409 : 400,
                ['error' => $account['error']]
            );
        }
        respond(201, ['username' => $account['username']]);
    }

    if ($routePath === '/api/staff/logout' && $method === 'POST') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Strict',
            ]);
        }
        session_destroy();
        respond(200, ['authenticated' => false]);
    }

    if ($routePath === '/api/staff/reports' && $method === 'GET') {
        require_staff();
        $reports = $db->query(
            'SELECT reference, anonymous, contact_name, contact_email, incident_type,
                    incident_date, location, details, status, created_at, updated_at
             FROM reports ORDER BY created_at DESC'
        )->fetchAll();
        respond(200, ['reports' => array_map(
            static fn(array $report): array => [
                'reference' => $report['reference'],
                'anonymous' => (bool)$report['anonymous'],
                'contactName' => $report['contact_name'],
                'contactEmail' => $report['contact_email'],
                'incidentType' => $report['incident_type'],
                'incidentDate' => $report['incident_date'],
                'location' => $report['location'],
                'details' => $report['details'],
                'status' => $report['status'],
                'createdAt' => $report['created_at'],
                'updatedAt' => $report['updated_at'],
            ],
            $reports
        )]);
    }

    if (preg_match('/^\/api\/staff\/reports\/([A-Z0-9-]+)$/D', $routePath, $match) && $method === 'PATCH') {
        require_staff();
        $body = request_body();
        $status = text_value($body['status'] ?? null, 40);
        if (!in_array($status, REPORT_STATUSES, true)) {
            respond(400, ['error' => 'Choose a valid report status.']);
        }

        $db->beginTransaction();
        try {
            $query = $db->prepare(
                'SELECT id, status, anonymous, contact_email FROM reports WHERE reference = ? FOR UPDATE'
            );
            $query->execute([$match[1]]);
            $report = $query->fetch();
            if (!$report) {
                $db->rollBack();
                respond(404, ['error' => 'Report not found.']);
            }
            $shouldNotify = $report['status'] !== $status
                && !(bool)$report['anonymous']
                && $report['contact_email'] !== '';
            if ($report['status'] !== $status) {
                $updatedAt = utc_now();
                $update = $db->prepare('UPDATE reports SET status = ?, updated_at = ? WHERE id = ?');
                $update->execute([$status, $updatedAt, $report['id']]);
                $history = $db->prepare(
                    'INSERT INTO report_status_history (report_id, status, changed_at) VALUES (?, ?, ?)'
                );
                $history->execute([$report['id'], $status, $updatedAt]);
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        $emailSent = $shouldNotify
            ? notify_reporter($report['contact_email'], $match[1], $status, false)
            : null;
        respond(200, ['status' => $status, 'emailSent' => $emailSent]);
    }

    if ($routePath === '/api/staff/students' && $method === 'GET') {
        require_staff();
        $matricNumber = text_value($routeParams['matric'] ?? null, 40);
        if ($matricNumber === '') {
            respond(400, ['error' => 'Enter a matric or registration number.']);
        }
        $query = $db->prepare(
            'SELECT matric_number, full_name, department, email, phone
             FROM students WHERE matric_number = ?'
        );
        $query->execute([$matricNumber]);
        $student = $query->fetch();
        if (!$student) {
            respond(404, ['error' => 'No student record was found. You can create one below.']);
        }
        respond(200, ['student' => [
            'matricNumber' => $student['matric_number'],
            'fullName' => $student['full_name'],
            'department' => $student['department'],
            'email' => $student['email'],
            'phone' => $student['phone'],
        ]]);
    }

    if ($routePath === '/api/staff/students' && $method === 'POST') {
        require_staff();
        $body = request_body();
        $matricNumber = text_value($body['matricNumber'] ?? null, 40);
        $fullName = text_value($body['fullName'] ?? null, 160);
        $department = text_value($body['department'] ?? null, 160);
        $email = text_value($body['email'] ?? null, 254);
        $phone = text_value($body['phone'] ?? null, 40);
        if (
            $matricNumber === ''
            || $fullName === ''
            || $department === ''
            || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)
        ) {
            respond(400, ['error' => 'Enter a matric number, full name, department, and a valid email address.']);
        }
        $insert = $db->prepare(
            'INSERT INTO students (matric_number, full_name, department, email, phone, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        try {
            $insert->execute([$matricNumber, $fullName, $department, $email, $phone, utc_now()]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                respond(409, ['error' => 'A student record with that matric number already exists. Search for it instead.']);
            }
            throw $error;
        }
        respond(201, ['student' => [
            'matricNumber' => $matricNumber,
            'fullName' => $fullName,
            'department' => $department,
            'email' => $email,
            'phone' => $phone,
        ]]);
    }

    if ($routePath === '/api/staff/students' && $method === 'PATCH') {
        require_staff();
        $matricNumber = text_value($routeParams['matric'] ?? null, 40);
        $body = request_body();
        $fullName = text_value($body['fullName'] ?? null, 160);
        $department = text_value($body['department'] ?? null, 160);
        $email = text_value($body['email'] ?? null, 254);
        $phone = text_value($body['phone'] ?? null, 40);
        if (
            $matricNumber === ''
            || $fullName === ''
            || $department === ''
            || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)
        ) {
            respond(400, ['error' => 'Enter a matric number, full name, department, and a valid email address.']);
        }
        $update = $db->prepare(
            'UPDATE students SET full_name = ?, department = ?, email = ?, phone = ?, updated_at = ?
             WHERE matric_number = ?'
        );
        $update->execute([$fullName, $department, $email, $phone, utc_now(), $matricNumber]);
        if ($update->rowCount() === 0) {
            $check = $db->prepare('SELECT 1 FROM students WHERE matric_number = ?');
            $check->execute([$matricNumber]);
            if (!$check->fetchColumn()) {
                respond(404, ['error' => 'Student record not found. Search again to create it.']);
            }
        }
        respond(200, ['student' => [
            'matricNumber' => $matricNumber,
            'fullName' => $fullName,
            'department' => $department,
            'email' => $email,
            'phone' => $phone,
        ]]);
    }

    respond(404, ['error' => 'API route not found.']);
}

start_app_session();
try {
    route_request(database());
} catch (Throwable $error) {
    error_log(sprintf('SafeCampus API error: %s', $error->getMessage()));
    respond(500, ['error' => 'The request could not be completed. Check the Apache error log.']);
}
