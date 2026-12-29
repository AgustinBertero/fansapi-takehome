# FansAPI Laravel take-home

Stack: Laravel 13, SQLite, Redis (Predis), Laravel Horizon, Laravel Scout (database driver), PHPUnit 12.

- Tests: `./vendor/bin/phpunit` (no Redis needed; in-memory SQLite, sync queue, array cache).
- Local queue: Redis via `docker compose up -d redis`; `.env` uses Redis port 6379 (`6380` in this checkout only).
- Run workload: start `php artisan horizon`, then `php artisan workload:run` (destructive local reset).
- OnlyFans access is configurable: `ONLYFANS_DRIVER=simulator` (fixtures) or `http` (`ONLYFANS_BASE_URL`).
- Do not commit `.env`, secrets, vendor, or local sqlite/logs.
