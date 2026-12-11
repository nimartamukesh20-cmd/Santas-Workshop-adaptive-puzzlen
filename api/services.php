<?php
declare(strict_types=1);

require_once __DIR__ . '/game_rules.php';
require_once __DIR__ . '/repository.php';

function validatedTheme($value): string
{
    $themes = ['winter', 'santa', 'gingerbread'];
    if (!is_string($value) || !in_array($value, $themes, true)) {
        throw new ApiException(422, 'invalid_theme', 'Choose a supported picture theme.');
    }
    return $value;
}

function validatedBoardSize($value): int
{
    $size = filter_var($value, FILTER_VALIDATE_INT);
    if ($size === false || !PuzzleRules::isSupportedSize((int) $size)) {
        throw new ApiException(422, 'invalid_board_size', 'Choose a supported board size.');
    }
    return (int) $size;
}

function validatedDifficulty($value): string
{
    if (!PuzzleRules::isDifficulty($value)) {
        throw new ApiException(422, 'invalid_difficulty', 'Choose a supported difficulty.');
    }
    return $value;
}

function validatedProfile(array $body): string
{
    $displayName = $body['displayName'] ?? null;
    if (!is_string($displayName)) {
        throw new ApiException(422, 'invalid_profile', 'A display name is required.');
    }
    $displayName = trim($displayName);
    $characterCount = preg_match_all('/./us', $displayName);
    if ($displayName === '' || $characterCount === false || $characterCount > 40 ||
        preg_match('/[\x00-\x1f\x7f]/', $displayName)) {
        throw new ApiException(422, 'invalid_profile', 'Display name must be 1 to 40 characters and contain no control characters.');
    }
    return $displayName;
}

function validatedPreferences(array $body): array
{
    return [
        'theme' => validatedTheme($body['theme'] ?? null),
        'boardSize' => validatedBoardSize($body['boardSize'] ?? null),
    ];
}

function validatedLeaderboardFilters(array $query): array
{
    $size = validatedBoardSize($query['boardSize'] ?? null);
    $difficulty = $query['difficulty'] ?? null;
    $period = $query['period'] ?? null;
    if (!is_string($difficulty) ||
        ($difficulty !== 'all' && !PuzzleRules::isDifficulty($difficulty)) ||
        !is_string($period) || !in_array($period, ['week', 'month', 'all'], true)) {
        throw new ApiException(422, 'invalid_leaderboard_filter', 'Leaderboard filters are invalid.');
    }
    return ['boardSize' => $size, 'difficulty' => $difficulty, 'period' => $period];
}

function validatedPuzzleConfiguration(array $body): array
{
    $size = validatedBoardSize($body['boardSize'] ?? null);
    $theme = validatedTheme($body['theme'] ?? null);
    $board = $body['board'] ?? null;
    if (!is_array($board)) {
        throw new ApiException(422, 'invalid_board', 'A tile arrangement is required.');
    }
    PuzzleRules::assertBoard($board, $size);
    if (!PuzzleRules::isSolvable($board, $size) || PuzzleRules::isSolved($board, $size)) {
        throw new ApiException(422, 'invalid_board', 'Stored puzzles must be solvable and unsolved.');
    }
    return ['boardSize' => $size, 'theme' => $theme, 'board' => $board];
}

final class AuthService
{
    private PuzzleRepository $repository;

    public function __construct(PuzzleRepository $repository)
    {
        $this->repository = $repository;
    }

    public function register(array $body): array
    {
        $email = validatedEmail($body['email'] ?? null);
        $password = validatedPassword($body['password'] ?? null);
        $user = $this->repository->createUser($email, passwordDigest($password));
        $userId = (int) ($user['userId'] ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('The user repository returned an invalid account identifier.');
        }

        establishAuthenticatedSession($userId, $email);
        return [
            'user' => ['email' => $email],
            'csrfToken' => $_SESSION['csrf_token'],
        ];
    }

    public function login(array $body): array
    {
        $email = validatedEmail($body['email'] ?? null);
        $password = validatedPassword($body['password'] ?? null);
        $user = $this->repository->userByEmail($email);
        if (!$user || ($user['accountStatus'] ?? 'active') !== 'active' ||
            !isset($user['passwordHash']) ||
            !passwordMatches($password, (string) $user['passwordHash'])) {
            throw new ApiException(401, 'invalid_credentials', 'Email or password is incorrect.');
        }

        $userId = (int) ($user['userId'] ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('The user repository returned an invalid account identifier.');
        }
        $loggedInAt = gmdate('Y-m-d H:i:s');
        $this->repository->recordSuccessfulLogin($userId, $loggedInAt);
        establishAuthenticatedSession($userId, $email);
        return [
            'user' => ['email' => $email],
            'csrfToken' => $_SESSION['csrf_token'],
        ];
    }

    public function profile(int $userId): array
    {
        $user = $this->repository->userById($userId);
        $profile = $this->repository->profileByUserId($userId);
        if (!$user || !$profile) {
            throw new ApiException(404, 'profile_not_found', 'The account profile was not found.');
        }
        return [
            'profile' => [
                'email' => (string) $user['email'],
                'displayName' => (string) ($profile['displayName'] ?? ''),
            ],
        ];
    }

    public function updateProfile(int $userId, array $body): array
    {
        $displayName = validatedProfile($body);
        return ['profile' => $this->repository->saveProfile($userId, $displayName)];
    }

    public function preferences(int $userId): array
    {
        $preferences = $this->repository->preferencesByUserId($userId);
        if (!$preferences) {
            throw new ApiException(404, 'preferences_not_found', 'Account preferences were not found.');
        }
        return ['preferences' => $preferences];
    }

    public function updatePreferences(int $userId, array $body): array
    {
        return ['preferences' => $this->repository->savePreferences($userId, validatedPreferences($body))];
    }
}

final class PuzzleService
{
    private PuzzleRepository $repository;

    public function __construct(PuzzleRepository $repository)
    {
        $this->repository = $repository;
    }

    public function create(int $userId, array $body): array
    {
        $configuration = validatedPuzzleConfiguration($body);
        $puzzleId = $this->repository->createPuzzle(
            $userId,
            $configuration['boardSize'],
            $configuration['theme'],
            $configuration['board']
        );
        return ['puzzle' => ['puzzleId' => $puzzleId] + $configuration];
    }

    public function listForUser(int $userId): array
    {
        return ['puzzles' => $this->repository->puzzlesForUser($userId)];
    }

    public function get(int $userId, int $puzzleId): array
    {
        $puzzle = $this->repository->puzzleById($puzzleId);
        if (!$puzzle) {
            throw new ApiException(404, 'not_found', 'The requested puzzle was not found.');
        }
        $ownerId = $puzzle['ownerUserId'] ?? null;
        if ($ownerId !== null && (int) $ownerId !== $userId) {
            throw new ApiException(404, 'not_found', 'The requested puzzle was not found.');
        }
        PuzzleRules::assertBoard($puzzle['board'], (int) $puzzle['boardSize']);
        if (!PuzzleRules::isSolvable($puzzle['board'], (int) $puzzle['boardSize'])) {
            throw new ApiException(500, 'invalid_stored_puzzle', 'The stored puzzle is not solvable.');
        }
        return ['puzzle' => $puzzle];
    }
}

final class GameService
{
    private PuzzleRepository $repository;

    public function __construct(PuzzleRepository $repository)
    {
        $this->repository = $repository;
    }

    public function start(int $userId, array $body): array
    {
        $size = validatedBoardSize($body['boardSize'] ?? null);
        $theme = validatedTheme($body['theme'] ?? null);
        $preferences = $this->repository->preferencesByUserId($userId);
        $completedRuns = $this->repository->latestCompletedRuns($userId, 3);
        $difficulty = count($completedRuns) >= 3 &&
            PuzzleRules::isDifficulty($preferences['difficulty'] ?? null)
            ? $preferences['difficulty']
            : 'standard';
        $board = PuzzleRules::shuffle($size, $difficulty);
        $sessionId = PuzzleRules::uuid();
        $startTime = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $startedAt = $startTime->format('Y-m-d H:i:s');
        $session = $this->repository->createGameSession(
            $sessionId,
            $userId,
            $size,
            $theme,
            $difficulty,
            $board,
            $startedAt
        );
        if (!$session) {
            throw new ApiException(409, 'active_game_exists', 'Abandon the existing active game before starting another.');
        }
        $puzzleId = (int) ($session['puzzleId'] ?? 0);
        if ($puzzleId < 1) {
            throw new RuntimeException('The game repository returned an invalid puzzle identifier.');
        }

        return [
            'sessionId' => $sessionId,
            'puzzleId' => $puzzleId,
            'boardSize' => $size,
            'theme' => $theme,
            'difficulty' => $difficulty,
            'board' => $board,
            'startedAt' => $startTime->format(DateTimeInterface::ATOM),
            'serverNow' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM),
        ];
    }

    public function move(int $userId, array $body): array
    {
        $sessionId = validatedSessionId($body);
        $tileIndex = filter_var($body['tileIndex'] ?? null, FILTER_VALIDATE_INT);
        if ($tileIndex === false || $tileIndex < 0 || $tileIndex > 99) {
            throw new ApiException(422, 'invalid_tile_index', 'The tile index is invalid.');
        }

        $session = $this->ownedActiveSession($userId, $sessionId);
        $size = (int) $session['boardSize'];
        $board = $session['currentBoard'];
        if (!is_array($board)) {
            throw new ApiException(500, 'invalid_stored_board', 'The stored session board is invalid.');
        }
        $nextBoard = PuzzleRules::slide($board, $size, $tileIndex);
        if ($nextBoard === null) {
            throw new ApiException(422, 'illegal_move', 'The selected tile cannot slide in a straight row or column.');
        }

        $moveCount = (int) $session['moveCount'];
        $saved = $this->repository->recordGameMove(
            $sessionId,
            $userId,
            $moveCount,
            $tileIndex,
            $nextBoard,
            gmdate('Y-m-d H:i:s')
        );
        if (!$saved) {
            throw new ApiException(409, 'game_state_conflict', 'The game changed before this move could be saved.');
        }
        return [
            'sessionId' => $sessionId,
            'board' => $nextBoard,
            'moveCount' => $moveCount + 1,
            'solved' => PuzzleRules::isSolved($nextBoard, $size),
        ];
    }

    public function pause(int $userId, array $body): array
    {
        $sessionId = validatedSessionId($body);
        $session = $this->ownedActiveSession($userId, $sessionId);
        if (!empty($session['pausedAt'])) {
            throw new ApiException(409, 'game_already_paused', 'This game is already paused.');
        }
        if (!$this->repository->pauseGameSession($sessionId, $userId, gmdate('Y-m-d H:i:s'))) {
            throw new ApiException(409, 'game_state_conflict', 'The game changed before it could be paused.');
        }
        return ['sessionId' => $sessionId, 'status' => 'paused'];
    }

    public function resume(int $userId, array $body): array
    {
        $sessionId = validatedSessionId($body);
        $session = $this->repository->gameSessionById($sessionId);
        if (!$session || (int) $session['userId'] !== $userId) {
            throw new ApiException(404, 'not_found', 'The requested game session was not found.');
        }
        if (($session['status'] ?? '') !== 'active' || empty($session['pausedAt'])) {
            throw new ApiException(409, 'game_not_paused', 'Only a paused active game can be resumed.');
        }
        if (!$this->repository->resumeGameSession($sessionId, $userId, gmdate('Y-m-d H:i:s'))) {
            throw new ApiException(409, 'game_state_conflict', 'The game changed before it could be resumed.');
        }
        return ['sessionId' => $sessionId, 'status' => 'active'];
    }

    public function complete(int $userId, array $body): array
    {
        $sessionId = validatedSessionId($body);
        $session = $this->repository->gameSessionById($sessionId);
        if (!$session || (int) $session['userId'] !== $userId) {
            throw new ApiException(404, 'not_found', 'The requested game session was not found.');
        }
        if (($session['status'] ?? '') !== 'active') {
            throw new ApiException(409, 'duplicate_completion', 'Only an active game can be completed once.');
        }
        if (!empty($session['pausedAt'])) {
            throw new ApiException(409, 'game_paused', 'Resume the game before completing it.');
        }
        $size = (int) $session['boardSize'];
        $board = $session['currentBoard'];
        if (!is_array($board) || !PuzzleRules::isSolved($board, $size)) {
            throw new ApiException(409, 'puzzle_not_solved', 'The server-maintained puzzle is not solved.');
        }

        $moveCount = (int) $session['moveCount'];
        $completedAt = gmdate('Y-m-d H:i:s');
        $elapsedSeconds = max(
            0,
            $this->elapsedSeconds((string) $session['startedAt'], $completedAt) -
                (int) ($session['pausedSeconds'] ?? 0)
        );
        $run = [
            'boardSize' => $size,
            'difficulty' => (string) $session['difficulty'],
            'elapsedSeconds' => $elapsedSeconds,
            'moveCount' => $moveCount,
        ];
        $score = PuzzleRules::performanceScore($run);
        $preferences = $this->repository->preferencesByUserId($userId);
        $previousDifficulty = PuzzleRules::isDifficulty($preferences['difficulty'] ?? null)
            ? $preferences['difficulty']
            : (string) $session['difficulty'];
        $chronological = array_reverse($this->repository->latestCompletedRuns($userId, 2));
        $chronological[] = $run;
        $nextDifficulty = PuzzleRules::nextDifficulty($chronological, $previousDifficulty);
        $transition = null;
        if ($nextDifficulty !== $previousDifficulty && count($chronological) >= 3) {
            $scores = array_map([PuzzleRules::class, 'performanceScore'], array_slice($chronological, -3));
            $transition = [
                'previousDifficulty' => $previousDifficulty,
                'nextDifficulty' => $nextDifficulty,
                'sampleSize' => count($scores),
                'averagePerformanceScore' => array_sum($scores) / count($scores),
            ];
        }
        if (!$this->repository->completeGameSession(
            $sessionId,
            $userId,
            $completedAt,
            $elapsedSeconds,
            $moveCount,
            $score,
            $transition
        )) {
            throw new ApiException(409, 'duplicate_completion', 'This game result has already been recorded.');
        }

        return [
            'result' => $run + ['completedAt' => $completedAt, 'performanceScore' => $score],
            'difficulty' => [
                'previous' => $previousDifficulty,
                'current' => $nextDifficulty,
                'sampleSize' => count($chronological),
            ],
        ];
    }

    public function abandon(int $userId, array $body): array
    {
        $sessionId = validatedSessionId($body);
        $session = $this->repository->gameSessionById($sessionId);
        if (!$session || (int) $session['userId'] !== $userId) {
            throw new ApiException(404, 'not_found', 'The requested game session was not found.');
        }
        if (($session['status'] ?? '') !== 'active') {
            throw new ApiException(409, 'game_not_active', 'Only an active game can be abandoned.');
        }
        if (!$this->repository->abandonGameSession($sessionId, $userId, gmdate('Y-m-d H:i:s'))) {
            throw new ApiException(409, 'game_state_conflict', 'The game changed before it could be abandoned.');
        }
        return ['sessionId' => $sessionId, 'status' => 'abandoned'];
    }

    private function ownedActiveSession(int $userId, string $sessionId): array
    {
        $session = $this->repository->gameSessionById($sessionId);
        if (!$session || (int) $session['userId'] !== $userId) {
            throw new ApiException(404, 'not_found', 'The requested game session was not found.');
        }
        if (($session['status'] ?? '') !== 'active') {
            throw new ApiException(409, 'game_not_active', 'Moves are accepted only for an active game.');
        }
        if (!empty($session['pausedAt'])) {
            throw new ApiException(409, 'game_paused', 'Resume the game before making a move.');
        }
        return $session;
    }

    private function elapsedSeconds(string $startedAt, string $completedAt): int
    {
        try {
            $start = new DateTimeImmutable($startedAt, new DateTimeZone('UTC'));
            $end = new DateTimeImmutable($completedAt, new DateTimeZone('UTC'));
        } catch (Throwable $error) {
            throw new ApiException(500, 'invalid_stored_time', 'The stored game timestamps are invalid.');
        }
        return max(0, $end->getTimestamp() - $start->getTimestamp());
    }
}

final class PlayerDataService
{
    private PuzzleRepository $repository;

    public function __construct(PuzzleRepository $repository)
    {
        $this->repository = $repository;
    }

    public function history(int $userId): array
    {
        return ['history' => $this->repository->gameHistory($userId, 100)];
    }

    public function difficultyHistory(int $userId): array
    {
        return ['history' => $this->repository->difficultyHistory($userId, 100)];
    }

    public function analytics(int $userId): array
    {
        $runs = $this->repository->completedRuns($userId);
        $count = count($runs);
        $elapsed = array_map(static function (array $run): int {
            return (int) ($run['elapsedSeconds'] ?? 0);
        }, $runs);
        $moves = array_map(static function (array $run): int {
            return (int) ($run['moveCount'] ?? 0);
        }, $runs);
        $scores = array_map([PuzzleRules::class, 'performanceScore'], $runs);
        return [
            'analytics' => [
                'completedGames' => $count,
                'averageElapsedSeconds' => $count ? array_sum($elapsed) / $count : null,
                'averageMoves' => $count ? array_sum($moves) / $count : null,
                'bestPerformance' => $scores ? min($scores) : null,
                'byBoardSize' => $this->countBy($runs, 'boardSize'),
                'byDifficulty' => $this->countBy($runs, 'difficulty'),
            ],
        ];
    }

    public function leaderboard(array $filters): array
    {
        $candidates = $this->repository->leaderboardCandidates(
            $filters['boardSize'],
            $filters['difficulty'],
            $filters['period']
        );
        $entries = [];
        foreach ($candidates as $candidate) {
            $candidate['performanceScore'] = PuzzleRules::performanceScore($candidate);
            $entries[] = $candidate;
        }

        usort($entries, static function (array $left, array $right): int {
            foreach (['performanceScore', 'elapsedSeconds', 'moveCount'] as $field) {
                $comparison = $left[$field] <=> $right[$field];
                if ($comparison !== 0) {
                    return $comparison;
                }
            }
            $dateComparison = strcmp((string) $left['completedAt'], (string) $right['completedAt']);
            if ($dateComparison !== 0) {
                return $dateComparison;
            }
            return strcmp((string) $left['sessionId'], (string) $right['sessionId']);
        });

        $entries = array_slice($entries, 0, 50);
        foreach ($entries as $index => &$entry) {
            $entry = [
                'rank' => $index + 1,
                'displayName' => (string) ($entry['displayName'] ?? 'Workshop player'),
                'elapsedSeconds' => (int) $entry['elapsedSeconds'],
                'moveCount' => (int) $entry['moveCount'],
                'completedAt' => (string) $entry['completedAt'],
            ];
        }
        unset($entry);

        return [
            'filters' => $filters,
            'entries' => $entries,
            'ranking' => 'normalized performance, then time, moves, and completion time',
        ];
    }

    private function countBy(array $runs, string $field): array
    {
        $counts = [];
        foreach ($runs as $run) {
            $key = (string) ($run[$field] ?? 'unknown');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ksort($counts);
        return $counts;
    }
}
