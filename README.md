# Santa's Workshop – Adaptive Fifteen Puzzle

A browser-based sliding picture puzzle built using royalty-free winter, Santa, and gingerbread artwork from Pixabay. The project features a festive holiday theme while preserving the original visual design and image assets rather than rebuilding the frontend artwork.

## Play

Open `index.html` for a frontend-only visit, or serve the project through PHP
to use the API. Choose a board and theme, then start. Clicking a tile in the
empty space's row or column shifts the intervening tiles; arrow keys slide an
adjacent tile. Pause stops the visible timer. Restart, changing size, starting
another run, signing out during play, and leaving an active server session mark
that run abandoned.

The five board sizes are 3×3, 4×4, 6×6, 8×8, and 10×10. Shuffles are generated
through legal slides and are solvable and unsolved. Easy, Standard, and
Challenge use increasing scramble lengths and progressively lower hint/preview
allowances.

## Accounts and saved data

The account panel includes registration and sign-in forms, profile and
preferences, saved-game history, difficulty progression, analytics, and
filterable leaderboards. `js/api.js` sends same-origin JSON requests with CSRF
tokens. The game sends only a session ID and tile index; it does not submit
scores or claim that a board is solved. The start request contains only the
requested board size and picture theme; the server chooses the adaptive level
and creates the board.

PHP validation, ownership checks, session lifecycle services, move rules,
completion eligibility, adaptive scoring, analytics, and leaderboard ranking
are implemented in `api/`. The project team has populated the 37-operation
prepared SQL map in `api/repository.php`; `userByEmail` retains a separate
inline prepared lookup. A static check confirmed all map keys are used and
their bound parameter names match their placeholders. This is not a PHP or
database execution test. Queries still require PHP lint/runtime testing and
verification against Codd before database-backed behavior can be claimed.

When database connection or persistence is unavailable, gameplay remains
available, but results are only in page memory, are identified as temporary,
and are neither stored in localStorage nor synchronized after refresh.

The project owner reports that Codd authentication now succeeds, all eight
tables have been created and verified, the website folders have been uploaded,
and the private database config file has been created outside `public_html`.
PHP and a MariaDB/MySQL client are not installed in this workspace, so
web-PHP configuration, API queries, and database operations have not been
independently tested here. See
[DATABASE_PLAN.md](./DATABASE_PLAN.md) for the query review, known gaps, and
Codd integration checklist.

## Adaptive difficulty

For each completed run, performance is the mean of:

- elapsed seconds divided by tile count times the target seconds per tile
- move count divided by tile count times the target moves per tile

Targets are 10 seconds/6 moves for Easy, 8/5 for Standard, and 6/4 for
Challenge. The system uses only the last three completed runs. Their average
score below `0.60` raises difficulty by one level; above `1.25` lowers it by
one; otherwise the level stays the same. The initial level remains Standard
until three completed runs are available. Restarted, abandoned, and incomplete
runs do not affect the estimate. The PHP service applies the same formula to server-computed results. Repository
completion independently checks the stored solved board, timing, move count,
score, and adaptive transition before it can persist a result; actual database
behavior remains unverified until PHP and Codd integration tests run.

## Audio and accessibility

Music and the victory chime are original notes synthesized in the browser with
Web Audio. Audio begins only after a user gesture, has stop/mute controls, and
is not resumed after a refresh. The upstream `audio/jingle.mp3` asset is not
used by this frontend; its source/license is unverified and must be confirmed
before anyone re-enables it. The existing JPG source/license metadata was not
provided; verify reuse rights with the team before publication.

The interface supports keyboard focus and arrow-key moves, visible focus
indicators, live status messages, dark mode, responsive layouts, and reduced
motion. Confetti is omitted when reduced motion is enabled.

## Run and test

- Frontend only: open `index.html`; data and current-visit results are
  temporary.
- PHP/API: from the project root, run `php -S 127.0.0.1:8000` and browse to
  `http://127.0.0.1:8000/`. Configure the five environment variables described
  below before attempting database endpoints. PHP is not installed in the
  current workspace.
- JavaScript tests:
  `node --test tests\puzzle.test.js tests\api.test.js`

See [TESTING.md](./TESTING.md) for verified test results and untested items.

## Database environment

Configure these values in the PHP process environment, or return them from
the private PHP config file at `~/.config/santas-workshop/db-config.php` on
Codd. The file must be outside `public_html`, return an associative array
using the five keys below, and be readable by the web PHP process. Environment
variables take precedence over values in the file. The Codd private-file
fallback is derived from the API path `~/public_html/WP/project3/api`.

- `PUZZLE_DB_HOST`
- `PUZZLE_DB_PORT`
- `PUZZLE_DB_NAME`
- `PUZZLE_DB_USER`
- `PUZZLE_DB_PASS`

Never put real credentials in Git, source code, or chat. `.env.example` is an
empty-name template; PHP does not load `.env` files, and `.env` files are
ignored.

## Main project files

- `index.html` – puzzle, account, analytics, and leaderboard UI
- `css/styles.css` – layout, mobile styles, dark mode, and reduced motion
- `js/puzzle.js` – pure puzzle, solvability, slide, hint, and adaptive rules
- `js/api.js` – same-origin JSON/CSRF client
- `js/game.js` and `js/account.js` – gameplay and account UI integration
- `api/game_rules.php` and `api/services.php` – server-side validation and domain rules
- `api/repository.php` – typed repository logic and prepared SQL map
- `api/index.php` – JSON routes and session/CSRF orchestration
- `tests/` – dependency-free JavaScript unit tests
- `DATABASE_PLAN.md` – manual database operations and deployment checklist
- `TESTING.md` – validation evidence and remaining test plan
- `DEVELOPMENT_JOURNAL.md` – implementation decisions and AI assistance record

## Video Defense Timestamps

| **Segment** | **Speaker (CSC 4370 / U)** | **Question / Defense** | **Contribution & Evidence** | **Timestamp** |
|---|---|---|---|---|
| **Slide 1 – Intro** | Krishna & Nimarta | Framing (Q7/Q10/Q11) | [Live Codd App](https://codd.cs.gsu.edu/~nimarta1/WP/project3/), `index.html`, `DEVELOPMENT_JOURNAL.md` | 00:00–01:30 |
| **Slide 2 – Planning & Team Roles** | Krishna & Nimarta | **Q7-U**, **Q9-U** | Core-first planning, `DEVELOPMENT_JOURNAL.md`, GitHub history/PRs, UI/hint/sound + backend integration | 01:35–03:13 |
| **Slide 3 – Puzzle Rules & Shuffling** | Krishna | **Q1-U** | `js/puzzle.js` (`createSolvedBoard`, `slide`, `isSolved`, `shuffleBoard`, `legalNeighbors`), `js/game.js` (`moveTile`), `tests/puzzle.test.js` | 03:13–05:49 |
| **Slide 4 – Move Flow & Full Trace** | Nimarta | **Q2-U**, **D1-U** | `js/game.js` (`moveTile`, `queueRemoteMove`), `js/api.js` (`Client.request`, `getCsrfToken`, `moveGame`), `api/index.php`, `api/services.php` (`GameService::move`), `api/repository.php` (`recordGameMove`), `schema.sql` (`game_sessions`, `game_moves`) | 05:49–09:20 |
| **Slide 5 – Keyboard & Accessibility** | Krishna | **Q5-U** | `index.html` (`<main>`, `<header>`, `<section>`, `<form>`, `<label>`, `role="grid"`, `role="status"`, `role="dialog"`), `js/game.js` (`drawBoard`, `onBoardKeyDown`, popup focus/trap) | 09:20–11:52 |
| **Slide 6 – Screen Sizes & Themes** | Krishna | **Q6-U** | `css/styles.css` (`--board-size`, `aspect-ratio: 1`, `body.night`, `@media (max-width: 640px)`, `@media (prefers-reduced-motion: reduce)`), `js/game.js` (`updateBoardImageSize`, `celebrate`) | 11:52–13:22 |
| **Slide 7 – Project Structure & Adaptive Difficulty** | Nimarta | **Q10-U** | VS Code folders, `api/services.php` (`GameService::complete`, `GameService::abandon`), `api/game_rules.php` (`PuzzleRules::nextDifficulty`, `PuzzleRules::performanceScore`) | 13:22–15:29 |
| **Slide 8 – Database & Temporary Mode** | Nimarta | **Q3-U** | `schema.sql` (8 tables & foreign keys), `api/repository.php` (`ManualSqlRepository::statement`), `js/game.js` temporary fallback | 15:29–16:58 |
| **Slide 9 – Input Checks & Data Protection** | Nimarta | **Q4-U**, **D4-U** | `js/game.js` (`moveTile`), `js/account.js`, `api/bootstrap.php` (`requireCsrfToken`, `requireAuthenticatedUser`), `api/index.php`, `api/services.php`, `api/repository.php` (`recordGameMove` transaction) | 16:58–18:27 |
| **Slide 10 – Git, Tests & Bug Fix** | Krishna | **Q8-U**, **D2-U** | Commit `94e2262` ("Improve Hint system"), `js/game.js`, `tests/puzzle.test.js`, `tests/api.test.js`, `TESTING.md` | 18:27–20:28 |
| **Slide 11 – Why PHP + MySQL** | Nimarta | **D3-U** | Browser-only vs. PHP/MySQL + fallback trade-off (`DEVELOPMENT_JOURNAL.md`, `api/services.php`, `api/repository.php`, `js/game.js`) | 20:28–21:24 |
| **Slide 12 – Tricky Area & Refactor Plan** | Krishna | **D5-U** | `js/game.js` (`activeRemoteSession`, `pendingServerOperations`, `gameGeneration`, `startGame`, `queueRemoteMove`, `togglePause`, `finishGame`, `markAbandoned`) | 21:24–22:48 |
| **Slide 13 – Codd Setup & Wrap-Up** | Nimarta | **Q11-U** | `README.md`, `schema.sql`, `api/database.php` (`Database::privateConfiguration`), `DEVELOPMENT_JOURNAL.md`, Codd/GitHub/Video links | 22:48–TBD |



## AI DISCLOSURE 
We used ChatGPT to help troubleshoot issues encountered during development, particularly the database connectivity issue discussed in Slide 8. AI assistance helped us better understand the integration of PHP with MySQL, identify potential causes of connection errors, and explore solutions. We also used AI to help debug and resolve technical issues encountered throughout the project.
