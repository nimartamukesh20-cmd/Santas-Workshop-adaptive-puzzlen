<?php
declare(strict_types=1);

final class PuzzleRules
{
    private const SIZES = [3, 4, 6, 8, 10];
    private const DIFFICULTIES = ['easy', 'standard', 'challenge'];
    private const TARGETS = [
        'easy' => ['secondsPerTile' => 10, 'movesPerTile' => 6],
        'standard' => ['secondsPerTile' => 8, 'movesPerTile' => 5],
        'challenge' => ['secondsPerTile' => 6, 'movesPerTile' => 4],
    ];

    public static function supportedSizes(): array
    {
        return self::SIZES;
    }

    public static function difficulties(): array
    {
        return self::DIFFICULTIES;
    }

    public static function isSupportedSize(int $size): bool
    {
        return in_array($size, self::SIZES, true);
    }

    public static function isDifficulty($difficulty): bool
    {
        return is_string($difficulty) && in_array($difficulty, self::DIFFICULTIES, true);
    }

    public static function solvedBoard(int $size): array
    {
        if (!self::isSupportedSize($size)) {
            throw new ApiException(422, 'invalid_board_size', 'The board size is not supported.');
        }

        $board = range(1, $size * $size);
        $board[count($board) - 1] = 0;
        return $board;
    }

    public static function assertBoard(array $board, int $size): void
    {
        if (!self::isSupportedSize($size) || count($board) !== $size * $size) {
            throw new ApiException(422, 'invalid_board', 'The board arrangement is invalid.');
        }

        foreach ($board as $tile) {
            if (!is_int($tile)) {
                throw new ApiException(422, 'invalid_board', 'The board arrangement is invalid.');
            }
        }

        $sorted = $board;
        sort($sorted, SORT_NUMERIC);
        if ($sorted !== range(0, $size * $size - 1)) {
            throw new ApiException(422, 'invalid_board', 'The board must contain each tile exactly once.');
        }
    }

    public static function isSolvable(array $board, int $size): bool
    {
        self::assertBoard($board, $size);
        $tiles = array_values(array_filter($board, static function (int $tile): bool {
            return $tile !== 0;
        }));
        $inversions = 0;
        $count = count($tiles);

        for ($left = 0; $left < $count; $left++) {
            for ($right = $left + 1; $right < $count; $right++) {
                if ($tiles[$left] > $tiles[$right]) {
                    $inversions++;
                }
            }
        }

        if ($size % 2 === 1) {
            return $inversions % 2 === 0;
        }

        $blankRowFromBottom = $size - intdiv((int) array_search(0, $board, true), $size);
        return ($inversions + $blankRowFromBottom) % 2 === 1;
    }

    public static function isSolved(array $board, int $size): bool
    {
        self::assertBoard($board, $size);
        return $board === self::solvedBoard($size);
    }

    public static function shuffle(int $size, string $difficulty = 'standard'): array
    {
        $board = self::solvedBoard($size);
        $blank = count($board) - 1;
        $previousBlank = -1;
        $shuffleFactors = ['easy' => 8, 'standard' => 12, 'challenge' => 16];
        $steps = $size * $size * ($shuffleFactors[$difficulty] ?? $shuffleFactors['standard']);

        for ($step = 0; $step < $steps; $step++) {
            $neighbors = self::neighbors($blank, $size);
            $choices = array_values(array_filter($neighbors, static function (int $index) use ($previousBlank): bool {
                return $index !== $previousBlank;
            }));
            if (!$choices) {
                $choices = $neighbors;
            }

            $next = $choices[random_int(0, count($choices) - 1)];
            $board[$blank] = $board[$next];
            $board[$next] = 0;
            $previousBlank = $blank;
            $blank = $next;
        }

        if (self::isSolved($board, $size)) {
            $next = self::neighbors($blank, $size)[0];
            $board[$blank] = $board[$next];
            $board[$next] = 0;
        }

        return $board;
    }

    public static function slide(array $board, int $size, int $tileIndex): ?array
    {
        self::assertBoard($board, $size);
        if ($tileIndex < 0 || $tileIndex >= count($board) || $board[$tileIndex] === 0) {
            return null;
        }

        $blank = (int) array_search(0, $board, true);
        $sameRow = intdiv($tileIndex, $size) === intdiv($blank, $size);
        $sameColumn = $tileIndex % $size === $blank % $size;
        if (!$sameRow && !$sameColumn) {
            return null;
        }

        $direction = $sameRow
            ? ($tileIndex > $blank ? 1 : -1)
            : ($tileIndex > $blank ? $size : -$size);
        $nextBoard = $board;
        $empty = $blank;
        while ($empty !== $tileIndex) {
            $next = $empty + $direction;
            $nextBoard[$empty] = $nextBoard[$next];
            $empty = $next;
        }
        $nextBoard[$tileIndex] = 0;
        return $nextBoard;
    }

    public static function performanceScore(array $run): float
    {
        $size = (int) ($run['boardSize'] ?? 0);
        $difficulty = $run['difficulty'] ?? null;
        if (!self::isSupportedSize($size) || !self::isDifficulty($difficulty)) {
            throw new ApiException(500, 'invalid_stored_run', 'A stored game result is invalid.');
        }

        $seconds = max(0, (int) ($run['elapsedSeconds'] ?? $run['seconds'] ?? 0));
        $moves = max(0, (int) ($run['moveCount'] ?? $run['moves'] ?? 0));
        $tiles = $size * $size - 1;
        $target = self::TARGETS[$difficulty];
        $timeRatio = $seconds / ($tiles * $target['secondsPerTile']);
        $moveRatio = $moves / ($tiles * $target['movesPerTile']);
        return ($timeRatio + $moveRatio) / 2;
    }

    public static function nextDifficulty(array $completedRuns, string $currentDifficulty): string
    {
        if (!self::isDifficulty($currentDifficulty)) {
            $currentDifficulty = 'standard';
        }
        if (count($completedRuns) < 3) {
            return $currentDifficulty;
        }

        $recent = array_slice($completedRuns, -3);
        $average = array_sum(array_map([self::class, 'performanceScore'], $recent)) / 3;
        $index = array_search($currentDifficulty, self::DIFFICULTIES, true);
        if ($average < 0.6 && $index < count(self::DIFFICULTIES) - 1) {
            return self::DIFFICULTIES[$index + 1];
        }
        if ($average > 1.25 && $index > 0) {
            return self::DIFFICULTIES[$index - 1];
        }
        return $currentDifficulty;
    }

    public static function uuid(): string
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
            substr($hex, 20, 12)
        );
    }

    private static function neighbors(int $index, int $size): array
    {
        $row = intdiv($index, $size);
        $column = $index % $size;
        $result = [];
        if ($row > 0) {
            $result[] = $index - $size;
        }
        if ($row < $size - 1) {
            $result[] = $index + $size;
        }
        if ($column > 0) {
            $result[] = $index - 1;
        }
        if ($column < $size - 1) {
            $result[] = $index + 1;
        }
        return $result;
    }
}
