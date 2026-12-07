<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

set_exception_handler(static function (Throwable $exception): void {
    error_log((string) $exception);
    glt_json(['error' => 'An unexpected server error occurred.'], 500);
});

function glt_json(array $body, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function glt_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('GLT_DB_HOST') ?: '127.0.0.1';
    $port = getenv('GLT_DB_PORT') ?: '3306';
    $database = getenv('GLT_DB_NAME') ?: 'glt_garments';
    $username = getenv('GLT_DB_USER') ?: 'root';
    $password = getenv('GLT_DB_PASSWORD') ?: '';
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
    return $pdo;
}

function glt_require_method(string $method): void
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== strtoupper($method)) {
        header('Allow: ' . strtoupper($method));
        glt_json(['error' => 'Method not allowed.'], 405);
    }
}

function glt_input(): array
{
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 1_048_576) {
        glt_json(['error' => 'Request body is too large.'], 413);
    }

    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($decoded)) {
        glt_json(['error' => 'Send a valid JSON request body.'], 400);
    }
    return $decoded;
}

function glt_current_user(): ?array
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !ctype_digit((string) $userId)) {
        return null;
    }

    $statement = glt_pdo()->prepare(
        'SELECT user_id, username, email, role, full_name, organization_name, phone
         FROM users WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => (int) $userId]);
    $user = $statement->fetch();
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['csrf_token']);
        return null;
    }

    $user['user_id'] = (int) $user['user_id'];
    return $user;
}

function glt_require_auth(): array
{
    $user = glt_current_user();
    if ($user === null) {
        glt_json(['error' => 'Authentication required.'], 401);
    }
    return $user;
}

function glt_require_role(string $role): array
{
    $user = glt_require_auth();
    if ($user['role'] !== $role) {
        glt_json(['error' => 'You are not authorized to perform this action.'], 403);
    }
    return $user;
}

function glt_require_csrf(): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if ($provided === '' || $expected === '' || !hash_equals($expected, $provided)) {
        glt_json(['error' => 'Your session token is missing or expired. Sign in again and retry.'], 403);
    }
}

function glt_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function glt_money_cents(string $amount): int
{
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
    return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
}

function glt_cents_string(int $amount): string
{
    return intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
}

function glt_pickup_window(string $finishedAt): array
{
    $finishedDate = (new DateTimeImmutable($finishedAt, new DateTimeZone('Asia/Manila')))->setTime(0, 0);
    $first = $finishedDate->modify('+1 day');
    while ((int) $first->format('N') === 7) {
        $first = $first->modify('+1 day');
    }
    return [$first, $finishedDate->modify('+14 days')];
}

function glt_find_order(PDO $pdo, int $orderId, array $user): ?array
{
    $sql = 'SELECT * FROM job_orders WHERE order_id = :order_id';
    $parameters = ['order_id' => $orderId];
    if ($user['role'] !== 'admin') {
        $sql .= ' AND user_id = :user_id';
        $parameters['user_id'] = $user['user_id'];
    }
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $order = $statement->fetch();
    return $order ?: null;
}
