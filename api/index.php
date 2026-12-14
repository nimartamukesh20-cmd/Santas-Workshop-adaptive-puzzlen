<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/services.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = $_GET['path'] ?? '/health';
if (!is_string($path)) {
    $path = '';
}

function connectedRepository(): ManualSqlRepository
{
    return new ManualSqlRepository(Database::connect());
}

function clearAuthenticatedSession(): void
{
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
}

function logDatabaseFailure(PDOException $error): void
{
    $details = $error->errorInfo ?? [];
    $sqlState = (string) ($details[0] ?? $error->getCode());
    $vendorCode = (int) ($details[1] ?? 0);
    error_log('Puzzle database operation failed; SQLSTATE=' . $sqlState . '; vendor_code=' . $vendorCode);
}

function isDatabaseUnavailable(PDOException $error): bool
{
    $details = $error->errorInfo ?? [];
    $sqlState = (string) ($details[0] ?? $error->getCode());
    $vendorCode = (int) ($details[1] ?? 0);
    return substr($sqlState, 0, 2) === '08' ||
        in_array($vendorCode, [1040, 1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013], true);
}

try {
    if ($method === 'GET' && $path === '/csrf') {
        respond(200, ['ok' => true, 'data' => ['csrfToken' => $_SESSION['csrf_token']]]);
    }

    if ($method === 'GET' && $path === '/auth/session') {
        $userId = $_SESSION['user_id'] ?? null;
        $authenticated = is_int($userId) && $userId > 0;
        respond(200, [
            'ok' => true,
            'data' => [
                'authenticated' => $authenticated,
                'user' => $authenticated ? ['email' => (string) ($_SESSION['user_email'] ?? '')] : null,
            ],
        ]);
    }

    if ($method === 'GET' && $path === '/health') {
        Database::connect();
        respond(200, [
            'ok' => true,
            'data' => [
                'database' => 'connected',
                'persistence' => 'queries_present_unverified',
            ],
        ]);
    }

    $routeKeys = [
        'POST /users/register',
        'POST /auth/login',
        'POST /auth/logout',
        'GET /profile',
        'PATCH /profile',
        'POST /profile',
        'GET /preferences',
        'PATCH /preferences',
        'POST /preferences',
        'POST /games/start',
        'POST /games/move',
        'POST /games/pause',
        'POST /games/resume',
        'POST /games/complete',
        'POST /games/abandon',
        'POST /puzzles',
        'GET /puzzles',
        'GET /history',
        'GET /difficulty-history',
        'GET /analytics',
        'GET /leaderboard',
    ];
    $puzzleIdRoute = $method === 'GET' &&
        preg_match('/\A\/puzzles\/([1-9][0-9]*)\z/', $path, $puzzleMatch) === 1;
    if (!in_array($method . ' ' . $path, $routeKeys, true) && !$puzzleIdRoute) {
        throw new ApiException(404, 'route_not_found', 'The requested API route does not exist.');
    }

    if ($method !== 'GET') {
        requireCsrfToken();
    }

    if ($path === '/auth/logout') {
        requireMethod('POST');
        requireAuthenticatedUser();
        clearAuthenticatedSession();
        respond(200, ['ok' => true, 'data' => ['loggedOut' => true]]);
    }

    $body = null;
    if ($method === 'POST' || $method === 'PATCH') {
        $body = readJsonBody();
    }
    $leaderboardFilters = null;

    if ($path === '/users/register' || $path === '/auth/login') {
        validatedEmail($body['email'] ?? null);
        validatedPassword($body['password'] ?? null);
    } elseif ($path === '/profile' && ($method === 'PATCH' || $method === 'POST')) {
        validatedProfile($body);
    } elseif ($path === '/preferences' && ($method === 'PATCH' || $method === 'POST')) {
        validatedPreferences($body);
    } elseif ($path === '/games/start') {
        validatedBoardSize($body['boardSize'] ?? null);
        validatedTheme($body['theme'] ?? null);
    } elseif ($path === '/games/move') {
        validatedSessionId($body);
        $tileIndex = filter_var($body['tileIndex'] ?? null, FILTER_VALIDATE_INT);
        if ($tileIndex === false || $tileIndex < 0 || $tileIndex > 99) {
            throw new ApiException(422, 'invalid_tile_index', 'The tile index is invalid.');
        }
    } elseif ($path === '/games/pause' || $path === '/games/resume' ||
        $path === '/games/complete' || $path === '/games/abandon') {
        validatedSessionId($body);
    } elseif ($path === '/puzzles' && $method === 'POST') {
        validatedPuzzleConfiguration($body);
    } elseif ($path === '/leaderboard') {
        $leaderboardFilters = validatedLeaderboardFilters($_GET);
    } elseif ($puzzleIdRoute) {
        if (filter_var($puzzleMatch[1], FILTER_VALIDATE_INT) === false) {
            throw new ApiException(404, 'not_found', 'The requested puzzle was not found.');
        }
    }

    $requiresAuthentication = !in_array($path, ['/users/register', '/auth/login', '/leaderboard'], true);
    $userId = $requiresAuthentication ? requireAuthenticatedUser() : null;
    $repository = connectedRepository();

    if ($path === '/users/register') {
        $data = (new AuthService($repository))->register($body);
    } elseif ($path === '/auth/login') {
        $data = (new AuthService($repository))->login($body);
    } elseif ($path === '/profile' && $method === 'GET') {
        $data = (new AuthService($repository))->profile($userId);
    } elseif ($path === '/profile' && ($method === 'PATCH' || $method === 'POST')) {
        $data = (new AuthService($repository))->updateProfile($userId, $body);
    } elseif ($path === '/preferences' && $method === 'GET') {
        $data = (new AuthService($repository))->preferences($userId);
    } elseif ($path === '/preferences' && ($method === 'PATCH' || $method === 'POST')) {
        $data = (new AuthService($repository))->updatePreferences($userId, $body);
    } elseif ($path === '/games/start') {
        $data = (new GameService($repository))->start($userId, $body);
    } elseif ($path === '/games/move') {
        $data = (new GameService($repository))->move($userId, $body);
    } elseif ($path === '/games/pause') {
        $data = (new GameService($repository))->pause($userId, $body);
    } elseif ($path === '/games/resume') {
        $data = (new GameService($repository))->resume($userId, $body);
    } elseif ($path === '/games/complete') {
        $data = (new GameService($repository))->complete($userId, $body);
    } elseif ($path === '/games/abandon') {
        $data = (new GameService($repository))->abandon($userId, $body);
    } elseif ($path === '/puzzles' && $method === 'POST') {
        $data = (new PuzzleService($repository))->create($userId, $body);
    } elseif ($path === '/puzzles' && $method === 'GET') {
        $data = (new PuzzleService($repository))->listForUser($userId);
    } elseif ($puzzleIdRoute) {
        $data = (new PuzzleService($repository))->get($userId, (int) $puzzleMatch[1]);
    } elseif ($path === '/history') {
        $data = (new PlayerDataService($repository))->history($userId);
    } elseif ($path === '/difficulty-history') {
        $data = (new PlayerDataService($repository))->difficultyHistory($userId);
    } elseif ($path === '/analytics') {
        $data = (new PlayerDataService($repository))->analytics($userId);
    } elseif ($path === '/leaderboard') {
        $data = (new PlayerDataService($repository))->leaderboard($leaderboardFilters);
    } else {
        throw new ApiException(404, 'route_not_found', 'The requested API route does not exist.');
    }

    respond(200, ['ok' => true, 'data' => $data]);
} catch (ApiException $error) {
    respond($error->status, [
        'ok' => false,
        'error' => [
            'code' => $error->errorCode,
            'message' => $error->getMessage(),
        ],
    ]);
} catch (PDOException $error) {
    logDatabaseFailure($error);
    if (isDatabaseUnavailable($error)) {
        respond(503, [
            'ok' => false,
            'error' => [
                'code' => 'database_unavailable',
                'message' => 'Database is unavailable. Play is allowed temporarily, but results are not saved.',
            ],
        ]);
    }
    respond(500, [
        'ok' => false,
        'error' => [
            'code' => 'database_operation_failed',
            'message' => 'The database operation could not be completed.',
        ],
    ]);
} catch (DatabaseUnavailableException $error) {
    respond(503, [
        'ok' => false,
        'error' => [
            'code' => 'database_unavailable',
            'message' => 'Database is not configured. Play is allowed temporarily, but results are not saved.',
        ],
    ]);
} catch (Throwable $error) {
    error_log('Unhandled puzzle API exception: ' . get_class($error));
    respond(500, [
        'ok' => false,
        'error' => [
            'code' => 'internal_error',
            'message' => 'The request could not be completed.',
        ],
    ]);
}
