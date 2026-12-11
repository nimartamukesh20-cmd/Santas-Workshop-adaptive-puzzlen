# Database review and Codd integration plan

## Current status

The project schema defines eight tables: `users`, `user_profiles`,
`user_preferences`, `puzzle_configurations`, `game_sessions`, `game_moves`,
`game_results`, and `difficulty_history`. The project owner has populated the
37 entries in `ManualSqlRepository::MANUAL_SQL`; `userByEmail` remains an
inline prepared query.

The query review found that all 37 map entries have call sites, and a static
check matched every call site's bound parameter names against its query
placeholders. Review of the SQL names and aliases against `schema.sql` and the
PHP consumers found no missing table/column or result-key mismatch. This was
static review only: PHP and a MariaDB/MySQL client are unavailable here, and
there are no Codd credentials, so SQL syntax and runtime behavior have not
been verified against MariaDB 10.3.39.

The professor requires students to author and review SQL. The project owner's
query values were preserved; no SQL text or schema statement was generated or
changed in this review pass. Copilot assistance was used to review the SQL
against the repository and schema and to address related non-SQL integration
issues.

## Review findings

- The account, profile, preference, puzzle, session, move, result,
  difficulty-history, history, and leaderboard operations reference columns
  present in `schema.sql`; their aliases match the repository's row mappers
  and service contracts.
- All query-map keys are referenced, and their placeholder names match the
  parameter arrays. `userByEmail` is outside the map and uses its own `:email`
  prepared parameter.
- Registration inserts the account, default profile, and default preferences
  within a transaction. The unique email constraint supports duplicate-email
  handling.
- Session creation locks the account before checking for another active
  session and revalidates the adaptive level under that lock; a stale start
  request now fails with a retryable conflict. Move and completion operations
  lock session state. Result insertion is protected by the unique
  `game_results.session_id` constraint and the active-to-completed state update
  in the same transaction.
- Stored result/history queries use `game_results`; abandoned sessions are
  separate in `game_sessions` and do not enter adaptive scoring or leaderboard
  queries.
- The leaderboard query returns display names, not emails, and filters by
  board size, optional difficulty, and time boundary. PHP performs ranking and
  truncation.
- The UI labels its periods “Past week” and “Past month”; the PHP boundary was
  adjusted to rolling 7-day and 30-day windows rather than calendar periods.
- `/health` reports `queries_present_unverified`; this indicates that query
  text exists, not that statements have been executed or validated by Codd.
  PDO connection-class failures are distinguished from other database
  operation errors so a syntax/constraint problem is not mislabeled as a
  database outage.

## MariaDB 10.3.39 compatibility notes

- The schema uses common MariaDB features: `AUTO_INCREMENT`, `DATETIME`
  defaults and update timestamps, `BOOLEAN` (a MariaDB alias), foreign keys,
  unique constraints, `TEXT`, and `CHAR(36)`.
- `game_sessions.session_id`, `game_moves.session_id`,
  `game_results.session_id`, and `difficulty_history.session_id` all use
  `CHAR(36)`, matching PHP UUID values.
- Query locking clauses and parameterized `LIMIT` values appear compatible
  with MariaDB 10.3.39. The `LIMIT` values are bound as integers and emulated
  prepares are disabled. This compatibility assessment has not been run
  against the Codd server.
- Optional leaderboard filters use nullable bound values with `COALESCE`.
  Their exact execution behavior still needs integration testing on Codd.
- `game_results.performance_score` and
  `difficulty_history.average_performance_score` use `DECIMAL(10,4)`; PHP
  passes numeric values and MySQL/MariaDB performs the column conversion.
- Confirm Codd's InnoDB row format and charset support the unique index on
  `users.email VARCHAR(255)`. A legacy 767-byte index limit with `utf8mb4`
  may be insufficient.
- `game_sessions.status`, `move_count`, `paused_seconds`, and preference
  columns have defaults but are nullable. PHP state checks fail closed for a
  null status/count; null accumulated pause seconds are treated as zero.
  Confirm whether the professor expects these columns to be `NOT NULL`.

## Remaining implementation gaps

- `user_preferences.music_enabled` exists in the schema but is not exposed by
  the preferences API or settings form. It is not currently a working saved
  preference. Confirm with the professor whether to wire it in or leave it
  unused; any saved choice must not autoplay audio after refresh.
- There is no PHP runtime test, PDO MySQL test, or Codd integration test.
  Static alias/parameter matching does not catch SQL parser, permissions,
  locking, collation, or data-dependent failures.
- Analytics are computed in PHP from completed results; no separate analytics
  table is used.
- Large all-time leaderboard/history result sets may require indexes or
  pagination if the data grows. The leaderboard candidates are ranked in PHP,
  so all eligible candidates are currently read.
- Codd authentication reportedly returns MySQL error 1045. This report has
  not been independently reproduced.

## Data contracts reviewed

The prepared queries and repository mappers use these output keys:

- Account lookup: `userId`, `email`, `passwordHash`, `accountStatus`.
- Profile: `displayName`.
- Preferences: `theme`, `boardSize`, `difficulty`.
- Puzzle: `puzzleId`, nullable `ownerUserId`, `boardSize`, `theme`, `board`.
- Session: `sessionId`, `userId`, `status`, `boardSize`, `difficulty`,
  integer-list `currentBoard`, `moveCount`, `startedAt`, nullable `pausedAt`,
  and `pausedSeconds`.
- Completed run: `boardSize`, `difficulty`, `elapsedSeconds`, `moveCount`,
  and `completedAt`.
- Game history: `sessionId`, `status`, `boardSize`, `difficulty`,
  `moveCount`, `startedAt`, nullable completion/abandonment fields, nullable
  `elapsedSeconds`, and nullable `performanceScore`.
- Difficulty history: `fromDifficulty`, `toDifficulty`, `sampleSize`,
  `averagePerformanceScore`, and `createdAt`.
- Leaderboard candidate: internal `sessionId`, public `displayName`,
  `boardSize`, `difficulty`, `elapsedSeconds`, `moveCount`, and `completedAt`.

Repository mapping decodes board JSON text into validated integer lists and
casts database numeric fields to PHP integers/floats. Timestamps are written
as UTC `DATETIME` values by the PHP services.

## Codd access and deployment checklist

Do not deploy to Codd or claim database-backed operation until these steps
are complete:

1. Ask the instructor/DBA to confirm the assigned username, database, host,
   port, password validity, grants, network access, and Codd MariaDB version.
2. Configure `PUZZLE_DB_HOST`, `PUZZLE_DB_PORT`, `PUZZLE_DB_NAME`,
   `PUZZLE_DB_USER`, and `PUZZLE_DB_PASS` only in the PHP process environment.
   Never commit credentials or paste them into chat.
3. Install/confirm PHP and PDO MySQL, then lint every PHP file.
4. Connect only to an approved test schema and execute every repository path.
   Verify duplicate registration, ownership, two concurrent game starts,
   move conflicts, pause accounting, duplicate completion rollback, adaptive
   history, personal history, analytics, leaderboard periods, and outage
   handling.
5. Confirm schema/index/nullability questions with the professor and test with
   non-production accounts before using the deployed application.

Gameplay remains available in temporary page memory if the database is
unavailable. The browser does not persist unsaved results in localStorage or
automatically synchronize them after refresh.
