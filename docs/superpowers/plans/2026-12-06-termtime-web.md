# Termtime Web Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Laravel site at `termtime.itdesk.io` where users log in, their Macs upload tracked time through a token API, and role-limited reports and shared clients/projects are viewable.

**Architecture:** Laravel app in `web/`, Blade pages, Sanctum device tokens, MariaDB. Time is stored as raw segments and aggregated by one `ReportService` that applies the role rules. The Mac CLI uploads finished segments (phase 2).

**Tech Stack:** PHP 8.5, Laravel (latest stable), Breeze Blade, Sanctum, MariaDB 11.4 (SQLite in tests), PHPUnit, plain CSS.

**Spec:** `docs/superpowers/specs/2026-12-06-termtime-web-design.md`

## Global Constraints

- Server: cPanel/CloudLinux, nginx, PHP `ea-php85`, Composer 2.9, git, MariaDB 11.4, **no Node, no Python on the server**. Built assets are committed.
- Document root is `~/termtime/public`; database and user `itdeskio_termtime`; secrets only in the server's `.env`.
- Roles: `individual`, `project`, `accounting`, `admin` (exact strings). One role per user. No public registration.
- Never upload or store commands, tab titles or folder paths. Segments carry only `uuid`, `project_id|null`, `started_at`, `ended_at`.
- API under `/api/v1`, bearer device token, throttled. Segments max 24h, not in the future, idempotent on `uuid`.
- A user's counted time never exceeds wall-clock time when two devices overlap; the later start wins.
- HTTPS only. Tokens hashed (Sanctum default).

## Review Focus

1. A segment crossing midnight in the user's timezone: report days must split it, and week/month totals must still sum to the exact seconds. (Task 7)
2. A user's assignment removed, or a project archived, after time was recorded: history stays in reports; new uploads for it are rejected per item. (Tasks 4, 6, 7)
3. A deactivated user's device token must stop working immediately, on every API route. (Task 6)
4. A project or client name starting with `=`, `+`, `-` or `@` must not become a live formula in CSV exports. (Task 8)
5. `project` role totals must not leak per-person data through the CSV or any query parameter such as `?user=`. (Tasks 7, 8)

## File Structure (under `web/`)

- `app/Enums/Role.php`: the four roles and capability helpers.
- `app/Models/{User,Client,Project,Device,TimeSegment}.php`
- `app/Policies/`, `app/Providers/AuthServiceProvider` gates: who may administer, see which report.
- `app/Services/SegmentIngest.php`: validation-adjacent logic, idempotency, overlap rule.
- `app/Services/ReportService.php`: all aggregation, role-filtered. The only place reports query `time_segments`.
- `app/Http/Controllers/{Admin/*,DeviceController,ReportController,Api/*}.php`
- `app/Console/Commands/CreateAdmin.php`: `termtime:create-admin`.
- `resources/views/`: Blade pages. `routes/{web,api}.php`
- `tests/Feature/`: one file per task area.
- `deploy.sh` (repo root of `web/`), `docs/deploy.md`.

---

### Task 1: Scaffold and tooling

**Files:** Create `web/` via `composer create-project laravel/laravel web`; add Breeze (Blade), Sanctum; Modify `web/.env.example`, root `.gitignore`.

**Interfaces:** Produces a booting app where `php artisan test` runs against in-memory SQLite and `/login` renders.

- [ ] **Step 1:** Check local prerequisites: `php -v` (8.2+ locally is fine for dev if the lockfile supports 8.5 constraints; otherwise install PHP via Homebrew) and `composer -V`. If missing, stop and tell the user.
- [ ] **Step 2:** Scaffold Laravel in `web/`, require `laravel/breeze --dev`, run `breeze:install blade`, confirm Sanctum is installed (`install:api`).
- [ ] **Step 3:** Set `composer.json` `config.platform.php` to `8.5` so the lockfile resolves for the server. Configure `phpunit.xml` for SQLite `:memory:`.
- [ ] **Step 4:** Remove the Breeze registration route and view link (no public signup). Write test `test_registration_route_is_gone` (GET `/register` returns 404).
- [ ] **Step 5:** Build assets once (`npm install && npm run build` locally, Node is on the dev Mac), remove `public/build` from `.gitignore`, so built assets are committed.
- [ ] **Step 6:** Run `php artisan test`. Expected: PASS. Commit `feat(web): scaffold laravel with breeze and sanctum`.

### Task 2: Schema and models

**Files:** Create migrations and models listed above; `app/Enums/Role.php`; Test `tests/Feature/SchemaTest.php`.

**Interfaces:**
- Produces `enum Role: string { Individual='individual'; Project='project'; Accounting='accounting'; Admin='admin'; }`
- `User`: `role` (cast to `Role`), `active` bool, `timezone` string default `'UTC'` (**plan decision**: reports need a day boundary; this is not in the spec). Relations `projects()` (via `project_user`), `devices()`, `segments()`.
- `Client` (`name`, `archived_at`), `Project` (`client_id` nullable, `name`, `archived_at`; `client()`, `users()`).
- `Device` (`user_id`, `name`, `last_seen_at`, `settings` json; `tokens()` via Sanctum `HasApiTokens` on `Device`, so the token belongs to the device and resolves the user through `device->user`).
- `TimeSegment` (`user_id`, `device_id`, `project_id` nullable, `started_at`, `ended_at`, `uuid`; unique `(device_id, uuid)`; index `(user_id, started_at)`, `(project_id, started_at)`).

- [ ] **Step 1:** Write tests: role cast round-trips; `(device_id, uuid)` uniqueness raises; deleting a user is blocked while segments exist (soft-deactivate only, enforced by FK `restrictOnDelete`).
- [ ] **Step 2:** Run, expect FAIL. Step 3: write migrations, models, factories. Step 4: run, expect PASS. Step 5: commit.

### Task 3: Authorization and first admin

**Files:** `app/Policies/*`, gates in `AuthServiceProvider`, `app/Console/Commands/CreateAdmin.php`, middleware `EnsureUserActive`; Test `tests/Feature/AuthorizationTest.php`.

**Interfaces:** Gates `admin`, `view-all-totals` (accounting|admin), `view-people` (admin), `view-assigned-totals` (project|accounting|admin). Command `termtime:create-admin {email} {name}` prompts for password.

- [ ] **Step 1:** Tests: each gate allows exactly the roles in the spec table; deactivated user is logged out and cannot log in; `termtime:create-admin` creates an `admin` (no seeded password anywhere in the repo).
- [ ] **Step 2-4:** Run to fail, implement, run to pass. Step 5: commit.

### Task 4: Admin screens (users, clients, projects, assignments)

**Files:** `app/Http/Controllers/Admin/{UserController,ClientController,ProjectController}.php`, views under `resources/views/admin/`, routes under `/admin` with `can:admin`; Test `tests/Feature/AdminTest.php`.

**Interfaces:** Consumes gates from Task 3. Produces routes named `admin.users.*`, `admin.clients.*`, `admin.projects.*`, and assignment sync via `PUT admin/projects/{project}/users` taking `user_ids[]`.

- [ ] **Step 1:** Tests: non-admin gets 403 on every `/admin` route; admin can create a user with a role and temporary password, deactivate, create client/project, archive, and assign users; archiving never deletes segments.
- [ ] **Step 2-4:** Fail, implement (plain forms, server-side validation, email unique case-insensitively), pass. Step 5: commit.

### Task 5: Devices

**Files:** `app/Http/Controllers/DeviceController.php`, views `devices/*`; Test `tests/Feature/DeviceTest.php`.

**Interfaces:** `POST /devices` creates a `Device` and returns the page showing the plain token once plus the line `termtime login --server <app url> --token <token>`; `DELETE /devices/{device}` revokes tokens and deletes the device (segments keep `device_id` nullable on delete: add `nullOnDelete` in Task 2's migration). Users only see their own devices; admins do not see others' tokens.

- [ ] **Step 1:** Tests: token is shown once and only its hash is stored; another user's device returns 404; revoked token gets 401 at the API (after Task 6); settings snapshot renders read-only.
- [ ] **Step 2-4:** Fail, implement, pass. Step 5: commit.

### Task 6: Device API

**Files:** `routes/api.php`, `app/Http/Controllers/Api/{ProjectController,SegmentController,DeviceSettingsController}.php`, `app/Services/SegmentIngest.php`; Test `tests/Feature/ApiTest.php`.

**Interfaces:**
- `GET /api/v1/projects` -> `[{id, name, client: {id, name}|null}]`, assigned and not archived.
- `POST /api/v1/segments` body `{segments: [{uuid, project_id|null, started_at, ended_at}]}` -> `{results: [{uuid, status: "accepted"|"duplicate"|"rejected", reason?}]}` (HTTP 200 even with per-item rejections; max 500 items per request).
- `PUT /api/v1/device/settings` body `{settings: {...}}` (max 8 KB, stored as JSON, also bumps `last_seen_at`).
- `SegmentIngest::ingest(Device $device, array $items): array` implements the overlap rule: for the same user, an incoming segment that overlaps an existing segment from **another device** keeps its span and **trims the earlier-starting one** so the later start wins; same-device overlaps are rejected as `reason: "overlap"`. Runs in one DB transaction per request.
- Middleware: `auth:sanctum` plus an active-user check that returns 401 when `device->user->active` is false.

- [ ] **Step 1:** Tests, each with exact values: duplicate `uuid` returns `duplicate` and stores one row; unassigned or archived project -> `rejected` `project_not_allowed`; end before start, over 24h, or future -> `rejected`; two devices overlapping 10:00-10:30 and 10:20-10:50 leave 10:00-10:20 and 10:20-10:50 (total 50 min); out-of-order upload gives the same result; deactivated user's token gets 401 on all three routes; throttle returns 429 over the limit.
- [ ] **Step 2-4:** Fail, implement, pass. Step 5: commit.

### Task 7: ReportService

**Files:** `app/Services/ReportService.php`, `app/Support/DateRange.php`; Test `tests/Feature/ReportServiceTest.php`.

**Interfaces:**
- `DateRange::fromKey(string $key, ?string $from, ?string $to, string $tz): DateRange` for keys `today, yesterday, week, last-week, month, last-month, custom` (weeks start Monday, matching the CLI), exposing UTC `start`/`end`.
- `ReportService::for(User $viewer)`: `byProject(DateRange): Collection<{project, client, seconds}>`, `byClient(DateRange)`, `byDay(DateRange)`, `byPerson(DateRange)`. Each method returns only what the viewer's role permits, and throws `AuthorizationException` for `byPerson` unless admin; `individual` results are always the viewer's own segments on assigned projects; `project` sums all users on assigned projects; `accounting`/`admin` sum everything. Segments are clipped to the range and split at midnight in the viewer's timezone. History on since-unassigned or archived projects stays for `accounting`/`admin`; for `individual`/`project` it stays on projects they were ever assigned (**plan decision**: keep assignments, add `removed_at` rather than deleting pivot rows; adjust Task 4 sync accordingly).
- Unassigned (null project) time appears as `project = null` for the person who tracked it and admins only.

- [ ] **Step 1:** Tests: the full 4-role matrix over a fixed fixture of 3 users, 2 clients, 4 projects; midnight split in `Pacific/Auckland` sums to exact seconds; week/month boundaries; removed assignment keeps history; archived project still reported; `project` role cannot obtain per-person rows by any method.
- [ ] **Step 2-4:** Fail, implement with SQL aggregation (no loading all segments into PHP), pass. Step 5: commit.

### Task 8: Report pages and CSV

**Files:** `ReportController`, views `reports/*`, route `GET /reports?range=&from=&to=&view=` and `GET /reports.csv`; Test `tests/Feature/ReportPageTest.php`.

**Interfaces:** Consumes `ReportService::for(auth()->user())`. `view` is one of `projects|clients|days|people`; an unavailable view for the role returns 403. Query parameters never widen scope. CSV columns: `date,person?,client,project,hours` (`person` only for admin), cells starting with `=`, `+`, `-`, `@` prefixed with `'`. Hours to 2 decimals from exact seconds.

- [ ] **Step 1:** Tests: each role sees only its permitted views and numbers; `?user=2` is ignored for non-admin; CSV for `project` role has no person column; formula-leading names are prefixed; CSV totals equal page totals.
- [ ] **Step 2-4:** Fail, implement (tables and CSS bars, no chart library), pass. Step 5: commit.

### Task 9: Deploy to termtime.itdesk.io

**Files:** `web/deploy.sh`, `web/docs/deploy.md`; server-side only: subdomain, database, `.env`, cron.

**Needs from the user (before this task):** confirmation that I may create the subdomain and database via `uapi` over SSH as `itdeskio` (or that they do it in cPanel), the DNS state of `termtime.itdesk.io`, a git remote the server can pull from (or approval to `rsync` instead), the backup preference, and a mail account/SMTP details for password resets.

- [ ] **Step 1:** Create subdomain `termtime.itdesk.io` with document root `/home/itdeskio/termtime/public`, PHP `ea-php85`; request AutoSSL. Verify: `curl -I https://termtime.itdesk.io` returns a valid certificate.
- [ ] **Step 2:** Create database/user `itdeskio_termtime`, store credentials only in `~/termtime/.env` (mode 600) with `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, mail settings.
- [ ] **Step 3:** `deploy.sh` runs, in order: sync code (git pull or rsync of `web/` excluding `.env`, `node_modules`, tests), `composer install --no-dev -o`, `php artisan migrate --force`, `php artisan optimize`. Idempotent; aborts on first failure.
- [ ] **Step 4:** Add the cron line `* * * * * cd ~/termtime && php artisan schedule:run` and a nightly `mysqldump` backup job (retention 14 days) per the user's preference; schedule pruning of expired tokens/reset records.
- [ ] **Step 5:** Run `php artisan termtime:create-admin` on the server. Smoke test over HTTPS: login works; admin creates a client, project and user; a device token posts a segment with `curl` and it appears in the report; password-reset email arrives; `APP_DEBUG` off (a 404 page shows no stack trace).
- [ ] **Step 6:** Commit and record the deploy steps in `docs/deploy.md`.

### Task 10: Mac client (phase 2)

**Files:** Modify `bin/termtime`, `app/Sources/Termtime/{Engine,SettingsView}.swift`, `README.md`; Test `tests/test_termtime.py`.

**Interfaces:** `termtime login --server URL --token T` stores the token (Keychain via `security` CLI, fallback `~/.termtime/server.json` mode 600). `termtime sync` pulls `GET /api/v1/projects`, uploads closed segments (those ended before the last event minus the idle threshold) in batches of 500 with stable `uuid = sha1(start|end|project)`, records `uploaded_through` locally, handles offline by exiting 0 and retrying next run, and pushes the settings snapshot. Exit codes: 0 ok/offline, 2 auth failure.

- [ ] **Step 1:** Tests (existing Python test style, fake local HTTP server): uploaded payload contains no folder paths; rerunning sends nothing new; offline run exits 0 without losing progress; 401 exits 2 with a clear message; the same segment always has the same `uuid`.
- [ ] **Step 2-4:** Fail, implement, pass. Step 5: add Settings controls (server URL, "Sync", status line) and call `termtime sync` on the app's refresh. Step 6: update the README: sync is opt-in and lists exactly what is uploaded. Step 7: commit.

---

## Self-review

- **Spec coverage:** roles (3, 7, 8), data model (2), API (6), website: login/reset (1, 9), reports/CSV (7, 8), devices (5), admin (4), Mac client (10), deployment/cron/backup (9), testing in every task. Anti-goals: no paths uploaded (6, 10), no role leakage (7, 8), no double count (6), offline (10).
- **Plan decisions beyond the spec (to confirm):** `users.timezone` (default UTC) for day boundaries; assignments kept with `removed_at` so history survives; 500 items per upload; 24h segment cap enforced server-side.
- **Types:** `Role`, `DateRange::fromKey`, `ReportService::for`, `SegmentIngest::ingest` are named identically wherever used.
