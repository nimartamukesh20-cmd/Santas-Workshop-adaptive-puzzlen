# Testing and verification

## Checks run during the repository review

Command:

`node --test tests\puzzle.test.js tests\api.test.js`

Result: **12 passed, 0 failed**. Coverage includes supported board sizes,
solvable/non-solved shuffles, legal and illegal strategic moves, solvability
parity, hint and preview limits, performance scoring, last-three adaptive
difficulty, API CSRF and same-origin settings, completion request shape, safe
API errors, and authentication state.

All four frontend syntax checks passed:

- `node --check js\puzzle.js`
- `node --check js\api.js`
- `node --check js\game.js`
- `node --check js\account.js`

A static repository check found 37 `MANUAL_SQL` entries, all 37 referenced,
no unused entries, and matching call-site parameter names and query
placeholders. This check does not parse or execute SQL. Table/column names and
return aliases were reviewed against `schema.sql` and the PHP mappers.

Whitespace scanning found one trailing space in `api/repository.php`; it was
removed. The final whitespace/final-newline scan passed for the six changed
PHP and documentation files. `git diff --check` reported no tracked-file
errors.

## Not run / blocked

PHP was not available (`php` is not recognized), and neither a MariaDB nor
MySQL client is installed. Therefore PHP lint, API runtime, PDO binding,
prepared-query syntax, transaction behavior, and database behavior were not
tested from this workspace. The project owner reports that Codd authentication
now succeeds, all eight tables are present, website files are uploaded, and
the private config file has been created. Web-PHP access and live integration
remain untested.

The project’s prior browser checks covered gameplay, pause/resume, restart,
hints, keyboard input, reduced motion, theme behavior, audio gesture
permissions, refresh behavior, responsive overflow, and temporary-result
messaging. They were not repeated during this database review and do not test
PHP or persistence.

During the publication review, the updated local page was reloaded in the
shared browser at a 390px requested viewport (375px CSS viewport). The body
scroll width matched the viewport, the footer was present, and computed CSS
referenced the upstream background image. This narrow check is not a
replacement for the broader device/browser tests above.

## Remaining gaps and required integration tests

The map is now populated. `/health` reports `queries_present_unverified`,
which confirms that query text is present but does not execute or validate all
statements. The API now distinguishes recognized connection/authentication
failures (503) from other PDO operation failures (500); this behavior could
not be runtime-tested here.

The schema's `music_enabled` column is not exposed by the current preferences
API or settings UI. Confirm whether to integrate it or leave it unused.

After the private config is readable to web PHP and authorized Codd test
access is available:

1. Lint every PHP file. Request `/health` through the Codd web SAPI to verify
   private-config readability and database connection. This health check
   does not exercise repository queries. Then exercise API response, CSRF,
   validation, authentication, and authorization paths.
2. Verify Codd grants, PDO MySQL, MariaDB version, charset, row format, and
   the unique email index.
3. Test registration transaction rollback, unique-email conflict handling,
   password hashing/verification, generic invalid credentials, session
   rotation, login timestamp update, and logout.
4. Test profile/preferences ownership and verify ordinary preference updates
   do not overwrite adaptive difficulty.
5. Test stored puzzle ownership, shared puzzle behavior, and board
   serialization/decoding.
6. Attempt concurrent game starts/completions for one user. Verify locking
   prevents duplicate active sessions/orphan puzzle records and stale
   adaptive difficulty starts are rejected for retry.
7. Test legal/illegal and strategic moves, stale move counts, owner checks,
   move-number uniqueness, and atomic board/move writes.
8. Test pause/resume state transitions and accumulated server-computed pause
   seconds.
9. Test unsolved, paused, wrong-owner, stale, and already-completed attempts;
   verify result uniqueness and transaction rollback.
10. Verify last-three completed-run difficulty behavior and that abandoned or
    incomplete sessions never affect adaptive history or rankings.
11. Test personal history, analytics, leaderboard board-size/difficulty
    filters, rolling 7-day/30-day/all-time periods, stable ranking, and
    privacy.
12. Disable database access. Verify gameplay remains usable, the unsaved
    result notice is visible, refresh loses temporary results, and nothing is
    synchronized later.
