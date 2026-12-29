# FansAPI — Laravel 13 profile refresh service (take-home)

Small Laravel 13 app that fetches OnlyFans profile data, reproduces the production failure described in the brief, and fixes it. It stores the last valid profile, separates attempt metadata from the last successful refresh, uses Redis + Horizon for background refreshes, and uses Laravel Scout for search.

## Stack and layout

- Laravel 13 (PHP 8.3), SQLite by default, Redis 7 + `predis/predis`, `laravel/horizon`, `laravel/scout` (`database` driver), PHPUnit 12.
- `profiles` stores last accepted data (`likes`, `revision`, `payload`) and attempt metadata (`last_attempt_at`, `last_attempt_status`, `last_attempt_error`, `last_success_at`, `failure_count`, `next_refresh_at`).
- `profile_refresh_attempts` is an append-only log used for observability and workload metrics (`profile_id`, `username`, `job_id`, `attempt`, `outcome`, `http_status`, `incoming_revision`, `incoming_likes`, `error`, `duration_ms`, `wait_seconds`).
- `app/Services/OnlyFans/OnlyFansClient` has two implementations:
  - `SimulatedOnlyFansClient` (default in this exercise): deterministic local upstream backed by `fixtures/upstream/*.json`. It returns legacy/nested formats, HTTP 429 without `Retry-After` for the first N calls, and can return 500 empty-body failures.
  - `HttpOnlyFansClient`: configurable HTTP client (`ONLYFANS_DRIVER=http`, `ONLYFANS_BASE_URL`). Maps 429/timeout/5xx/4xx/malformed JSON to typed exceptions.
- `app/Services/OnlyFans/ProfileResponseNormalizer` accepts both response formats and validates before any write.
- `app/Services/OnlyFans/ProfileRefresher` performs one attempt: fetch, validate, persist with revision guard, record attempt event, structured log.
- `app/Jobs/RefreshProfileJob` is a unique queued job with overlap protection and retry/backoff/release handling.
- Minimal Blade UI (no JS): `/` lists profiles with Scout search (`?q=`), `/profiles/{username}` shows stored full payload, attempt metadata and recent attempts.
- `routes/console.php`: `profiles:dispatch-due` scheduled every minute; `workload:run` repeatable local demo.

### Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
docker compose up -d redis        # Redis on 127.0.0.1:6379
php artisan migrate
php artisan horizon               # terminal 1 (local config: 3 worker processes)
php artisan serve                 # optional: http://127.0.0.1:8000
```

Run tests (no Redis required):

```bash
./vendor/bin/phpunit --testdox
```

Run the repeatable workload (destructive local reset; requires Horizon running):

```bash
php artisan workload:run --burst=8 --timeout=60
```

> In this checkout the local `.env` points Redis at port `6380` because the host already had a Redis-compatible process on `6379`. The committed `.env.example` and `docker-compose.yml` use the standard `6379`; nothing in the app hardcodes the port.

## 1. Incident: failure, reproduction and evidence

### What was broken (incident reproduction version, pre-fix)

The legacy handler read `likes` only from the top level of the response, defaulted a missing value to `0`, ignored nested `profile.likes`, swallowed request errors, and marked every completed job as a successful refresh. Upstream started returning `likes` inside `profile`, and also returned HTTP 429 (without `Retry-After`) and HTTP 500 with empty bodies.

Recorded behavior of the broken handler (from failing tests and the before-fix workload):

| Upstream case | Broken handler outcome | Stored effect |
|---|---|---|
| Legacy `{likes: 120000, revision: 10}` | success | likes 120000, revision 10 (same as valid) |
| Changed `{profile: {likes: 121000}, revision: 11}` | success | **likes 0, revision 11** (data erased, revision advanced) |
| Missing `likes` field | success | **likes 0**; `last_success_at` moved; valid data erased |
| Explicit numeric `likes: 0` | success | likes 0 (valid, but indistinguishable from missing) |
| Negative / non-numeric likes | success | invalid value accepted/defaulted |
| HTTP 429 without `Retry-After` | success, no retry | **likes 0, revision 0**; job completed as success |
| HTTP 500 empty body | success, no retry | **likes 0, revision 0**; job completed as success |

Failing tests before the fix are in `docs/evidence/before-fix-tests.txt` (+ raw JSON `before-fix-tests.json`): **23 tests, 8 failures**, including nested format storing `0`, missing/invalid likes accepted, failed requests marking success, older revision overwriting newer data, duplicate execution reporting success again, and replay reporting success again.

To reproduce the broken handler live during the walkthrough without reverting the fix:

```bash
php artisan incident:reproduce
```

It runs only the legacy extraction logic against the incident cases (no DB writes, not used by the production path) and prints the same erased-to-zero table above.

### Before/after workload (same command, same simulator, Redis + Horizon)

Workload: 8 duplicate refresh requests per account = 16 dispatches; `madison420ivy` (stored 120000 likes, rev 10) gets three 429s without `Retry-After` and then valid nested rev 11 / 121000 likes; `luna_art` (stored 50000, rev 20) gets valid nested rev 21 / 50500 likes. Raw outputs: `docs/evidence/workload-before.txt`, `docs/evidence/workload-after.txt`.

| Metric | Before fix | After fix |
|---|---|---|
| requested dispatches | 16 | 16 |
| queued jobs right after burst (dedupe) | 2 | 2 |
| total attempts | 2 | 5 |
| successful refreshes | 2 (both bogus: likes 0) | 2 (valid data) |
| attempts per successful refresh | 1.0 | 2.5 |
| oldest waiting job age (max enqueue→attempt age) | 1s | 10s |
| pending jobs at end | 0 | 0 |
| stored `madison420ivy` | likes **0**, rev 0, status success | likes **121000**, rev **11**, next refresh +24h |
| stored `luna_art` | likes **0**, rev 21, status success | likes **50500**, rev **21**, next refresh +72h |

After-fix attempts for `madison420ivy` (`job_id` same across retries): attempt 1 rate_limited wait 1s → attempt 2 rate_limited wait 4s → attempt 3 rate_limited wait 7s → attempt 4 success wait 10s (rev 11, likes 121000). `luna_art` succeeded at wait 1s while `madison420ivy` was retrying — the failing account did not block the other account. Horizon local supervisor ran 3 processes. Structured logs in `docs/evidence/logs-after.txt` show the chain `account` / `profile_id` / `job_id` / `attempt` / `outcome` / `delay_seconds` through failure, release and recovery; no payloads, headers, cookies or secrets are logged.

## 2. Fix details

### Protect the data

- **Both formats accepted** (`ProfileResponseNormalizer`): uses `profile.likes` when present, else top-level `likes`. Explicit integer `0` is valid; missing likes, negative, float, string, boolean, null or array likes are rejected with `InvalidProfileResponseException`. `revision` must be an integer ≥ 0.
- **Failed/malformed responses never touch last valid data**: `likes`, `revision`, `payload`, `name`, etc. and `last_success_at` remain unchanged. Only attempt metadata (`last_attempt_at`, `last_attempt_status`, `last_attempt_error`, `failure_count`) and an attempt event are written. Statuses are distinguishable: `success`, `stale`, `duplicate`, `rate_limited`, `transient_failure`, `permanent_failure`, `invalid_response`.
- **Revision guard + idempotency**: accepted writes happen inside `DB::transaction` with `lockForUpdate()`. Incoming revision `<` stored → `stale` (ignored, not counted as success); `==` → `duplicate` (ignored); `>` (or first ever revision) → update. `profiles.username` is unique and rows are created with `Profile::createOrFirst()`, so duplicate/concurrent jobs cannot create duplicate profile rows. `ShouldBeUnique` dedupes queued work per username while pending/retrying, and `WithoutOverlapping` prevents two workers processing the same profile concurrently.
- **Cadence**: `Profile::intervalHours($likes)` returns 24h only when `likes > 100000`; `100000` exactly and everything lower return 72h. `next_refresh_at` is computed on success (using newly accepted likes) and after a terminal failure (using last valid likes). `profiles:dispatch-due` runs every minute and relies on the job's unique lock so a profile that already has a pending job is not scheduled again (tested with `Queue::fake`: 2 runs → 1 pushed job).
- **Search**: `Profile` uses `Laravel\Scout\Searchable` with the `database` driver; `/` and `/profiles/{username}` expose it with basic Blade views.

### Keep the queue moving

- **Error classes → different behavior**:
  - `429` without `Retry-After`: `RateLimitedException`; job releases with **randomized** delay (`random_int(1, 3)` locally; configurable), respecting `Retry-After` when present (capped at 300s).
  - Timeouts/connection errors/`5xx`: `TransientUpstreamException`; exponential backoff + jitter (`base 2s`, capped `15s`, jitter 1s).
  - Other `4xx` / permanent rejection: `PermanentUpstreamException`; no retry, final failure recorded, job failed, next refresh scheduled by cadence.
  - Malformed/invalid 200 payload: `InvalidProfileResponseException`; no retry, last valid data preserved, next refresh scheduled.
  - Retry limit: `RefreshProfileJob::tries()` = `refresh.retry.max_attempts` = **5**; when retryable and `attempt >= 5`, it stops releasing, schedules next refresh and calls `fail()` with a safe message. Tests cover release delays, retry limit and permanent failures (`RetryJobBehaviorTest`).
- **Timeout / retry_after relationship** (verified by `RefreshJobConfigTest`):
  - HTTP client timeout `10s` (connect `5s`) < job timeout `25s` (`$timeout`, `failOnTimeout = true`) < Horizon worker timeout `60s` < Redis `retry_after` `90s`.
  - Redis `retry_after` is how long a reserved job may stay unacknowledged before another worker may receive it. If `retry_after` were lower than the worker/job timeout, Redis could re-deliver a still-running job and two workers would process it. Keeping `retry_after > worker timeout > job timeout` plus `WithoutOverlapping` (cache lock keyed by username, `expireAfter=60s` > job timeout `25s` and `< retry_after 90s`) avoids concurrent processing; after a crash the overlap lock has expired by the time Redis re-delivers, and the job's revision guard keeps replay idempotent. Config `uniqueFor=3600s` keeps the unique lock through delayed retries; Laravel keeps the unique lock while a job is released/retrying (verified in `CallQueuedHandler`).
- **Account isolation**: duplicate dispatch burst is collapsed by the unique job (16 requested → 2 queued); on 429 the job calls `release()` (no blocking sleep) so the worker is immediately free; retries are jittered and capped; the other account's job is processed in parallel. In the workload `luna_art` completed at t≈1s while `madison420ivy` kept retrying until t≈10s, and recovered as soon as the simulator stopped returning 429.
- **Worker crash replay test**: `WorkerCrashReplayTest` runs the same `RefreshProfileJob` payload twice, simulating a worker that committed its DB write but died before acknowledging: first call `success`, replay `duplicate`, one profile row, likes 121000 / revision 11, `last_success_at` unchanged, two attempt events (`success`, `duplicate`). **What it proves:** handler/DB idempotency if the same job is redelivered after commit. **What it does not prove:** a real worker SIGKILL, Redis reserved-set visibility timeout/`retry_after` expiry and Horizon supervision under crash; that requires killing a worker mid-job against a real Redis instance (not done here; simulated at the job level).

## 3. Next scaling limit (50M jobs/day planning scenario)

50M jobs/day = **~579 jobs/second on average**, which says nothing about peak or per-account skew.

What I would measure next:
- **Arrival rate**: jobs/minute and peak bursts (not just daily average); scheduler batch size; backlog growth rate.
- **Job duration distribution** (p50/p95/p99) for upstream HTTP vs DB write vs lock wait, and queue wait time (oldest waiting job age, Horizon wait metrics).
- **Concurrency**: Little's Law `L = λ × W` (e.g. 579/s × 0.5s ≈ 290 concurrent jobs at average; peak could be 3–10× that); Horizon supervisor/worker count vs CPU/memory.
- **Retry amplification**: attempts per successful refresh, 429/5xx rates, `Retry-After` distribution, delayed-set size, max-attempts hits; at 579/s, one retry per success tries to double upstream/queue/DB load.
- **Redis pressure**: ops/s, memory for queues/Horizon metadata, slowlog latency, delayed/reserved set sizes, lock contention (`WithoutOverlapping`, unique locks).
- **Database pressure**: profiles update rate, attempt-insert rate, row-lock contention per hot profile, replication/lag, index bloat; SQLite is only for the local test — production needs PostgreSQL/MySQL with proper pooling.
- **Upstream limits**: per-account and global rate limits, 429 bursts, token budget, hot/large accounts (one busy account can dominate queue capacity), upstream latency.
- **Largest accounts / fan-out**: distribution of profiles by refresh frequency (24h vs 72h) and by likes; hot partitions by account hash.

Likely bottleneck in this solution: a single shared Redis queue plus synchronous per-job upstream HTTP inside each worker, per-attempt DB writes/row locks on a hot profile, and upstream per-account 429s causing retry amplification. The local workload proves behavior/isolation at tiny scale, **not** 50M/day capacity.

First changes I would make (after measuring): (1) shard/partition queues by account key and add a per-account token-bucket/fair scheduler so hot accounts cannot consume global capacity (e.g. Redis sorted set/rate-limiter per account with concurrency caps); (2) move to a production RDBMS (PostgreSQL) with batched/async attempt logging and avoid holding row locks across network I/O; (3) split fetch workers from persistence/index workers and tune Horizon supervisors/autoscaling; (4) add upstream concurrency limits/circuit breakers and debounce per profile; (5) load-test with a synthetic upstream + queue metrics before committing capacity numbers.

## Production plan

**First 15 minutes (incident check & mitigation):**
1. Confirm scope from Horizon/Redis metrics: oldest waiting job age, wait time, throughput, delayed/reserved/pending sizes, failed jobs; check logs by `account`, `profile_id`, `job_id`, `attempt` and look for `rate_limited`/`invalid_response` spikes.
2. Check stored data: profiles with `last_attempt_status = success` but `likes = 0` or suspicious drops; compare payload format/revision against expected; identify affected accounts (do not overwrite good rows further).
3. Verify upstream status (429/500 latency/empty bodies) and recent deploys (none expected per incident); verify queue timeout/retry_after config.
4. Immediate mitigation: pause or drastically throttle `profiles:dispatch-due` and stop workers from persisting empty data (deploy validation guard first or disable dispatch), preserve last valid rows/backups, record affected profile IDs for re-fetch; scale down retry pressure on hot accounts; restore data from upstream once healthy via controlled re-fetch (or backup restore if corruption spread before fix).

**Rollout:** run additive migration (nullable columns + attempts table), deploy code, restart Horizon workers (`horizon:terminate`), enable for a small canary cohort first with simulator/shadow checks, then widen. Watch: success vs invalid/stale/duplicate counts, attempts per success, oldest waiting job age, 429 rate, failed jobs, and stored likes sanity.

**Rollback:** trigger if invalid/duplicate writes or data changes appear, error/429 amplification rises, queue age exceeds SLO, or workers fail to boot. Stop dispatch (`profiles:dispatch-due` schedule/queue), revert to previous release tag, keep additive schema (compatible), restart workers, and keep last valid data intact; restore from backup only if a bad write bypassed validation. Do not restore the incident's likes=0 rows over valid data.

**Verify recovery:** profile 120000/rev10 with nested rev11/121000 updates to 121000/11 and `last_success_at`; failed 429/500 leaves likes/revision/last_success unchanged and records failure metadata; out-of-order old revision leaves newer data; queue drains to 0 pending; attempts per successful refresh approaches 1; oldest waiting job age falls; hot account retries recover while another account keeps refreshing; logs trace each failure/recovery by account/profile/job/attempt.

## Remaining limits and time spent

- Not verified against the real `onlyfans.com` site: local fixtures/simulator are used for determinism; real auth/cookies/anti-bot/compliance and actual payload shape for `/madison420ivy` were not tested. `HttpOnlyFansClient` is implemented and unit-tested with `Http::fake()` but not run live.
- Not tested on MySQL/PostgreSQL (SQLite locally; `lockForUpdate` semantics differ, though transactions serialize SQLite writes).
- Real worker SIGKILL/Redis reservation-timeout crash and Horizon autoscaling under load were not exercised; only handler replay idempotency was tested.
- 50M jobs/day analysis is a planning estimate, not load-tested proof.
- Horizon dashboard auth/exposure, production logging/metrics pipeline and alerting are not configured (local only); no dead-letter replay command/UI beyond failed_jobs.
- No per-account global token bucket yet beyond unique/overlap/release; very large account fan-out needs sharding/fair scheduling from the scaling section.
- Time spent: approximately **3 hours** (setup, incident reproduction, fix, tests, workload evidence, documentation).

## Evidence index

- `docs/evidence/before-fix-tests.txt` / `.json` — failing regression tests before fix (23 tests, 8 failures).
- `docs/evidence/after-fix-tests.txt` — full passing suite (`28 tests, 309 assertions`; see latest run).
- `docs/evidence/workload-before.txt` — broken handler workload metrics and stored data.
- `docs/evidence/workload-after.txt` — fixed handler workload metrics and stored data.
- `docs/evidence/logs-after.txt` — structured log excerpt following account/profile/job/attempt failure → release → recovery.
