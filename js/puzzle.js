(function (root) {
    const BOARD_SIZES = [3, 4, 6, 8, 10];
    const DIFFICULTIES = ["easy", "standard", "challenge"];

    function createSolvedBoard(size) {
        return Array.from({ length: size * size }, (_, index) =>
            index === size * size - 1 ? 0 : index + 1
        );
    }

    function isSolved(board) {
        return board.every((value, index) =>
            value === (index === board.length - 1 ? 0 : index + 1)
        );
    }

    function isSolvable(board, size) {
        let inversions = 0;
        const tiles = board.filter((value) => value !== 0);

        for (let i = 0; i < tiles.length; i++) {
            for (let j = i + 1; j < tiles.length; j++) {
                if (tiles[i] > tiles[j]) {
                    inversions++;
                }
            }
        }

        if (size % 2 === 1) {
            return inversions % 2 === 0;
        }

        const blankRowFromBottom = size - Math.floor(board.indexOf(0) / size);
        return (inversions + blankRowFromBottom) % 2 === 1;
    }

    function legalNeighbors(blankIndex, size) {
        const row = Math.floor(blankIndex / size);
        const col = blankIndex % size;
        const neighbors = [];
        if (row > 0) neighbors.push(blankIndex - size);
        if (row < size - 1) neighbors.push(blankIndex + size);
        if (col > 0) neighbors.push(blankIndex - 1);
        if (col < size - 1) neighbors.push(blankIndex + 1);
        return neighbors;
    }

    function shuffleBoard(size, random, difficulty) {
        const randomValue = random || Math.random;
        const shuffleFactors = { easy: 8, standard: 12, challenge: 16 };
        const shuffled = createSolvedBoard(size);
        let blankIndex = shuffled.length - 1;
        let previousBlank = -1;
        const steps = size * size * (shuffleFactors[difficulty] || shuffleFactors.standard);

        for (let step = 0; step < steps; step++) {
            let choices = legalNeighbors(blankIndex, size).filter(
                (index) => index !== previousBlank
            );
            if (choices.length === 0) {
                choices = legalNeighbors(blankIndex, size);
            }
            const nextIndex = choices[Math.floor(randomValue() * choices.length)];
            shuffled[blankIndex] = shuffled[nextIndex];
            shuffled[nextIndex] = 0;
            previousBlank = blankIndex;
            blankIndex = nextIndex;
        }

        if (isSolved(shuffled)) {
            const nextIndex = legalNeighbors(blankIndex, size)[0];
            shuffled[blankIndex] = shuffled[nextIndex];
            shuffled[nextIndex] = 0;
        }

        return shuffled;
    }

    function slide(board, size, tileIndex) {
        if (
            !Number.isInteger(tileIndex) ||
            tileIndex < 0 ||
            tileIndex >= board.length ||
            board[tileIndex] === 0
        ) {
            return null;
        }

        const blankIndex = board.indexOf(0);
        const sameRow = Math.floor(tileIndex / size) === Math.floor(blankIndex / size);
        const sameColumn = tileIndex % size === blankIndex % size;
        if (!sameRow && !sameColumn) {
            return null;
        }

        const nextBoard = board.slice();
        const direction = sameRow
            ? Math.sign(tileIndex - blankIndex)
            : Math.sign(tileIndex - blankIndex) * size;
        let empty = blankIndex;
        while (empty !== tileIndex) {
            const next = empty + direction;
            nextBoard[empty] = nextBoard[next];
            empty = next;
        }
        nextBoard[tileIndex] = 0;
        return nextBoard;
    }

    function manhattanDistance(board, size) {
        return board.reduce((distance, value, index) => {
            if (value === 0) return distance;
            const target = value - 1;
            return distance +
                Math.abs(Math.floor(index / size) - Math.floor(target / size)) +
                Math.abs((index % size) - (target % size));
        }, 0);
    }

    function hintMove(board, size) {
        let bestMove = null;
        let bestDistance = Infinity;
        for (let index = 0; index < board.length; index++) {
            const nextBoard = slide(board, size, index);
            if (!nextBoard) continue;
            const distance = manhattanDistance(nextBoard, size);
            if (distance < bestDistance) {
                bestMove = index;
                bestDistance = distance;
            }
        }
        return bestMove;
    }

    function runScore(run) {
        const tileCount = run.boardSize * run.boardSize - 1;
        const targets = {
            easy: { secondsPerTile: 10, movesPerTile: 6 },
            standard: { secondsPerTile: 8, movesPerTile: 5 },
            challenge: { secondsPerTile: 6, movesPerTile: 4 }
        };
        const target = targets[run.difficulty] || targets.standard;
        const timeRatio = run.seconds / (tileCount * target.secondsPerTile);
        const moveRatio = run.moves / (tileCount * target.movesPerTile);
        return (timeRatio + moveRatio) / 2;
    }

    function nextDifficulty(completedRuns, currentDifficulty) {
        const current = DIFFICULTIES.includes(currentDifficulty)
            ? currentDifficulty
            : "standard";
        if (completedRuns.length < 3) return current;

        const recent = completedRuns.slice(-3);
        const average = recent.reduce((sum, run) => sum + runScore(run), 0) / recent.length;
        const currentIndex = DIFFICULTIES.indexOf(current);
        if (average < 0.6 && currentIndex < DIFFICULTIES.length - 1) {
            return DIFFICULTIES[currentIndex + 1];
        }
        if (average > 1.25 && currentIndex > 0) {
            return DIFFICULTIES[currentIndex - 1];
        }
        return current;
    }

    function limitsFor(difficulty) {
        const limits = {
            easy: { hints: 4, previews: 3 },
            standard: { hints: 3, previews: 2 },
            challenge: { hints: 1, previews: 1 }
        };
        return limits[difficulty] || limits.standard;
    }

    const api = {
        BOARD_SIZES,
        DIFFICULTIES,
        createSolvedBoard,
        isSolved,
        isSolvable,
        shuffleBoard,
        slide,
        hintMove,
        manhattanDistance,
        runScore,
        nextDifficulty,
        limitsFor
    };

    if (typeof module !== "undefined" && module.exports) {
        module.exports = api;
    }
    root.Puzzle = api;
})(typeof globalThis !== "undefined" ? globalThis : this);
