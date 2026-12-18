<?php

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function config(): array
{
    $path = dirname(__DIR__) . '/config.php';

    if (!is_file($path)) {
        throw new RuntimeException(
            'Copy config.example.php to config.php and enter your MySQL credentials.'
        );
    }

    return require $path;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $c['host'],
        $c['port'],
        $c['database']
    );

    return $pdo = new PDO($dsn, $c['username'], $c['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function h(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verify_csrf(): void
{
    if (
        !isset($_POST['csrf'])
        || !is_string($_POST['csrf'])
        || !hash_equals(csrf(), $_POST['csrf'])
    ) {
        http_response_code(419);
        throw new RuntimeException('Session expired. Refresh and try again.');
    }
}

function user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function require_user(): int
{
    $id = user_id();

    if (!$id) {
        redirect('/login');
    }

    return $id;
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function take_flash(): string
{
    $message = (string) ($_SESSION['flash'] ?? '');
    unset($_SESSION['flash']);

    return $message;
}

function statuses(): array
{
    return ['Saved', 'Applied', 'Assessment', 'Interview', 'Offer', 'Rejected'];
}

function validate_application(array $input): array
{
    $company = trim((string) ($input['company'] ?? ''));
    $role = trim((string) ($input['role_title'] ?? ''));
    $status = (string) ($input['status'] ?? 'Saved');
    $date = trim((string) ($input['applied_on'] ?? ''));
    $location = trim((string) ($input['location'] ?? ''));
    $url = trim((string) ($input['job_url'] ?? ''));
    $notes = trim((string) ($input['notes'] ?? ''));

    if (
        $company === ''
        || mb_strlen($company) > 120
        || $role === ''
        || mb_strlen($role) > 150
    ) {
        throw new InvalidArgumentException(
            'Company and role are required (max 120/150 characters).'
        );
    }

    if (!in_array($status, statuses(), true)) {
        throw new InvalidArgumentException('Invalid application status.');
    }

    if (
        mb_strlen($location) > 120
        || mb_strlen($url) > 1000
        || mb_strlen($notes) > 5000
    ) {
        throw new InvalidArgumentException('One of the fields is too long.');
    }

    if (
        $url !== ''
        && (
            !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(
                strtolower((string) parse_url($url, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            )
        )
    ) {
        throw new InvalidArgumentException(
            'Job URL must be a valid HTTP or HTTPS address.'
        );
    }

    if ($date !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Enter a valid application date.');
        }
    }

    return [
        'company' => $company,
        'role_title' => $role,
        'status' => $status,
        'applied_on' => $date === '' ? null : $date,
        'location' => $location,
        'job_url' => $url,
        'notes' => $notes,
    ];
}

function app_by_id(int $id, int $user): ?array
{
    $q = db()->prepare('SELECT * FROM applications WHERE id=? AND user_id=?');
    $q->execute([$id, $user]);

    return $q->fetch() ?: null;
}
