# Termtime Web: design

Status: draft for approval, 2026-12-06

## Intent

Termtime today is a single-user, local-only tool: a zsh hook logs activity, a Python CLI
turns it into per-project time, and a menu bar app shows it. The web component turns it into a
collaborative service. People log in to a website; each of their Macs uploads its tracked time
to their account through an API; the site shows reports and settings, and an organisation can
share clients and projects between its people with role-based visibility.

## Goals

- A Laravel website with login, hosted on the existing LAMP/cPanel server at `termtime.itdesk.io`.
- Multiple computers per user upload time to one account via a token-authenticated API.
- Clients and projects are managed on the site and shared between users. A client has many projects.
- Four roles with fixed visibility rules (below).
- Reports by person, project and client, over a date range, with CSV export (as the CLI has today).
- Each device's settings are viewable on the site.

## Non-goals (v1)

- Multi-tenant SaaS: one install is one organisation. No workspaces, billing or public signup.
- Clients logging in. A client is a label attached to projects.
- Editing a Mac's settings from the website (settings are shown read-only).
- Invoicing, rates, budgets, manual time entry, timers started from the web.
- Windows/Linux trackers, and non-zsh shells.

## Anti-goals (a failure even if it technically works)

- Uploading commands, tab titles or folder paths. Only start, end and project leave the Mac.
- A role seeing more than its rule allows, including through the API or CSV export.
- Double-counted time when two of one user's Macs are active at once.
- Anything that breaks offline use. The Mac must keep tracking and report locally when the
  server is unreachable, then catch up.

## Constraints

Server (investigated 2026-12-06, read-only): cPanel on CloudLinux EL9, nginx front end, user
`itdeskio` without root, PHP 8.5 selectable per domain (`ea-php85`), Composer 2.9, git, MariaDB
11.4 (databases prefixed `itdeskio_`), no Node and no Python 3. `status.itdesk.io` already runs
a Laravel app served from a `public/` document root, so the pattern is known to work.
Not yet verified: that the subdomain can be created with AutoSSL, and that outbound mail works.

## Approaches considered

| | Approach | Trade-off |
|---|---|---|
| A | Python server, server-rendered | Reuses Python merge logic, but the server has no Python 3. Ruled out. |
| B | Next.js with Postgres | Rich UI, but needs Node and a second language. Not available on the host. Ruled out. |
| C | Supabase | Least code, but roles become row-level-security rules, and it isn't LAMP. Ruled out. |
| D | **Laravel + MariaDB (chosen)** | Fits the host with no changes. Auth, API tokens and role checks are built in. Pages are Blade, so no Node on the server. |

Chosen: D, by the user's decision (LAMP hosting) and the investigation above.

## Roles

One role per user, set by an admin.

| Role | Sees |
|---|---|
| `individual` | Only their own time, per project (projects they are assigned to). |
| `project` | Total time per project, for the projects they are assigned to. Totals only, no per-person breakdown. |
| `accounting` | Total time for all projects and all clients. |
| `admin` | Everything, including per-person breakdowns, and administration of users, projects, clients and assignments. |

Every role also sees and manages their own devices and the settings of their own devices.

Rules enforced in one place (Laravel policies and a single report-query service), and tested as a
matrix. The CSV export applies the same rules as the page it comes from.

## Data model

- `users`: name, email, password, `role` (individual | project | accounting | admin), `active`.
- `clients`: name, `archived_at`.
- `projects`: `client_id` (nullable), name, `archived_at`.
- `project_user`: assignments. A user may record time only against projects they are assigned to.
- `devices`: `user_id`, name (for example "Rich's MacBook"), `last_seen_at`, `settings` (JSON snapshot, see below). Auth uses Sanctum personal access tokens tied to a device, revocable.
- `time_segments`: `user_id`, `device_id`, `project_id` (nullable = unassigned), `started_at`, `ended_at` (UTC), `uuid` (unique per device, for idempotent upload).

Time is stored as segments, never pre-aggregated. Reports aggregate in SQL.

## API (`/api/v1`, bearer device token, throttled)

- `GET /projects`: projects the token's user is assigned to, with client names and ids.
- `POST /segments`: a batch of `{uuid, project_id|null, started_at, ended_at}`. Idempotent on `uuid`. Rejects project ids the user isn't assigned to, segments in the future, and segments longer than 24h. Responds with per-item accepted/rejected so the client can retry only what failed.
- `PUT /device/settings`: a snapshot of the device's non-sensitive settings (idle threshold, rounding, long-command handling, version). Shown read-only on the site.

**Overlap rule.** A user's total must never exceed wall-clock time. When segments from two
devices of one user overlap, the overlapped span counts once, going to the segment with the later
start (matching the existing "most recent activity wins" rule). The invariant is required; the
mechanism (ingest-time trimming or report-time union) is the builder's call, with a test.

## Website

- Login, logout, password reset. No public registration: admins create users (or invite by email).
- **Reports:** date-range picker (today, week, last week, month, last month, custom, as in the CLI). Views per role as in the table. CSV export.
- **My devices:** list, add (shows a token once with the `termtime login` command to paste), revoke, last seen, settings snapshot.
- **Admin:** users (create, role, deactivate), clients, projects (client, archive), assignments.
- Blade pages with plain CSS and a small amount of JS. Assets are built on the developer's Mac and committed, so the server needs no Node.

## Mac client changes (second phase, after the server works)

- `termtime login --server https://termtime.itdesk.io --token ...` stores the token in the macOS Keychain (or `~/.termtime` with mode 600 as fallback).
- `termtime sync` pulls the project list and uploads finished segments not yet uploaded, tracking progress locally. The existing idle and tab-merge logic stays in the CLI.
- Folder to project mapping stays in the local config, now choosing from the server's project list.
- The menu bar app runs sync on its refresh and shows a sync status and an on/off switch in Settings.
- The README's "Everything stays on your Mac" line is updated: syncing is opt-in, and it states exactly what is uploaded.

## Deployment

- Code in the repo under `web/`.
- cPanel: create `termtime.itdesk.io` with document root `~/termtime/public`, PHP `ea-php85`, AutoSSL.
- MariaDB database and user `itdeskio_termtime` created in cPanel; credentials only in the server's `.env`.
- Deploy over SSH: `git pull`, `composer install --no-dev -o`, `php artisan migrate --force`, `php artisan optimize`. A small `deploy.sh` wraps it.
- One cron line for `php artisan schedule:run` (for example for pruning expired tokens and password reset records).
- First admin through an artisan command, not a seeded password.
- HTTPS only, HSTS, throttled login and API, hashed tokens, daily database backup (cPanel backup or a `mysqldump` cron) to be confirmed with the user.

## Testing

PHPUnit feature tests for: the role/visibility matrix on every report and export; segment upload
idempotency, validation and the overlap invariant; assignment enforcement; token revocation.

## Left to the builder

Laravel starter kit choice (Breeze Blade stack suggested), CSS approach, table and index design,
overlap mechanism, report UI details, and the Keychain versus file token storage.

## Calls I made (please check)

1. One organisation per install, no workspaces.
2. `accounting` sees totals for all projects and clients, **not** per-person breakdowns (admin does). If accounting needs per-person hours for payroll or billing, say so.
3. `project` and `individual` visibility is limited to projects assigned to the user; every role needs assignments to record time.
4. Admin-created users only; no self-signup.
5. Settings on the site are read-only snapshots from each Mac.
6. Unassigned time (folders not mapped to a project) is uploaded with a null project and visible to the person who tracked it, and to admins.
7. Mac-side work comes after the server, as a second phase.
