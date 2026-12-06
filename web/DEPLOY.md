# Deploying Termtime Web

Server: cPanel account `itdeskio` (ssh alias `itdeskio`), `termtime.itdesk.io`, PHP 8.5, MariaDB `itdeskio_termtime`.

## Layout (server)
- `~/termtime/app`: the live release (a real directory, swapped by rename; see `deploy.sh` for why not a symlink)
- `~/termtime/previous`: the last release, for rollback
- `~/termtime/shared/.env` (mode 600), `shared/storage`, `shared/well-known` (AutoSSL), `shared/backup.sh`, `shared/my.cnf`
- `~/termtime/backups`: nightly gzip dumps (cron 03:17, 14 days)
- `~/public_html/termtime/public` -> `~/termtime/app/public` (cPanel requires the docroot under `public_html`)
- cron: `schedule:run` every minute (prunes tokens and reset records daily)

## Deploy
`web/deploy.sh` (from a clean commit; only `HEAD` is shipped). Roll back:
`ssh itdeskio 'cd termtime && mv app broken && mv previous app && cd app && php artisan optimize'`

## First admin
`ssh -t itdeskio 'cd termtime/app && php artisan termtime:create-admin you@example.com "Your Name"'`

## Notes
- Built front-end assets in `web/public/build` are committed; rebuild with `npm run build` in `web/` when views change.
- Do not edit the crontab with a read-modify-write pipe: edit a file and `crontab file`.
