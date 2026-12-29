# AI usage notes

## Tools used

- **OpenCode CLI coding agent** for implementation, tests, README/evidence drafting and debugging.
- **Laravel 13 framework source** (`vendor/laravel/framework`) inspected directly to verify queue internals: `ShouldBeUnique` lock lifecycle (`PendingDispatch`, `UniqueLock`, `CallQueuedHandler`), `WithoutOverlapping`, job `tries()` resolution, worker timeout/retry options.
- PHP 8.3, Composer, PHPUnit 12, SQLite, Redis 7 in Docker (`predis/predis`), Laravel Horizon, Laravel Scout (`database` driver).
- Laravel/Scout/Horizon local fixtures in `fixtures/upstream/`.

## What I checked

- Ran `./vendor/bin/phpunit --testdox` on the incident reproduction version (23 tests, 8 failures; saved before/after evidence) and after the fix (27 tests, 305 assertions, all green).
- Ran the real repeatable workload against Redis + Horizon **before** the fix and **after** the fix with the same command/options, and inspected stored rows, attempt events and structured logs.
- Verified timeout/retry invariants in a test: job timeout 25s < Horizon worker timeout 60s < Redis `retry_after` 90s, `WithoutOverlapping::expireAfter` 60s, max attempts 5.
- Confirmed logs contain account/profile/job/attempt/outcome context but no payloads, headers, cookies, tokens or secrets.
- Verified the minimal Blade UI and Scout database search with a feature test.

## Incorrect suggestions / mistakes caught during the work

1. **Workload polling compared a microsecond `startedAt` against DB timestamps stored at second precision**, so the workload never detected completion and timed out. Caught by running the workload; fixed by normalizing `startedAt` to `startOfSecond()`.
2. **First legacy-format regression test expected `success` while seeding the same revision (10)**, so the new revision guard correctly returned `duplicate`. The failing test showed the test setup was wrong, not the guard; the legacy test now seeds revision 9 and tests legacy-format acceptance separately from duplicate handling.
3. **Job retry test initially could not observe `fail()`** because the job only calls `fail()` when a real queue job context is attached; caught by the test failure and fixed in the test harness with a fake job context (and an explicit guard in the job for direct invocation).
4. An early job log line lacked `profile_id`; added it after reviewing the requirement to follow account, profile, job and attempt through failure/recovery.

## What I have not verified

- **Real `onlyfans.com/madison420ivy` access**: no live request was made; the exercise uses local fixtures/simulator for deterministic responses. Real authentication/session/cookies, anti-bot, rate-limit headers and the current real payload shape for that profile were not verified. `HttpOnlyFansClient` is implemented and tested with `Http::fake()` only.
- **Real worker crash/kill**: only handler replay idempotency after DB commit was tested; Redis reserved-set expiry, `retry_after` redelivery and Horizon behavior under `SIGKILL` were not exercised.
- **MySQL/PostgreSQL**: local and tests use SQLite; row-lock/concurrency behavior on a production RDBMS was not verified.
- **50M jobs/day capacity**: the scaling analysis is a planning model; no load test or production traffic simulation was performed.
- **Production Horizon dashboard auth/exposure**, production metrics/alerting stack, and multi-host Redis/DB deployment were not configured or verified.
- **Actual parallel stress** of two workers on the same profile was not stress-tested; protection is by design (`ShouldBeUnique`, `WithoutOverlapping`, revision guard inside a transaction) and covered by focused tests/workload at small scale.
