<?php
declare(strict_types=1);

interface PuzzleRepository
{
    public function userByEmail(string $email): ?array;
    public function userById(int $userId): ?array;
    public function createUser(string $email, string $passwordHash): array;
    public function recordSuccessfulLogin(int $userId, string $loggedInAt): void;
    public function profileByUserId(int $userId): ?array;
    public function saveProfile(int $userId, string $displayName): array;
    public function preferencesByUserId(int $userId): ?array;
    public function savePreferences(int $userId, array $preferences): array;
    public function createPuzzle(?int $ownerUserId, int $size, string $theme, array $board): int;
    public function puzzleById(int $puzzleId): ?array;
    public function puzzlesForUser(int $userId): array;
    public function createGameSession(
        string $sessionId,
        int $userId,
        int $size,
        string $theme,
        string $difficulty,
        array $board,
        string $startedAt
    ): ?array;
    public function gameSessionById(string $sessionId): ?array;
    public function pauseGameSession(string $sessionId, int $userId, string $pausedAt): bool;
    public function resumeGameSession(string $sessionId, int $userId, string $resumedAt): bool;
    public function recordGameMove(
        string $sessionId,
        int $userId,
        int $expectedMoveCount,
        int $tileIndex,
        array $board,
        string $movedAt
    ): bool;
    public function completeGameSession(
        string $sessionId,
        int $userId,
        string $completedAt,
        int $elapsedSeconds,
        int $moveCount,
        float $performanceScore,
        ?array $difficultyTransition
    ): bool;
    public function abandonGameSession(string $sessionId, int $userId, string $abandonedAt): bool;
    public function latestCompletedRuns(int $userId, int $limit): array;
    public function completedRuns(int $userId): array;
    public function gameHistory(int $userId, int $limit): array;
    public function difficultyHistory(int $userId, int $limit): array;
    public function leaderboardCandidates(int $size, string $difficulty, string $period): array;
}

final class ManualSqlRepository implements PuzzleRepository
{

    private const MANUAL_SQL = [

    'userById' => "SELECT user_id AS userId, email,
        account_status AS accountStatus
        FROM users WHERE user_id = :userId",

    'createUser.insertUser' => "INSERT INTO users
        (email, password_hash)
        VALUES (:email, :passwordHash)",

    'createUser.insertProfile' => "INSERT INTO user_profiles
        (user_id, display_name)
        VALUES (:userId, :displayName)",

    'createUser.insertPreferences' => "INSERT INTO user_preferences
        (user_id) VALUES (:userId)",

    'recordSuccessfulLogin' => "UPDATE users
        SET last_login_at = :loggedInAt
        WHERE user_id = :userId",

    'profileByUserId' => "SELECT display_name AS displayName
        FROM user_profiles WHERE user_id = :userId",

    'saveProfile.update' => "UPDATE user_profiles
        SET display_name = :displayName
        WHERE user_id = :userId",

    'preferencesByUserId' => "SELECT theme,
        preferred_board_size AS boardSize,
        difficulty_preference AS difficulty
        FROM user_preferences WHERE user_id = :userId",

    'savePreferences.update' => "UPDATE user_preferences
        SET theme = :theme, preferred_board_size = :boardSize
        WHERE user_id = :userId",

    'createPuzzle.insert' => "INSERT INTO puzzle_configurations
        (owner_user_id, board_size, theme_key, initial_board)
        VALUES (:ownerUserId, :boardSize, :theme, :board)",

    'puzzleById' => "SELECT puzzle_id AS puzzleId,
        owner_user_id AS ownerUserId,
        board_size AS boardSize, theme_key AS theme,
        initial_board AS board
        FROM puzzle_configurations
        WHERE puzzle_id = :puzzleId",

    'puzzlesForUser' => "SELECT puzzle_id AS puzzleId,
        owner_user_id AS ownerUserId,
        board_size AS boardSize, theme_key AS theme,
        initial_board AS board
        FROM puzzle_configurations
        WHERE owner_user_id = :userId
        OR owner_user_id IS NULL
        ORDER BY puzzle_id DESC",

    'createGameSession.lockUser' => "SELECT user_id AS userId
        FROM users WHERE user_id = :userId FOR UPDATE",

    'createGameSession.findActive' => "SELECT session_id AS sessionId
        FROM game_sessions
        WHERE user_id = :userId AND status = 'active'
        LIMIT 1 FOR UPDATE",

    'createGameSession.insertPuzzle' => "INSERT INTO puzzle_configurations
        (owner_user_id, board_size, theme_key, initial_board)
        VALUES (:ownerUserId, :boardSize, :theme, :board)",

    'createGameSession.insertSession' => "INSERT INTO game_sessions
        (session_id, user_id, puzzle_id, board_size,
        difficulty_at_start, current_board, started_at)
        VALUES (:sessionId, :userId, :puzzleId, :boardSize,
        :difficulty, :currentBoard, :startedAt)",

    'gameSessionById' => "SELECT session_id AS sessionId,
        user_id AS userId, status, board_size AS boardSize,
        difficulty_at_start AS difficulty,
        current_board AS currentBoard,
        move_count AS moveCount, started_at AS startedAt,
        paused_at AS pausedAt, paused_seconds AS pausedSeconds
        FROM game_sessions WHERE session_id = :sessionId",

    'pauseGameSession.update' => "UPDATE game_sessions
        SET paused_at = :pausedAt
        WHERE session_id = :sessionId AND user_id = :userId
        AND status = 'active' AND paused_at IS NULL",

    'resumeGameSession.lockSession' => "SELECT user_id AS userId,
        status, paused_at AS pausedAt,
        paused_seconds AS pausedSeconds
        FROM game_sessions
        WHERE session_id = :sessionId FOR UPDATE",

    'resumeGameSession.update' => "UPDATE game_sessions
        SET paused_at = NULL, paused_seconds = :pausedSeconds
        WHERE session_id = :sessionId AND user_id = :userId
        AND status = 'active' AND paused_at IS NOT NULL
        AND paused_at <= :resumedAt",

    'recordGameMove.lockSession' => "SELECT session_id AS sessionId,
        user_id AS userId, status, board_size AS boardSize,
        difficulty_at_start AS difficulty,
        current_board AS currentBoard,
        move_count AS moveCount, started_at AS startedAt,
        paused_at AS pausedAt, paused_seconds AS pausedSeconds
        FROM game_sessions
        WHERE session_id = :sessionId AND user_id = :userId
        FOR UPDATE",

    'recordGameMove.updateSession' => "UPDATE game_sessions
        SET current_board = :currentBoard,
        move_count = :moveCount, last_move_at = :movedAt
        WHERE session_id = :sessionId AND user_id = :userId
        AND move_count = :expectedMoveCount
        AND status = 'active' AND paused_at IS NULL",

    'recordGameMove.insertMove' => "INSERT INTO game_moves
        (session_id, move_number, tile_index,
        board_after_move, created_at)
        VALUES (:sessionId, :moveNumber, :tileIndex,
        :boardAfterMove, :movedAt)",

    'completeGameSession.lockUser' => "SELECT user_id AS userId
        FROM users WHERE user_id = :userId FOR UPDATE",

    'completeGameSession.lockSession' => "SELECT session_id AS sessionId,
        user_id AS userId, status, board_size AS boardSize,
        difficulty_at_start AS difficulty,
        current_board AS currentBoard,
        move_count AS moveCount, started_at AS startedAt,
        paused_at AS pausedAt, paused_seconds AS pausedSeconds
        FROM game_sessions
        WHERE session_id = :sessionId FOR UPDATE",

    'completeGameSession.preferences' => "SELECT
        difficulty_preference AS difficulty
        FROM user_preferences
        WHERE user_id = :userId FOR UPDATE",

    'completeGameSession.latestRuns' => "SELECT
        board_size AS boardSize, difficulty,
        elapsed_seconds AS elapsedSeconds,
        move_count AS moveCount, completed_at AS completedAt
        FROM game_results WHERE user_id = :userId
        ORDER BY completed_at DESC, result_id DESC
        LIMIT :limit FOR UPDATE",

    'completeGameSession.markCompleted' => "UPDATE game_sessions
        SET status = 'completed', completed_at = :completedAt
        WHERE session_id = :sessionId AND user_id = :userId
        AND move_count = :moveCount
        AND status = 'active' AND paused_at IS NULL",

    'completeGameSession.insertResult' => "INSERT INTO game_results
        (session_id, user_id, board_size, difficulty,
        move_count, elapsed_seconds, performance_score,
        completed_at)
        VALUES (:sessionId, :userId, :boardSize, :difficulty,
        :moveCount, :elapsedSeconds, :performanceScore,
        :completedAt)",

    'completeGameSession.updateDifficulty' => "UPDATE user_preferences
        SET difficulty_preference = :difficulty
        WHERE user_id = :userId",

    'completeGameSession.insertDifficultyHistory' => "INSERT INTO
        difficulty_history
        (user_id, session_id, previous_level, next_level,
        sample_size, average_performance_score)
        VALUES (:userId, :sessionId, :previousDifficulty,
        :nextDifficulty, :sampleSize, :averagePerformanceScore)",

    'abandonGameSession.update' => "UPDATE game_sessions
        SET status = 'abandoned', abandoned_at = :abandonedAt
        WHERE session_id = :sessionId AND user_id = :userId
        AND status = 'active'",

    'latestCompletedRuns' => "SELECT board_size AS boardSize,
        difficulty, elapsed_seconds AS elapsedSeconds,
        move_count AS moveCount, completed_at AS completedAt
        FROM game_results WHERE user_id = :userId
        ORDER BY completed_at DESC, result_id DESC
        LIMIT :limit",

    'completedRuns' => "SELECT board_size AS boardSize,
        difficulty, elapsed_seconds AS elapsedSeconds,
        move_count AS moveCount, completed_at AS completedAt
        FROM game_results WHERE user_id = :userId
        ORDER BY completed_at DESC, result_id DESC",

    'gameHistory' => "SELECT s.session_id AS sessionId,
        s.status, s.board_size AS boardSize,
        s.difficulty_at_start AS difficulty,
        s.move_count AS moveCount,
        s.started_at AS startedAt,
        s.completed_at AS completedAt,
        s.abandoned_at AS abandonedAt,
        r.elapsed_seconds AS elapsedSeconds,
        r.performance_score AS performanceScore
        FROM game_sessions s
        LEFT JOIN game_results r
        ON r.session_id = s.session_id AND r.user_id = s.user_id
        WHERE s.user_id = :userId
        ORDER BY s.started_at DESC, s.session_id DESC
        LIMIT :limit",

    'difficultyHistory' => "SELECT
        previous_level AS fromDifficulty,
        next_level AS toDifficulty,
        sample_size AS sampleSize,
        average_performance_score AS averagePerformanceScore,
        created_at AS createdAt
        FROM difficulty_history WHERE user_id = :userId
        ORDER BY created_at DESC, difficulty_history_id DESC
        LIMIT :limit",

    'leaderboardCandidates' => "SELECT r.session_id AS sessionId,
        p.display_name AS displayName,
        r.board_size AS boardSize, r.difficulty,
        r.elapsed_seconds AS elapsedSeconds,
        r.move_count AS moveCount,
        r.completed_at AS completedAt
        FROM game_results r
        JOIN user_profiles p ON p.user_id = r.user_id
        WHERE r.board_size = :boardSize
        AND r.difficulty = COALESCE(:difficulty, r.difficulty)
        AND r.completed_at >= COALESCE(:since, r.completed_at)",

];

    private PDO $connection;

    public function __construct(PDO $connection)
    {
        $this->connection = $connection;
    }

    private function sqlRequired(string $operation): void
    {
        throw new ApiException(
            501,
            'manual_sql_required',
            'Add your prepared SQL for repository operation "' . $operation . '" before enabling persistence.'
        );
    }

    private function statement(string $operation, array $parameters = []): PDOStatement
    {
        $sql = self::MANUAL_SQL[$operation] ?? null;
        if (!is_string($sql) || trim($sql) === '') {
            $this->sqlRequired($operation);
        }

        $statement = $this->connection->prepare($sql);
        foreach ($parameters as $name => $value) {
            $type = PDO::PARAM_STR;
            if (is_int($value)) {
                $type = PDO::PARAM_INT;
            } elseif (is_bool($value)) {
                $type = PDO::PARAM_BOOL;
            } elseif ($value === null) {
                $type = PDO::PARAM_NULL;
            }
            $statement->bindValue(':' . ltrim((string) $name, ':'), $value, $type);
        }
        $statement->execute();
        return $statement;
    }

    private function one(string $operation, array $parameters = []): ?array
    {
        $row = $this->statement($operation, $parameters)->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function all(string $operation, array $parameters = []): array
    {
        return $this->statement($operation, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function transaction(callable $work)
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->connection->inTransaction()) {
                try {
                    $this->connection->rollBack();
                } catch (Throwable $rollbackError) {
                    error_log('Puzzle repository rollback failed: ' . get_class($rollbackError));
                }
            }
            throw $error;
        }
    }

    private function duplicateKey(PDOException $error): bool
    {
        return (int) ($error->errorInfo[1] ?? 0) === 1062;
    }

    private function assertUserId(int $userId): void
    {
        if ($userId < 1) {
            throw new ApiException(422, 'invalid_user_id', 'A valid account identifier is required.');
        }
    }

    private function assertTheme(string $theme): void
    {
        if (!in_array($theme, ['winter', 'santa', 'gingerbread'], true)) {
            throw new ApiException(422, 'invalid_theme', 'Choose a supported picture theme.');
        }
    }

    private function assertSessionId(string $sessionId): void
    {
        if (!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $sessionId)) {
            throw new ApiException(422, 'invalid_session_id', 'A valid game session ID is required.');
        }
    }

    private function encodeBoard(array $board, int $size): string
    {
        PuzzleRules::assertBoard($board, $size);
        try {
            return json_encode(array_values($board), JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new ApiException(500, 'invalid_board', 'The puzzle board could not be stored.');
        }
    }

    private function decodeBoard($encodedBoard, int $size): array
    {
        if (!is_string($encodedBoard)) {
            throw new ApiException(500, 'invalid_stored_board', 'The stored puzzle board is invalid.');
        }

        try {
            $board = json_decode($encodedBoard, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new ApiException(500, 'invalid_stored_board', 'The stored puzzle board is invalid.');
        }

        if (!is_array($board)) {
            throw new ApiException(500, 'invalid_stored_board', 'The stored puzzle board is invalid.');
        }
        $board = array_values($board);
        try {
            PuzzleRules::assertBoard($board, $size);
        } catch (ApiException $error) {
            throw new ApiException(500, 'invalid_stored_board', 'The stored puzzle board is invalid.');
        }
        return $board;
    }

    private function mapPuzzle(array $row): array
    {
        $size = (int) $row['boardSize'];
        $ownerUserId = $row['ownerUserId'] ?? null;
        return [
            'puzzleId' => (int) $row['puzzleId'],
            'ownerUserId' => $ownerUserId === null ? null : (int) $ownerUserId,
            'boardSize' => $size,
            'theme' => (string) $row['theme'],
            'board' => $this->decodeBoard($row['board'], $size),
        ];
    }

    private function mapSession(array $row): array
    {
        $size = (int) $row['boardSize'];
        return [
            'sessionId' => (string) $row['sessionId'],
            'userId' => (int) $row['userId'],
            'status' => (string) $row['status'],
            'boardSize' => $size,
            'difficulty' => (string) $row['difficulty'],
            'currentBoard' => $this->decodeBoard($row['currentBoard'], $size),
            'moveCount' => (int) $row['moveCount'],
            'startedAt' => (string) $row['startedAt'],
            'pausedAt' => isset($row['pausedAt']) ? (string) $row['pausedAt'] : null,
            'pausedSeconds' => (int) ($row['pausedSeconds'] ?? 0),
        ];
    }

    private function mapCompletedRun(array $row): array
    {
        return [
            'boardSize' => (int) $row['boardSize'],
            'difficulty' => (string) $row['difficulty'],
            'elapsedSeconds' => (int) $row['elapsedSeconds'],
            'moveCount' => (int) $row['moveCount'],
            'completedAt' => (string) $row['completedAt'],
        ];
    }

    private function elapsedBetween(string $start, string $end): int
    {
        try {
            $startTime = new DateTimeImmutable($start, new DateTimeZone('UTC'));
            $endTime = new DateTimeImmutable($end, new DateTimeZone('UTC'));
        } catch (Throwable $error) {
            throw new ApiException(500, 'invalid_stored_time', 'The stored game timestamps are invalid.');
        }

        $seconds = $endTime->getTimestamp() - $startTime->getTimestamp();
        if ($seconds < 0) {
            throw new ApiException(500, 'invalid_stored_time', 'The stored game timestamps are invalid.');
        }
        return $seconds;
    }

    private function transitionMatches(?array $actual, ?array $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }

        return ($actual['previousDifficulty'] ?? null) === $expected['previousDifficulty'] &&
            ($actual['nextDifficulty'] ?? null) === $expected['nextDifficulty'] &&
            (int) ($actual['sampleSize'] ?? 0) === $expected['sampleSize'] &&
            abs((float) ($actual['averagePerformanceScore'] ?? -1) -
                $expected['averagePerformanceScore']) < 0.0000001;
    }

    public function userByEmail(string $email): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT user_id AS userId, email,
                    password_hash AS passwordHash,
                    account_status AS accountStatus
             FROM users
             WHERE email = :email"
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        if ($user === false) {
            return null;
        }

        $user['userId'] = (int) $user['userId'];
        $user['accountStatus'] = (string) $user['accountStatus'];
        return $user;
    }

    public function userById(int $userId): ?array
    {
        $this->assertUserId($userId);
        $user = $this->one('userById', ['userId' => $userId]);
        if ($user === null) {
            return null;
        }
        return [
            'userId' => (int) $user['userId'],
            'email' => (string) $user['email'],
            'accountStatus' => (string) $user['accountStatus'],
        ];
    }

    public function createUser(string $email, string $passwordHash): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 254 ||
            filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
            $passwordHash === '' || strlen($passwordHash) > 255) {
            throw new ApiException(422, 'invalid_account', 'The account details are invalid.');
        }

        return $this->transaction(function () use ($email, $passwordHash): array {
            try {
                $this->statement('createUser.insertUser', [
                    'email' => $email,
                    'passwordHash' => $passwordHash,
                ]);
            } catch (PDOException $error) {
                if ($this->duplicateKey($error)) {
                    throw new ApiException(409, 'email_already_registered', 'An account with this email already exists.');
                }
                throw $error;
            }

            $userId = (int) $this->connection->lastInsertId();
            if ($userId < 1) {
                throw new RuntimeException('The user insert did not return an account identifier.');
            }

            $this->statement('createUser.insertProfile', [
                'userId' => $userId,
                'displayName' => 'Workshop player',
            ]);
            $this->statement('createUser.insertPreferences', ['userId' => $userId]);
            return ['userId' => $userId];
        });
    }

    public function recordSuccessfulLogin(int $userId, string $loggedInAt): void
    {
        $this->assertUserId($userId);
        $this->statement('recordSuccessfulLogin', [
            'userId' => $userId,
            'loggedInAt' => $loggedInAt,
        ]);
    }

    public function profileByUserId(int $userId): ?array
    {
        $this->assertUserId($userId);
        $profile = $this->one('profileByUserId', ['userId' => $userId]);
        return $profile === null ? null : ['displayName' => (string) $profile['displayName']];
    }

    public function saveProfile(int $userId, string $displayName): array
    {
        $this->assertUserId($userId);
        $displayName = trim($displayName);
        $length = preg_match_all('/./us', $displayName);
        if ($displayName === '' || $length === false || $length > 40 ||
            preg_match('/[\x00-\x1f\x7f]/', $displayName)) {
            throw new ApiException(422, 'invalid_profile', 'Display name must be 1 to 40 characters and contain no control characters.');
        }

        $this->statement('saveProfile.update', [
            'userId' => $userId,
            'displayName' => $displayName,
        ]);
        $profile = $this->profileByUserId($userId);
        if ($profile === null) {
            throw new ApiException(404, 'profile_not_found', 'The account profile was not found.');
        }
        return $profile;
    }

    public function preferencesByUserId(int $userId): ?array
    {
        $this->assertUserId($userId);
        $row = $this->one('preferencesByUserId', ['userId' => $userId]);
        if ($row === null) {
            return null;
        }
        return [
            'theme' => (string) $row['theme'],
            'boardSize' => (int) $row['boardSize'],
            'difficulty' => (string) $row['difficulty'],
        ];
    }

    public function savePreferences(int $userId, array $preferences): array
    {
        $this->assertUserId($userId);
        $theme = $preferences['theme'] ?? null;
        $size = filter_var($preferences['boardSize'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($theme) || !in_array($theme, ['winter', 'santa', 'gingerbread'], true) ||
            $size === false || !PuzzleRules::isSupportedSize((int) $size)) {
            throw new ApiException(422, 'invalid_preferences', 'The account preferences are invalid.');
        }

        $this->statement('savePreferences.update', [
            'userId' => $userId,
            'theme' => $theme,
            'boardSize' => (int) $size,
        ]);
        $saved = $this->preferencesByUserId($userId);
        if ($saved === null) {
            throw new ApiException(404, 'preferences_not_found', 'Account preferences were not found.');
        }
        return $saved;
    }

    public function createPuzzle(?int $ownerUserId, int $size, string $theme, array $board): int
    {
        if ($ownerUserId !== null) {
            $this->assertUserId($ownerUserId);
        }
        if (!PuzzleRules::isSupportedSize($size)) {
            throw new ApiException(422, 'invalid_board_size', 'Choose a supported board size.');
        }
        $this->assertTheme($theme);
        PuzzleRules::assertBoard($board, $size);
        if (!PuzzleRules::isSolvable($board, $size) || PuzzleRules::isSolved($board, $size)) {
            throw new ApiException(422, 'invalid_board', 'Stored puzzles must be solvable and unsolved.');
        }

        $this->statement('createPuzzle.insert', [
            'ownerUserId' => $ownerUserId,
            'boardSize' => $size,
            'theme' => $theme,
            'board' => $this->encodeBoard($board, $size),
        ]);
        $puzzleId = (int) $this->connection->lastInsertId();
        if ($puzzleId < 1) {
            throw new RuntimeException('The puzzle insert did not return a puzzle identifier.');
        }
        return $puzzleId;
    }

    public function puzzleById(int $puzzleId): ?array
    {
        if ($puzzleId < 1) {
            throw new ApiException(422, 'invalid_puzzle_id', 'A valid puzzle identifier is required.');
        }
        $row = $this->one('puzzleById', ['puzzleId' => $puzzleId]);
        return $row === null ? null : $this->mapPuzzle($row);
    }

    public function puzzlesForUser(int $userId): array
    {
        $this->assertUserId($userId);
        return array_map([$this, 'mapPuzzle'], $this->all('puzzlesForUser', ['userId' => $userId]));
    }

    public function createGameSession(
        string $sessionId,
        int $userId,
        int $size,
        string $theme,
        string $difficulty,
        array $board,
        string $startedAt
    ): ?array {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);
        if (!PuzzleRules::isSupportedSize($size) || !PuzzleRules::isDifficulty($difficulty)) {
            throw new ApiException(422, 'invalid_game_configuration', 'The game configuration is invalid.');
        }
        $this->assertTheme($theme);
        PuzzleRules::assertBoard($board, $size);
        if (!PuzzleRules::isSolvable($board, $size) || PuzzleRules::isSolved($board, $size)) {
            throw new ApiException(422, 'invalid_board', 'The game board must be solvable and unsolved.');
        }

        return $this->transaction(function () use (
            $sessionId,
            $userId,
            $size,
            $theme,
            $difficulty,
            $board,
            $startedAt
        ): ?array {
            if ($this->one('createGameSession.lockUser', ['userId' => $userId]) === null) {
                throw new ApiException(404, 'not_found', 'The account was not found.');
            }
            $preferences = $this->preferencesByUserId($userId);
            $completedRuns = $this->latestCompletedRuns($userId, 3);
            $currentDifficulty = count($completedRuns) >= 3 &&
                PuzzleRules::isDifficulty($preferences['difficulty'] ?? null)
                ? (string) $preferences['difficulty']
                : 'standard';
            if ($currentDifficulty !== $difficulty) {
                throw new ApiException(
                    409,
                    'difficulty_changed',
                    'Adaptive difficulty changed while the game was starting. Retry the start request.'
                );
            }
            if ($this->one('createGameSession.findActive', ['userId' => $userId]) !== null) {
                return null;
            }

            $this->statement('createGameSession.insertPuzzle', [
                'ownerUserId' => $userId,
                'boardSize' => $size,
                'theme' => $theme,
                'board' => $this->encodeBoard($board, $size),
            ]);
            $puzzleId = (int) $this->connection->lastInsertId();
            if ($puzzleId < 1) {
                throw new RuntimeException('The game puzzle insert did not return an identifier.');
            }

            $this->statement('createGameSession.insertSession', [
                'sessionId' => $sessionId,
                'userId' => $userId,
                'puzzleId' => $puzzleId,
                'boardSize' => $size,
                'difficulty' => $difficulty,
                'currentBoard' => $this->encodeBoard($board, $size),
                'startedAt' => $startedAt,
            ]);
            return ['puzzleId' => $puzzleId];
        });
    }

    public function gameSessionById(string $sessionId): ?array
    {
        $this->assertSessionId($sessionId);
        $row = $this->one('gameSessionById', ['sessionId' => $sessionId]);
        return $row === null ? null : $this->mapSession($row);
    }

    public function pauseGameSession(string $sessionId, int $userId, string $pausedAt): bool
    {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);
        return $this->statement('pauseGameSession.update', [
            'sessionId' => $sessionId,
            'userId' => $userId,
            'pausedAt' => $pausedAt,
        ])->rowCount() === 1;
    }

    public function resumeGameSession(string $sessionId, int $userId, string $resumedAt): bool
    {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);

        return $this->transaction(function () use ($sessionId, $userId, $resumedAt): bool {
            $row = $this->one('resumeGameSession.lockSession', ['sessionId' => $sessionId]);
            if ($row === null) {
                return false;
            }
            $pausedAt = $row['pausedAt'] ?? null;
            if ((int) $row['userId'] !== $userId || (string) $row['status'] !== 'active' ||
                $pausedAt === null) {
                return false;
            }

            $pauseDuration = $this->elapsedBetween((string) $pausedAt, $resumedAt);
            $pausedSeconds = (int) ($row['pausedSeconds'] ?? 0) + $pauseDuration;
            if ($pausedSeconds > 2147483647) {
                throw new ApiException(422, 'invalid_pause_duration', 'The stored pause duration is out of range.');
            }
            return $this->statement('resumeGameSession.update', [
                'sessionId' => $sessionId,
                'userId' => $userId,
                'resumedAt' => $resumedAt,
                'pausedSeconds' => $pausedSeconds,
            ])->rowCount() === 1;
        });
    }

    public function recordGameMove(
        string $sessionId,
        int $userId,
        int $expectedMoveCount,
        int $tileIndex,
        array $board,
        string $movedAt
    ): bool {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);
        if ($expectedMoveCount < 0 || $tileIndex < 0 || $tileIndex > 99) {
            throw new ApiException(422, 'invalid_move', 'The move details are invalid.');
        }

        try {
            return $this->transaction(function () use (
                $sessionId,
                $userId,
                $expectedMoveCount,
                $tileIndex,
                $board,
                $movedAt
            ): bool {
                $row = $this->one('recordGameMove.lockSession', [
                    'sessionId' => $sessionId,
                    'userId' => $userId,
                ]);
                if ($row === null) {
                    return false;
                }
                $session = $this->mapSession($row);
                if ($session['userId'] !== $userId || $session['status'] !== 'active' ||
                    $session['pausedAt'] !== null || $session['moveCount'] !== $expectedMoveCount ||
                    PuzzleRules::isSolved($session['currentBoard'], $session['boardSize'])) {
                    return false;
                }

                $nextBoard = PuzzleRules::slide($session['currentBoard'], $session['boardSize'], $tileIndex);
                if ($nextBoard === null || array_values($board) !== $nextBoard) {
                    return false;
                }

                $updated = $this->statement('recordGameMove.updateSession', [
                    'sessionId' => $sessionId,
                    'userId' => $userId,
                    'expectedMoveCount' => $expectedMoveCount,
                    'currentBoard' => $this->encodeBoard($nextBoard, $session['boardSize']),
                    'moveCount' => $expectedMoveCount + 1,
                    'movedAt' => $movedAt,
                ])->rowCount();
                if ($updated !== 1) {
                    return false;
                }

                $this->statement('recordGameMove.insertMove', [
                    'sessionId' => $sessionId,
                    'moveNumber' => $expectedMoveCount + 1,
                    'tileIndex' => $tileIndex,
                    'boardAfterMove' => $this->encodeBoard($nextBoard, $session['boardSize']),
                    'movedAt' => $movedAt,
                ]);
                return true;
            });
        } catch (PDOException $error) {
            if ($this->duplicateKey($error)) {
                return false;
            }
            throw $error;
        }
    }

    public function completeGameSession(
        string $sessionId,
        int $userId,
        string $completedAt,
        int $elapsedSeconds,
        int $moveCount,
        float $performanceScore,
        ?array $difficultyTransition
    ): bool {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);
        if ($elapsedSeconds < 0 || $moveCount < 0 || !is_finite($performanceScore)) {
            throw new ApiException(422, 'invalid_game_result', 'The completion details are invalid.');
        }

        try {
            return $this->transaction(function () use (
                $sessionId,
                $userId,
                $completedAt,
                $elapsedSeconds,
                $moveCount,
                $performanceScore,
                $difficultyTransition
            ): bool {
                if ($this->one('completeGameSession.lockUser', ['userId' => $userId]) === null) {
                    return false;
                }
                $row = $this->one('completeGameSession.lockSession', ['sessionId' => $sessionId]);
                if ($row === null) {
                    return false;
                }
                $session = $this->mapSession($row);
                if ($session['userId'] !== $userId || $session['status'] !== 'active' ||
                    $session['pausedAt'] !== null || $session['moveCount'] !== $moveCount ||
                    !PuzzleRules::isSolved($session['currentBoard'], $session['boardSize'])) {
                    return false;
                }

                $actualElapsed = max(
                    0,
                    $this->elapsedBetween($session['startedAt'], $completedAt) - $session['pausedSeconds']
                );
                if ($actualElapsed !== $elapsedSeconds) {
                    return false;
                }
                $run = [
                    'boardSize' => $session['boardSize'],
                    'difficulty' => $session['difficulty'],
                    'elapsedSeconds' => $actualElapsed,
                    'moveCount' => $moveCount,
                ];
                $score = PuzzleRules::performanceScore($run);
                if (abs($score - $performanceScore) > 0.0000001) {
                    return false;
                }

                $preferences = $this->one('completeGameSession.preferences', ['userId' => $userId]);
                $previousDifficulty = $preferences !== null &&
                    PuzzleRules::isDifficulty($preferences['difficulty'] ?? null)
                    ? (string) $preferences['difficulty']
                    : $session['difficulty'];
                $recentRuns = array_map(
                    [$this, 'mapCompletedRun'],
                    $this->all('completeGameSession.latestRuns', ['userId' => $userId, 'limit' => 2])
                );
                $chronologicalRuns = array_reverse($recentRuns);
                $chronologicalRuns[] = $run;
                $nextDifficulty = PuzzleRules::nextDifficulty($chronologicalRuns, $previousDifficulty);
                $expectedTransition = null;
                if ($nextDifficulty !== $previousDifficulty && count($chronologicalRuns) >= 3) {
                    $scores = array_map(
                        [PuzzleRules::class, 'performanceScore'],
                        array_slice($chronologicalRuns, -3)
                    );
                    $expectedTransition = [
                        'previousDifficulty' => $previousDifficulty,
                        'nextDifficulty' => $nextDifficulty,
                        'sampleSize' => count($scores),
                        'averagePerformanceScore' => array_sum($scores) / count($scores),
                    ];
                }
                if (!$this->transitionMatches($difficultyTransition, $expectedTransition)) {
                    return false;
                }

                if ($this->statement('completeGameSession.markCompleted', [
                    'sessionId' => $sessionId,
                    'userId' => $userId,
                    'completedAt' => $completedAt,
                    'moveCount' => $moveCount,
                ])->rowCount() !== 1) {
                    return false;
                }
                $this->statement('completeGameSession.insertResult', [
                    'sessionId' => $sessionId,
                    'userId' => $userId,
                    'boardSize' => $session['boardSize'],
                    'difficulty' => $session['difficulty'],
                    'moveCount' => $moveCount,
                    'elapsedSeconds' => $actualElapsed,
                    'performanceScore' => $score,
                    'completedAt' => $completedAt,
                ]);

                if ($expectedTransition !== null) {
                    if ($this->statement('completeGameSession.updateDifficulty', [
                        'userId' => $userId,
                        'difficulty' => $nextDifficulty,
                    ])->rowCount() !== 1) {
                        throw new RuntimeException('The adaptive preference could not be updated.');
                    }
                    $this->statement('completeGameSession.insertDifficultyHistory', [
                        'userId' => $userId,
                        'sessionId' => $sessionId,
                        'previousDifficulty' => $previousDifficulty,
                        'nextDifficulty' => $nextDifficulty,
                        'sampleSize' => $expectedTransition['sampleSize'],
                        'averagePerformanceScore' => $expectedTransition['averagePerformanceScore'],
                    ]);
                }
                return true;
            });
        } catch (PDOException $error) {
            if ($this->duplicateKey($error)) {
                return false;
            }
            throw $error;
        }
    }

    public function abandonGameSession(string $sessionId, int $userId, string $abandonedAt): bool
    {
        $this->assertSessionId($sessionId);
        $this->assertUserId($userId);
        return $this->statement('abandonGameSession.update', [
            'sessionId' => $sessionId,
            'userId' => $userId,
            'abandonedAt' => $abandonedAt,
        ])->rowCount() === 1;
    }

    public function latestCompletedRuns(int $userId, int $limit): array
    {
        $this->assertUserId($userId);
        if ($limit < 1 || $limit > 100) {
            throw new ApiException(422, 'invalid_limit', 'The requested result limit is invalid.');
        }
        return array_map(
            [$this, 'mapCompletedRun'],
            $this->all('latestCompletedRuns', ['userId' => $userId, 'limit' => $limit])
        );
    }

    public function completedRuns(int $userId): array
    {
        $this->assertUserId($userId);
        return array_map(
            [$this, 'mapCompletedRun'],
            $this->all('completedRuns', ['userId' => $userId])
        );
    }

    public function gameHistory(int $userId, int $limit): array
    {
        $this->assertUserId($userId);
        if ($limit < 1 || $limit > 500) {
            throw new ApiException(422, 'invalid_limit', 'The requested history limit is invalid.');
        }
        return array_map(static function (array $row): array {
            return [
                'sessionId' => (string) $row['sessionId'],
                'status' => (string) $row['status'],
                'boardSize' => (int) $row['boardSize'],
                'difficulty' => (string) $row['difficulty'],
                'moveCount' => (int) $row['moveCount'],
                'startedAt' => (string) $row['startedAt'],
                'completedAt' => isset($row['completedAt']) ? (string) $row['completedAt'] : null,
                'abandonedAt' => isset($row['abandonedAt']) ? (string) $row['abandonedAt'] : null,
                'elapsedSeconds' => isset($row['elapsedSeconds']) ? (int) $row['elapsedSeconds'] : null,
                'performanceScore' => isset($row['performanceScore']) ? (float) $row['performanceScore'] : null,
            ];
        }, $this->all('gameHistory', ['userId' => $userId, 'limit' => $limit]));
    }

    public function difficultyHistory(int $userId, int $limit): array
    {
        $this->assertUserId($userId);
        if ($limit < 1 || $limit > 500) {
            throw new ApiException(422, 'invalid_limit', 'The requested history limit is invalid.');
        }
        return array_map(static function (array $row): array {
            return [
                'fromDifficulty' => (string) $row['fromDifficulty'],
                'toDifficulty' => (string) $row['toDifficulty'],
                'sampleSize' => (int) $row['sampleSize'],
                'averagePerformanceScore' => (float) $row['averagePerformanceScore'],
                'createdAt' => (string) $row['createdAt'],
            ];
        }, $this->all('difficultyHistory', ['userId' => $userId, 'limit' => $limit]));
    }

    public function leaderboardCandidates(int $size, string $difficulty, string $period): array
    {
        if (!PuzzleRules::isSupportedSize($size) ||
            ($difficulty !== 'all' && !PuzzleRules::isDifficulty($difficulty)) ||
            !in_array($period, ['week', 'month', 'all'], true)) {
            throw new ApiException(422, 'invalid_leaderboard_filter', 'Leaderboard filters are invalid.');
        }

        $since = null;
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($period === 'week') {
            $since = $now->modify('-7 days')->format('Y-m-d H:i:s');
        } elseif ($period === 'month') {
            $since = $now->modify('-30 days')->format('Y-m-d H:i:s');
        }

        return array_map(static function (array $row): array {
            $displayName = trim((string) ($row['displayName'] ?? ''));
            return [
                'sessionId' => (string) $row['sessionId'],
                'displayName' => $displayName === '' ? 'Workshop player' : $displayName,
                'boardSize' => (int) $row['boardSize'],
                'difficulty' => (string) $row['difficulty'],
                'elapsedSeconds' => (int) $row['elapsedSeconds'],
                'moveCount' => (int) $row['moveCount'],
                'completedAt' => (string) $row['completedAt'],
            ];
        }, $this->all('leaderboardCandidates', [
            'boardSize' => $size,
            'difficulty' => $difficulty === 'all' ? null : $difficulty,
            'since' => $since,
        ]));
    }
}
