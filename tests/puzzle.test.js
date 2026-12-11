const test = require("node:test");
const assert = require("node:assert/strict");
const Puzzle = require("../js/puzzle.js");

test("shuffles every supported board into an unsolved, solvable arrangement", () => {
    for (const size of Puzzle.BOARD_SIZES) {
        for (let attempt = 0; attempt < 12; attempt++) {
            const board = Puzzle.shuffleBoard(size);
            assert.equal(board.length, size * size);
            assert.equal(new Set(board).size, size * size);
            assert.equal(Puzzle.isSolvable(board, size), true);
            assert.equal(Puzzle.isSolved(board), false);
        }
    }
});

test("difficulty-specific shuffle lengths still produce solvable, unfinished boards", () => {
    for (const size of Puzzle.BOARD_SIZES) {
        for (const difficulty of Puzzle.DIFFICULTIES) {
            const board = Puzzle.shuffleBoard(size, undefined, difficulty);
            assert.equal(Puzzle.isSolvable(board, size), true);
            assert.equal(Puzzle.isSolved(board), false);
        }
    }
});

test("supports a legal strategic row slide and rejects an off-row/column move", () => {
    const board = [1, 2, 3, 4, 5, 6, 0, 7, 9, 10, 11, 8, 13, 14, 15, 12];
    assert.deepEqual(Puzzle.slide(board, 4, 7), [
        1, 2, 3, 4, 5, 6, 7, 0, 9, 10, 11, 8, 13, 14, 15, 12
    ]);
    assert.equal(Puzzle.slide(board, 4, 0), null);
    assert.equal(Puzzle.slide(board, 4, 6), null);
    assert.equal(Puzzle.slide(board, 4, -1), null);
    assert.deepEqual(
        Puzzle.slide([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 0, 13, 14, 15, 12], 4, 15),
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 0]
    );
    assert.deepEqual(
        Puzzle.slide([1, 2, 3, 4, 5, 6, 7, 0, 9, 10, 11, 12, 13, 14, 15, 8], 4, 4),
        [1, 2, 3, 4, 0, 5, 6, 7, 9, 10, 11, 12, 13, 14, 15, 8]
    );
    assert.deepEqual(
        Puzzle.slide([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 0], 4, 7),
        [1, 2, 3, 4, 5, 6, 7, 0, 9, 10, 11, 8, 13, 14, 15, 12]
    );
});

test("detects solvability parity on odd and even boards", () => {
    assert.equal(Puzzle.isSolvable(Puzzle.createSolvedBoard(3), 3), true);
    assert.equal(Puzzle.isSolvable([2, 1, 3, 4, 5, 6, 7, 8, 0], 3), false);
    assert.equal(Puzzle.isSolvable(Puzzle.createSolvedBoard(4), 4), true);
    assert.equal(Puzzle.isSolvable([2, 1, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 0], 4), false);
});

test("difficulty does not change until three completed runs and uses only the last three", () => {
    const quick = { boardSize: 4, seconds: 10, moves: 5 };
    const slow = { boardSize: 4, seconds: 3000, moves: 500 };

    assert.equal(Puzzle.nextDifficulty([quick, quick], "standard"), "standard");
    assert.equal(Puzzle.nextDifficulty([slow, slow, slow], "standard"), "easy");
    assert.equal(Puzzle.nextDifficulty([quick, quick, quick], "standard"), "challenge");
    assert.equal(Puzzle.nextDifficulty([slow, slow, slow, quick, quick, quick], "standard"), "challenge");
    assert.equal(Puzzle.nextDifficulty([quick, quick, quick], "challenge"), "challenge");
    assert.equal(Puzzle.nextDifficulty([slow, slow, slow], "easy"), "easy");
});

test("difficulty levels have progressively tighter hint and preview allowances", () => {
    assert.deepEqual(Puzzle.limitsFor("easy"), { hints: 4, previews: 3 });
    assert.deepEqual(Puzzle.limitsFor("standard"), { hints: 3, previews: 2 });
    assert.deepEqual(Puzzle.limitsFor("challenge"), { hints: 1, previews: 1 });
});

test("performance scoring normalizes both board size and the difficulty played", () => {
    const easyRun = { boardSize: 4, difficulty: "easy", seconds: 80, moves: 48 };
    const challengeRun = { boardSize: 4, difficulty: "challenge", seconds: 80, moves: 48 };
    const doubledBoard = { boardSize: 6, difficulty: "standard", seconds: 280, moves: 175 };

    assert.ok(Puzzle.runScore(challengeRun) > Puzzle.runScore(easyRun));
    assert.equal(
        Puzzle.runScore(doubledBoard),
        Puzzle.runScore({ boardSize: 4, difficulty: "standard", seconds: 120, moves: 75 })
    );
});

test("a hint identifies the legal slide with the best immediate Manhattan score", () => {
    for (const size of Puzzle.BOARD_SIZES) {
        const board = Puzzle.shuffleBoard(size);
        const index = Puzzle.hintMove(board, size);
        assert.notEqual(index, null);
        assert.notEqual(Puzzle.slide(board, size, index), null);
        const moveDistance = Puzzle.manhattanDistance(Puzzle.slide(board, size, index), size);
        const bestAvailableDistance = Math.min(...board
            .map((_, candidate) => Puzzle.slide(board, size, candidate))
            .filter(Boolean)
            .map((nextBoard) => Puzzle.manhattanDistance(nextBoard, size)));
        assert.equal(moveDistance, bestAvailableDistance);
    }
});
