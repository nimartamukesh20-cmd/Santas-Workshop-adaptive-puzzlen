# Development journal

## 2026-12-11

### Starting point

- Reviewed the full existing repository: `index.html`, `css/styles.css`,
  `js/game.js`, `.gitignore`, and all three existing JPG files.
- The initial app was a small static puzzle with working theme artwork but no
  PHP, persistence, test runner, or project documentation. The worktree was
  clean before changes.
- Kept the teammate-provided image assets and theme selector. The frontend was
  extended in place rather than replaced.

### Implementation decisions

- Separated reusable puzzle rules into `js/puzzle.js` so board generation,
  solvability, strategic slides, hints, and difficulty scoring can be tested
  without a browser.
- Generate shuffles only by legal blank-tile moves. This preserves
  solvability, and a final guard prevents a solved shuffle.
- A click on a tile in the empty space's row or column shifts every intervening
  tile toward the empty space. Arrow keys move one adjacent tile.
- Treat Restart, changing board size, and starting over as abandoned runs;
  only a verified solved board contributes to difficulty statistics.
- Start at Standard, retain the last three completed runs in memory, and score
  time and moves against board-size and difficulty-specific per-tile targets.
  The thresholds and formula are described in `README.md`.
- Use generated Web Audio notes rather than a downloaded recording, avoiding
  an unverified audio license. Music remains opt-in.
- Keep PHP routes and security primitives in `api/`, but stop data operations
  at an explicit manual-SQL-required response. The professor's prohibition on
  generated SQL was followed; no schema or query is supplied.
- Keep database results and adaptive history in page memory only while
  persistence is unavailable. Do not retain or synchronize them across refresh.

### Validation

- `node --test tests\\puzzle.test.js`: 7 tests passed, 0 failed.
- JavaScript syntax checks and `git diff --check`: passed.
- Browser-tested supported board counts, legal/illegal move handling, row and
  column sliding, timer pause/resume/restart, hint/preview limits, adaptive
  difficulty after completed runs, incomplete-run exclusion, solved-board
  rendering, duplicate completion guarding, keyboard arrows, dark mode,
  reduced-motion behavior, narrow viewport overflow, opt-in audio controls,
  refresh behavior, and the visible temporary-results notice.
- No PHP runtime or Codd credentials were available. No PHP syntax, endpoint,
  prepared SQL, or database test is reported as passed.

### AI assistance

Copilot AI assistance was used to inspect the starter code, implement the
requested puzzle and API scaffolding, write focused tests and documentation,
and review browser-test output. The project team should review and be prepared
to explain the code and formula during the project defense.

### Continuation: account/API and server-rule implementation

- Added the account panel and forms for registration, login/logout, profile,
  theme/board preferences, player history, difficulty history, analytics, and
  filtered leaderboards.
- Added a reusable same-origin API client with CSRF acquisition, timeout/error
  handling, and no browser persistence. Game start/move/pause/resume/complete/
  abandon now use server-owned session identifiers and tile indexes; the client
  no longer posts score totals, elapsed time, or solved claims.
- Added PHP service/domain code for account validation and hashing, board
  generation/solvability, strategic moves, session ownership/state,
  authoritative completion, pause-time accounting, adaptive transitions,
  analytics, and leaderboard ranking/filter validation.
- Added a typed persistence interface. Each `ManualSqlRepository` operation
  clearly returns `manual_sql_required`; no SQL statement, schema file, or
  generated query was added. This is an integration boundary, not a working
  persistent backend.
- Improved database failure diagnostics by logging only SQLSTATE and vendor
  code. The browser receives a generic unavailable response; it does not
  receive credentials or driver details.
- Added four API-client tests and a difficulty-specific shuffle test.
- `node --test tests\puzzle.test.js tests\api.test.js`: 12 passed, 0 failed.
  JavaScript syntax checks and `git diff --check` completed without errors.
- Browser checked the account panel at 390px, its initial signed-out state,
  gameplay tile enablement, timer progress, pause overlay, and absence of
  horizontal overflow. The local-file browser had no PHP server, so API
  requests correctly showed a service-unavailable message.
- PHP was not available for lint/runtime tests. The project owner reports
  Codd authentication error 1045; access was not independently tested.

### Remaining manual/deployment work

- Resolve the reported Codd 1045 with the instructor/DBA: verify assigned
  username, password, database, grants, host/port, and network access without
  putting credentials in Git or chat.
- The project team must author and review the 18 numbered groups of prepared
  SQL operations in `DATABASE_PLAN.md`, then replace the explicit repository
  stubs and follow the repository return-shape/transaction contracts.
- Install/confirm PHP and PDO MySQL, run PHP lint, and test the API against an
  authorized schema. Registration, persistence, duplicate protection, saved
  account panels, analytics, and leaderboard data are not yet runtime-verified.
- Confirm the existing image assets' licenses/source with the team. Test with
  a screen reader, physical mobile devices, and target browsers.

### AI assistance

Copilot AI assistance was used again to extend the frontend/API integration,
write server-side domain/service scaffolding without SQL, add focused client
tests, and update the database and testing documentation. The project team
should inspect the contracts and be prepared to explain all code and formulas
during the project defense.

### Repository logic and documentation pass

- Preserved the professor's requirement that students author all SQL. The
  prepared SQL map in `api/repository.php` is intentionally empty; no new SQL
  statements or schema changes were generated.
- Replaced the remaining repository stubs with PHP-side validation, parameter
  binding support for student-authored statements, typed row mapping, board
  encoding/decoding, transaction rollback, owner/state checks, move
  verification, server-derived timing and score checks, adaptive transition
  verification, and duplicate-key conflict handling.
- Registration creates account/profile/preferences atomically when its
  student-authored statements are supplied. Its initial profile name is
  `Workshop player`. Adaptive difficulty updates and its history row are
  grouped with result completion.
- The repository already contained an inline prepared `userByEmail` lookup
  when inspected. It was retained, but its authorship and database behavior
  were not independently verified. All other query-dependent methods still
  report `manual_sql_required` until their operation keys are populated.
- Matched difficulty-history row keys to the current account UI's
  `fromDifficulty`/`toDifficulty` fields. Documented that the schema's
  `music_enabled` column is not currently exposed by the API or settings form.
- Rewrote `DATABASE_PLAN.md` as one complete student-authored SQL checklist,
  and updated `README.md` and `TESTING.md` to distinguish PHP orchestration
  from working persistence.
- Ran `node --test tests\\puzzle.test.js tests\\api.test.js`: 12 passed, 0
  failed. The trailing-whitespace/final-newline scan passed for all five
  changed files. PHP was not installed, so PHP lint and endpoint tests were not
  run. Codd access was not tested; the owner previously reported error 1045.
  Earlier browser checks were not repeated during this pass.
- Copilot AI assistance was used to implement the non-SQL repository logic,
  update the documentation, and run the available JavaScript tests. The
  project team must author/review the SQL, review the PHP transaction and
  security logic, and test it against an approved Codd schema before claiming
  persistence works.

### Populated SQL map review

- The project owner populated all 37 `MANUAL_SQL` entries after the earlier
  repository-scaffolding pass. Copilot reviewed the query text against
  `schema.sql`, repository bindings, and service/UI return contracts. No SQL
  statement or schema definition was written or edited by Copilot in this
  review.
- A static checker confirmed 37 map entries, 37 used keys, no unused keys,
  and matching parameter-array names and named placeholders. This did not
  parse SQL or execute it against MariaDB.
- Fixed related PHP integration issues: the leaderboard period boundaries now
  match the UI's rolling 7-day/30-day labels; the health response reports
  present-but-unverified query text; and database connection failures are
  distinguished from other PDO operation failures. Game-start now rechecks
  the adaptive level while holding the account lock and returns a retryable
  conflict if a concurrent completion changed it after the service read.
- Found that `music_enabled` remains in the schema but is not exposed by the
  current preferences API or settings form. Documented it as an outstanding
  product/API decision.
- `node --test tests\\puzzle.test.js tests\\api.test.js`: 12 passed, 0 failed.
  All four JavaScript syntax checks passed. PHP and a MariaDB/MySQL client
  were unavailable, so PHP lint, Codd connectivity, SQL execution, and
  transaction integration were not tested. Codd error 1045 remains a report
  from the project owner, not a result reproduced in this workspace.
- Copilot assistance in this review included query-to-schema/method review,
  non-SQL PHP integration fixes, available test execution, and documentation
  updates. The project team remains responsible for understanding and
  defending the authored SQL and testing against an approved Codd schema.

### Publication and credential review

- Reviewed all locally modified and untracked project files, checked the
  `.env` ignore rules, and scanned for credential/key patterns. No populated
  credentials or private keys were found; `.env.example` contains blank
  values, and test password strings are placeholders.
- Checked the updated GitHub `main` history before publishing. It had three
  teammate commits not present in the workspace base. Resolved overlapping
  UI changes by retaining the current gameplay/API implementation, and
  integrated the upstream background image and footer. The older autoplay
  audio wiring was not restored because the current Web Audio controls already
  meet the explicit-gesture behavior. The upstream `audio/jingle.mp3` remains
  unused and its source/license is unverified, as documented in `README.md`.
- Ran the available Node tests and JavaScript syntax checks again: 12 tests
  passed, 0 failed, and all four syntax checks passed. PHP lint, MySQL/PDO
  execution, transaction tests, and Codd access remain pending; Codd error
  1045 is a project-owner report, not a result reproduced here.
- Reloaded the merged local page in the shared browser at a 390px requested
  viewport (375px CSS viewport); the body had no horizontal overflow, the
  footer rendered, and the background image was referenced by computed CSS.
- Copilot assistance was used to inspect changed files for accidental
  credential inclusion, review the upstream branch changes, and update this
  documentation. No SQL or schema statements were authored or edited during
  this publication review.

### Private Codd database configuration

- Updated `api/database.php` to keep existing process-environment settings as
  the first choice and load any missing settings from
  `~/.config/santas-workshop/db-config.php`. For the uploaded
  `~/public_html/WP/project3/api` layout, the home-relative path is derived
  from `__DIR__`; an existing config file is rejected if its resolved path is
  inside the web document root.
- The private PHP file must return the five `PUZZLE_DB_*` string keys.
  Empty passwords are now rejected. No credential values, SQL statements,
  or schema definitions were added.
- The project owner reports successful Codd authentication, PHP 8.5.13 CLI
  with PDO MySQL, and all eight tables created/verified. These reports do not
  verify the web PHP SAPI, private-file read permissions, API queries, or
  transactions; this workspace has no PHP runtime or Codd credentials.
- Copilot assistance was used to implement and review the private config
  fallback and update the database/deployment/testing documentation. No
  changes were pushed or deployed.

### Codd upload status report

- The project owner reports that Codd authentication succeeds, all eight
  tables have been created and verified, the website folders are uploaded,
  and the private config file is created outside `public_html`.
- These are owner-reported deployment facts; the Codd web health endpoint,
  PDO request path, repository SQL, and live integration scenarios have not
  been exercised in this workspace.
- Copilot assistance was used to reconcile README, database, and testing
  status with that report. Credentials remain outside this repository.
