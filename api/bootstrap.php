<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

final class ApiException extends RuntimeException
{
    public int $status;
    public string $errorCode;

    public function __construct(int $status, string $errorCode, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errorCode = $errorCode;
    }
}

function respond(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 16384) {
        throw new ApiException(413, 'request_too_large', 'Request body is too large.');
    }

    $data = json_decode($raw);
    if (!is_object($data)) {
        throw new ApiException(400, 'invalid_json', 'A JSON object is required.');
    }

    return (array) $data;
}

function requireMethod(string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $expected) {
        header('Allow: ' . $expected);
        throw new ApiException(405, 'method_not_allowed', 'Use the supported HTTP method.');
    }
}

function requireAuthenticatedUser(): int
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        throw new ApiException(401, 'authentication_required', 'Sign in to use this endpoint.');
    }
    return $userId;
}

function requireCsrfToken(): void
{
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($expected) || $expected === '' || !is_string($provided) ||
        !hash_equals($expected, $provided)) {
        throw new ApiException(403, 'csrf_failed', 'The request could not be verified.');
    }
}

function requireOwner(int $ownerId): int
{
    $userId = requireAuthenticatedUser();
    if ($ownerId !== $userId) {
        throw new ApiException(404, 'not_found', 'The requested resource was not found.');
    }
    return $userId;
}

function establishAuthenticatedSession(int $userId, string $email = ''): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_email'] = $email;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function validatedEmail($value): string
{
    if (!is_string($value)) {
        throw new ApiException(422, 'invalid_email', 'Enter a valid email address.');
    }

    $email = trim($value);
    if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new ApiException(422, 'invalid_email', 'Enter a valid email address.');
    }
    return strtolower($email);
}

function validatedPassword($value): string
{
    if (!is_string($value) || strlen($value) < 12 || strlen($value) > 72) {
        throw new ApiException(422, 'invalid_password', 'Password must be 12 to 72 bytes long.');
    }
    return $value;
}

function passwordDigest(string $password): string
{
    return password_hash(validatedPassword($password), PASSWORD_DEFAULT);
}

function passwordMatches(string $password, string $digest): bool
{
    return password_verify($password, $digest);
}

function validatedSessionId(array $body): string
{
    $sessionId = $body['sessionId'] ?? null;
    if (!is_string($sessionId) ||
        !preg_match('/\\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\\z/i', $sessionId)) {
        throw new ApiException(422, 'invalid_session_id', 'A valid game session ID is required.');
    }
    return $sessionId;
}

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
