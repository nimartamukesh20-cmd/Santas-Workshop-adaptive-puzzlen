const Puzzle = window.Puzzle;
const api = window.workshopApi || new window.PuzzleApi.Client();
window.workshopApi = api;
const allowedThemes = ["winter", "santa", "gingerbread"];
let boardSize = 4;
let theme = "winter";
let board = Puzzle.createSolvedBoard(boardSize);
let moves = 0;
let seconds = 0;
let timer = null;
let phase = "ready";
let currentDifficulty = "standard";
let hintsLeft = 0;
let previewsLeft = 0;
let focusedTileIndex = 0;
let hintedIndex = null;
let activeRemoteSession = null;
let audioPermissionGranted = false;
let completedRuns = [];
let abandonedRuns = 0;
let hintTimeout = null;
let previewTimeout = null;
let gameGeneration = 0;
let localInteractions = 0;
const pendingServerOperations = new Set();

const $ = (id) => document.getElementById(id);
const boardElement = $("board");
const statusElement = $("status");
const audio = {
    context: null,
    masterGain: null,
    enabled: false,
    muted: false,
    notes: [523.25, 659.25, 783.99, 659.25, 587.33, 698.46, 880, 698.46],
    noteIndex: 0,
    timer: null,
    activeMusic: []
};
function formatTime(value) {
    const mins = Math.floor(value / 60);
    const remainingSecs = value % 60;
    return String(mins).padStart(2, "0") + ":" + String(remainingSecs).padStart(2, "0");
}

function startTimer() {
    if (timer !== null) clearInterval(timer);
    timer = setInterval(() => {
        seconds++;
        $("time").textContent = formatTime(seconds);
    }, 1000);
}

function setStatus(message) {
    statusElement.textContent = message;
}

function updateStats() {
    $("moves").textContent = moves;
    $("time").textContent = formatTime(seconds);
    $("hints").textContent = hintsLeft;
    $("previews").textContent = previewsLeft;
    $("difficulty").textContent = currentDifficulty[0].toUpperCase() + currentDifficulty.slice(1);
    $("completed-count").textContent = completedRuns.length;
    $("abandoned-count").textContent = abandonedRuns;

    if (completedRuns.length === 0) {
        $("performance").textContent = "No completed runs yet";
    } else {
        const recent = completedRuns.slice(-3);
        const average = recent.reduce((sum, run) => sum + Puzzle.runScore(run), 0) / recent.length;
        $("performance").textContent = `${recent.length} recent run${recent.length === 1 ? "" : "s"} · ${average.toFixed(2)} efficiency`;
    }

    $("hint").disabled = phase !== "playing" || hintsLeft === 0;
    $("preview").disabled = phase !== "playing" || previewsLeft === 0;
    $("pause").disabled = phase !== "playing" && phase !== "paused";
    $("restart").disabled = phase === "ready" || phase === "completed";
    $("start").textContent = phase === "ready" ? "Start Game" : "Start New Game";
    $("pause").textContent = phase === "paused" ? "Resume" : "Pause";
}

function updateBoardImageSize() {
    boardElement.style.setProperty("--image-size", `${boardElement.clientWidth}px`);
}

function drawBoard() {
    boardElement.style.setProperty("--board-size", boardSize);
    boardElement.tabIndex = phase === "playing" ? -1 : 0;
    updateBoardImageSize();
    boardElement.replaceChildren();
    const tileSize = boardElement.clientWidth / boardSize;
    const emptyIndex = board.indexOf(0);

    board.forEach((value, index) => {
        const tile = document.createElement("button");
        tile.type = "button";
        tile.className = "tile";
        tile.dataset.index = index;
        tile.setAttribute("role", "gridcell");
        tile.tabIndex = focusedTileIndex === index ? 0 : -1;
        tile.style.backgroundImage = `url("images/${theme}.jpg")`;
        tile.style.backgroundSize = "var(--image-size) var(--image-size)";

        if (value === 0) {
            tile.classList.add("empty");
            tile.setAttribute("aria-label", "Empty space");
            tile.style.backgroundImage = "none";
        } else {
            const row = Math.floor((value - 1) / boardSize);
            const col = (value - 1) % boardSize;
            tile.textContent = value;
            tile.setAttribute("aria-label", `Tile ${value}`);
            tile.style.backgroundPosition = `-${col * tileSize}px -${row * tileSize}px`;
            if (Puzzle.slide(board, boardSize, index)) {
                tile.classList.add("movable");
            }
        }

        if (index === hintedIndex) tile.classList.add("hinted");
        tile.disabled = phase !== "playing";
        tile.addEventListener("click", () => moveTile(index));
        boardElement.appendChild(tile);
    });

    boardElement.setAttribute(
        "aria-label",
        `${boardSize} by ${boardSize} sliding puzzle, ${phase === "playing" ? "in progress" : phase}`
    );
    $("paused-cover").hidden = phase !== "paused";
}

function resetRound() {
    clearInterval(timer);
    timer = null;
    clearTimeout(hintTimeout);
    clearTimeout(previewTimeout);
    boardElement.classList.remove("preview");
    hintedIndex = null;
    moves = 0;
    seconds = 0;
    hintsLeft = Puzzle.limitsFor(currentDifficulty).hints;
    previewsLeft = Puzzle.limitsFor(currentDifficulty).previews;
    focusedTileIndex = board.length - 1;
    updateStats();
}

function markAbandoned(reason, keepalive) {
    const active = phase === "playing" || phase === "paused";
    if (!active && pendingServerOperations.size === 0) return Promise.resolve(true);
    if (active) {
        gameGeneration++;
        clearInterval(timer);
        timer = null;
        abandonedRuns++;
        setStatus(`This run was ${reason}; abandoned runs do not affect your difficulty estimate. Results are temporary for this visit.`);
    }
    const remote = active ? activeRemoteSession : null;
    if (active) activeRemoteSession = null;
    let abandonment = Promise.resolve(true);
    if (remote) {
        remote.queue = remote.queue.then(() => {
            return api.abandonGame(
                { sessionId: remote.id },
                { keepalive: Boolean(keepalive) }
            ).then(() => true);
        }).catch((error) => {
            remote.failed = true;
            reportApiFailure(error, "abandon");
            return false;
        });
        abandonment = remote.queue;
    }
    return Promise.all([
        ...Array.from(pendingServerOperations),
        abandonment
    ]).then((results) => results.every((result) => result !== false));
}

function startGame() {
    const context = getAudioContext();
    if (context) {
        audioPermissionGranted = true;
        context.resume().catch(() => {
            setStatus("Audio could not be enabled. The puzzle remains playable.");
        });
    }
    const previousAbandonment = markAbandoned("restarted");
    boardSize = Number($("size").value);
    theme = $("theme").value;
    board = Puzzle.shuffleBoard(boardSize, undefined, currentDifficulty);
    phase = "playing";
    activeRemoteSession = null;
    localInteractions = 0;
    const currentGeneration = ++gameGeneration;
    const startingSize = boardSize;
    resetRound();
    startTimer();
    drawBoard();
    setStatus(api.authenticated
        ? "Game started. Connecting to the saved-game service; play can continue temporarily if it is unavailable."
        : "Game started in temporary mode. Sign in and configure the database API to save results.");

    if (!api.authenticated) return;
    let startTask;
    startTask = previousAbandonment.then((abandoned) => {
        if (!abandoned) {
            if (currentGeneration === gameGeneration && phase === "playing") {
                setStatus("The previous server session could not be abandoned. This new run stays temporary.");
            }
            return false;
        }
        return api.startGame({ boardSize, theme }).then((data) => {
            const serverStartTime = Date.parse(data.startedAt);
            const serverNow = Date.parse(data.serverNow);
            const validBoard = Array.isArray(data.board) &&
                data.board.length === startingSize * startingSize &&
                data.board.every((tile) =>
                    Number.isInteger(tile) && tile >= 0 && tile < startingSize * startingSize
                ) &&
                new Set(data.board).size === startingSize * startingSize &&
                Puzzle.isSolvable(data.board, startingSize) &&
                !Puzzle.isSolved(data.board) &&
                Number.isFinite(serverStartTime) &&
                Number.isFinite(serverNow);
            if (typeof data.sessionId !== "string") {
                throw new Error("The API returned an invalid game session.");
            }
            if (!validBoard) {
                return api.abandonGame({ sessionId: data.sessionId }).then(() => {
                    throw new Error("The API returned an invalid game board.");
                });
            }
            if (
                currentGeneration !== gameGeneration ||
                phase !== "playing" ||
                moves !== 0 ||
                localInteractions !== 0
            ) {
                return api.abandonGame({ sessionId: data.sessionId }).then(() => true);
            }
            board = data.board;
            if (Puzzle.DIFFICULTIES.includes(data.difficulty)) currentDifficulty = data.difficulty;
            activeRemoteSession = {
                id: data.sessionId,
                boardSize: startingSize,
                failed: false,
                queue: Promise.resolve()
            };
            resetRound();
            seconds = Math.floor(Math.max(0, serverNow - serverStartTime) / 1000);
            startTimer();
            drawBoard();
            updateStats();
            setStatus("Saved game session started. Moves and completion are checked by the server.");
            return true;
        });
    }).catch((error) => {
        if (currentGeneration === gameGeneration && phase === "playing") {
            setStatus(`${reportApiFailure(error, "start")} The puzzle remains playable; this run will not be synchronized later.`);
        }
        return false;
    });
    pendingServerOperations.add(startTask);
    startTask.finally(() => pendingServerOperations.delete(startTask));
}

function finishGame() {
    if (phase !== "playing" || !Puzzle.isSolved(board)) return;
    clearInterval(timer);
    timer = null;
    phase = "completed";
    const run = {
        boardSize,
        difficulty: currentDifficulty,
        moves,
        seconds,
        completedAt: new Date().toISOString()
    };
    completedRuns.push(run);
    const previousDifficulty = currentDifficulty;
    currentDifficulty = Puzzle.nextDifficulty(completedRuns, currentDifficulty);
    drawBoard();
    updateStats();
    $("result").textContent =
        `Board: ${boardSize} × ${boardSize} · Moves: ${moves} · Time: ${formatTime(seconds)}. ` +
        `Next difficulty: ${currentDifficulty[0].toUpperCase()}${currentDifficulty.slice(1)}.`;
    if (previousDifficulty !== currentDifficulty) {
        $("progression").textContent =
            `Difficulty changed from ${previousDifficulty} to ${currentDifficulty} using your last three completed runs.`;
    } else if (completedRuns.length < 3) {
        $("progression").textContent =
            `Difficulty stays ${currentDifficulty} until three completed runs are available.`;
    } else {
        $("progression").textContent =
            `Your last three completed runs keep the difficulty at ${currentDifficulty}.`;
    }
    $("message").hidden = false;
    $("playAgain").focus();
    setStatus("Puzzle completed. This result is temporarily available in memory only; database saving is not configured.");
    playVictorySound();
    celebrate();
    const remote = activeRemoteSession;
    activeRemoteSession = null;
    if (remote) {
        const completedGeneration = gameGeneration;
        remote.queue = remote.queue.then(() => {
            if (remote.failed) {
                return api.abandonGame({ sessionId: remote.id }).then(() => {
                    throw new window.PuzzleApi.ApiError("A prior server move was not saved; the session was abandoned.", 0, "game_not_saved");
                });
            }
            return api.completeGame({ sessionId: remote.id }, { keepalive: true });
        }).then((data) => {
            if (completedGeneration !== gameGeneration) return;
            if (data.difficulty && Puzzle.DIFFICULTIES.includes(data.difficulty.current)) {
                currentDifficulty = data.difficulty.current;
                updateStats();
                $("progression").textContent =
                    `Server progression used ${data.difficulty.sampleSize} completed runs; current difficulty is ${currentDifficulty}.`;
            }
            setStatus("Puzzle completed and saved. Time, moves, and solved state were calculated by the server.");
            if (typeof window.refreshAccountData === "function") window.refreshAccountData();
        }).catch((error) => {
            if (completedGeneration === gameGeneration) {
                setStatus(`${reportApiFailure(error, "complete")} The completed puzzle remains playable, but this result was not saved or retried.`);
            }
        });
        const completionTask = remote.queue;
        pendingServerOperations.add(completionTask);
        completionTask.finally(() => pendingServerOperations.delete(completionTask));
    }
}

function moveTile(index) {
    if (phase !== "playing") return false;
    const nextBoard = Puzzle.slide(board, boardSize, index);
    if (!nextBoard) {
        setStatus("That tile cannot slide into the empty space. Choose a tile in the same row or column.");
        return false;
    }

    board = nextBoard;
    moves++;
    localInteractions++;
    focusedTileIndex = index;
    hintedIndex = null;
    queueRemoteMove(index);
    updateStats();
    if (Puzzle.isSolved(board)) {
        finishGame();
    } else {
        drawBoard();
        const focusTarget = boardElement.querySelector(`[data-index="${focusedTileIndex}"]`);
        if (focusTarget) focusTarget.focus();
    }
    return true;
}

function queueRemoteMove(tileIndex) {
    const remote = activeRemoteSession;
    if (!remote || remote.failed) return;
    const generation = gameGeneration;
    const moveVersion = moves;
    remote.queue = remote.queue.then(() => {
        if (remote.failed) return null;
        return api.moveGame({ sessionId: remote.id, tileIndex });
    }).then((data) => {
        if (!data) return;
        if (!Array.isArray(data.board) ||
            data.board.length !== remote.boardSize * remote.boardSize ||
            !Number.isInteger(data.moveCount)) {
            throw new Error("The API returned an invalid move result.");
        }
        if (
            generation === gameGeneration &&
            phase === "playing" &&
            activeRemoteSession === remote &&
            moveVersion === moves
        ) {
            board = data.board;
            moves = data.moveCount;
            updateStats();
            drawBoard();
        }
    }).catch((error) => {
        remote.failed = true;
        setStatus(`${reportApiFailure(error, "move")} The rest of this run stays temporary and will not be synchronized later.`);
    });
}

function onBoardKeyDown(event) {
    if (phase !== "playing") return;
    const emptyIndex = board.indexOf(0);
    const offsets = {
        ArrowUp: emptyIndex - boardSize,
        ArrowDown: emptyIndex + boardSize,
        ArrowLeft: emptyIndex - 1,
        ArrowRight: emptyIndex + 1
    };
    if (!Object.prototype.hasOwnProperty.call(offsets, event.key)) return;

    const target = offsets[event.key];
    if (target < 0 || target >= board.length) return;
    if (
        (event.key === "ArrowLeft" || event.key === "ArrowRight") &&
        Math.floor(target / boardSize) !== Math.floor(emptyIndex / boardSize)
    ) return;
    event.preventDefault();
    moveTile(target);
}

function togglePause() {
    let remoteAction = null;
    if (phase === "playing") {
        phase = "paused";
        clearInterval(timer);
        timer = null;
        boardElement.classList.remove("preview");
        setStatus("Game paused. Resume to continue; the timer is stopped.");
        remoteAction = "pause";
    } else if (phase === "paused") {
        phase = "playing";
        startTimer();
        setStatus("Game resumed.");
        remoteAction = "resume";
    } else {
        return;
    }
    localInteractions++;
    const remote = activeRemoteSession;
    if (remote && !remote.failed) {
        remote.queue = remote.queue.then(() => {
            if (remote.failed) return;
            return remoteAction === "pause"
                ? api.pauseGame({ sessionId: remote.id })
                : api.resumeGame({ sessionId: remote.id });
        }).catch((error) => {
            remote.failed = true;
            setStatus(`${reportApiFailure(error, remoteAction)} The puzzle remains playable locally; this run will not be saved.`);
        });
    }
    drawBoard();
    updateStats();
}

function restartGame() {
    if (phase !== "playing" && phase !== "paused") return;
    markAbandoned("restarted");
    phase = "ready";
    board = Puzzle.createSolvedBoard(boardSize);
    $("message").hidden = true;
    resetRound();
    drawBoard();
    setStatus("Board reset. Press Start Game to begin a new run.");
}

function showHint() {
    if (phase !== "playing" || hintsLeft < 1) return;
    hintsLeft--;
    localInteractions++;
    hintedIndex = Puzzle.hintMove(board, boardSize);
    if (hintedIndex !== null) {
        setStatus(`Hint: try sliding tile ${board[hintedIndex]}. Hints left: ${hintsLeft}.`);
    }
    updateStats();
    drawBoard();
}

function showPreview() {
    if (phase !== "playing" || previewsLeft < 1) return;
    previewsLeft--;
    localInteractions++;
    boardElement.classList.add("preview");
    setStatus(`Picture preview shown briefly. Previews left: ${previewsLeft}.`);
    clearTimeout(previewTimeout);
    previewTimeout = setTimeout(() => boardElement.classList.remove("preview"), 1800);
    updateStats();
}

function reportApiFailure(error, action) {
    const reason = error && error.message ? error.message : "The PHP API request failed.";
    const code = error && error.code ? ` (${error.code})` : "";
    if (error && error.code === "manual_sql_required") {
        return `Temporary mode: the API is waiting for manually written prepared SQL${code}. ${reason}`;
    }
    if (error && error.code === "database_unavailable") {
        return `Temporary mode: the database is unavailable${code}. ${reason}`;
    }
    return `Temporary mode: the ${action} request was not saved${code}. ${reason}`;
}

function getAudioContext() {
    if (!audio.context) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) {
            setStatus("Audio is not supported by this browser; the puzzle remains playable.");
            return null;
        }
        audio.context = new AudioContext();
    }
    return audio.context;
}

function playTone(frequency, duration, volume, waveform) {
    const context = getAudioContext();
    if (!context) return;
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    if (!audio.masterGain) {
        audio.masterGain = context.createGain();
        audio.masterGain.gain.value = audio.muted ? 0 : 1;
        audio.masterGain.connect(context.destination);
    }
    const now = context.currentTime;
    oscillator.type = waveform || "sine";
    oscillator.frequency.value = frequency;
    gain.gain.setValueAtTime(0.0001, now);
    gain.gain.exponentialRampToValueAtTime(volume, now + 0.025);
    gain.gain.exponentialRampToValueAtTime(0.0001, now + duration);
    oscillator.connect(gain);
    gain.connect(audio.masterGain);
    if (audio.enabled) audio.activeMusic.push(oscillator);
    oscillator.addEventListener("ended", () => {
        audio.activeMusic = audio.activeMusic.filter((active) => active !== oscillator);
    }, { once: true });
    oscillator.start(now);
    oscillator.stop(now + duration + 0.03);
}

function scheduleMusicNote() {
    if (!audio.enabled) return;
    const isPlaying = phase === "playing";
    const frequency = audio.notes[audio.noteIndex % audio.notes.length];
    playTone(frequency, isPlaying ? 0.42 : 0.72, isPlaying ? 0.035 : 0.018, "triangle");
    audio.noteIndex++;
    audio.timer = setTimeout(scheduleMusicNote, isPlaying ? 430 : 760);
}

function toggleMusic() {
    if (audio.enabled) {
        audio.enabled = false;
        clearTimeout(audio.timer);
        audio.activeMusic.forEach((oscillator) => {
            try {
                oscillator.stop();
            } catch (error) {
                if (!(error instanceof DOMException)) throw error;
            }
        });
        audio.activeMusic = [];
        $("music-toggle").textContent = "Enable music";
        $("music-toggle").setAttribute("aria-pressed", "false");
        return;
    }

    const context = getAudioContext();
    if (!context) return;
    context.resume().then(() => {
        audio.enabled = true;
        $("music-toggle").textContent = "Stop music";
        $("music-toggle").setAttribute("aria-pressed", "true");
        scheduleMusicNote();
    }).catch(() => {
        setStatus("Audio could not start. Use the music control to try again.");
    });
}

function toggleMute() {
    audio.muted = !audio.muted;
    if (audio.masterGain && audio.context) {
        audio.masterGain.gain.setValueAtTime(
            audio.muted ? 0 : 1,
            audio.context.currentTime
        );
    }
    $("mute-toggle").textContent = audio.muted ? "Unmute" : "Mute";
    $("mute-toggle").setAttribute("aria-pressed", String(audio.muted));
}

function playVictorySound() {
    if (!audioPermissionGranted) return;
    playTone(659.25, 0.18, 0.07, "sine");
    setTimeout(() => playTone(783.99, 0.2, 0.07, "sine"), 140);
    setTimeout(() => playTone(1046.5, 0.38, 0.08, "sine"), 300);
}

function celebrate() {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const canvas = $("confetti");
    const context = canvas.getContext("2d");
    const width = canvas.width = window.innerWidth;
    const height = canvas.height = window.innerHeight;
    const colors = ["#b22222", "#e7b648", "#16814a", "#ffffff"];
    const pieces = Array.from({ length: 110 }, () => ({
        x: Math.random() * width,
        y: -Math.random() * height * 0.4,
        speed: 2 + Math.random() * 4,
        size: 4 + Math.random() * 5,
        color: colors[Math.floor(Math.random() * colors.length)]
    }));
    const started = performance.now();

    function frame(now) {
        context.clearRect(0, 0, width, height);
        pieces.forEach((piece) => {
            piece.y += piece.speed;
            context.fillStyle = piece.color;
            context.fillRect(piece.x, piece.y, piece.size, piece.size * 1.5);
        });
        if (now - started < 1800) {
            requestAnimationFrame(frame);
        } else {
            context.clearRect(0, 0, width, height);
        }
    }
    requestAnimationFrame(frame);
}

$("start").addEventListener("click", startGame);
$("shuffle").addEventListener("click", startGame);
$("pause").addEventListener("click", togglePause);
$("restart").addEventListener("click", restartGame);
$("hint").addEventListener("click", showHint);
$("preview").addEventListener("click", showPreview);
$("music-toggle").addEventListener("click", toggleMusic);
$("mute-toggle").addEventListener("click", toggleMute);
$("theme").addEventListener("change", () => {
    if (allowedThemes.includes($("theme").value)) {
        theme = $("theme").value;
        drawBoard();
    }
});
$("size").addEventListener("change", () => {
    if (phase === "playing" || phase === "paused") markAbandoned("changed");
    boardSize = Number($("size").value);
    board = Puzzle.createSolvedBoard(boardSize);
    phase = "ready";
    resetRound();
    drawBoard();
    setStatus("Board size changed. Start a game when you are ready.");
});
$("dark-mode").addEventListener("click", () => {
    const enabled = document.body.classList.toggle("night");
    $("dark-mode").setAttribute("aria-pressed", String(enabled));
    $("dark-mode").textContent = enabled ? "Day mode" : "Night mode";
});
$("playAgain").addEventListener("click", () => {
    $("message").hidden = true;
    startGame();
    const focusTarget = boardElement.querySelector(`[data-index="${focusedTileIndex}"]`);
    if (focusTarget) focusTarget.focus();
});
$("closeResults").addEventListener("click", () => {
    $("message").hidden = true;
    $("start").focus();
});

window.applyPuzzlePreferences = (preferences) => {
    if (!preferences || typeof preferences !== "object") return;
    if (allowedThemes.includes(preferences.theme)) $("theme").value = preferences.theme;
    if (Puzzle.BOARD_SIZES.includes(Number(preferences.boardSize))) {
        $("size").value = String(preferences.boardSize);
    }
    if (phase === "ready") {
        if (Puzzle.DIFFICULTIES.includes(preferences.difficulty)) {
            currentDifficulty = preferences.difficulty;
        }
        theme = $("theme").value;
        boardSize = Number($("size").value);
        board = Puzzle.createSolvedBoard(boardSize);
        resetRound();
        drawBoard();
        updateStats();
    }
};

window.abandonActiveGame = (reason) => {
    const active = phase === "playing" || phase === "paused";
    const abandonment = markAbandoned(reason || "signed out");
    if (active) {
        phase = "ready";
        board = Puzzle.createSolvedBoard(boardSize);
        $("message").hidden = true;
        resetRound();
        drawBoard();
    }
    return abandonment;
};

window.addEventListener("pagehide", (event) => {
    if (!event.persisted && (phase === "playing" || phase === "paused")) {
        markAbandoned("left the page", true);
    }
});

boardElement.addEventListener("keydown", onBoardKeyDown);
document.addEventListener("keydown", (event) => {
    const message = $("message");
    if (message.hidden) return;
    if (event.key === "Escape") {
        event.preventDefault();
        $("closeResults").click();
    } else if (event.key === "Tab") {
        const focusable = Array.from(message.querySelectorAll("button:not(:disabled)"));
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (!message.contains(document.activeElement)) {
            event.preventDefault();
            first.focus();
        } else if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
});
window.addEventListener("resize", () => {
    updateBoardImageSize();
    drawBoard();
});

resetRound();
drawBoard();
updateStats();
setStatus("Temporary visit mode: results are not saved to a database and will be lost on refresh.");
