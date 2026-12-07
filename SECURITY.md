# Security policy

Termtime records which folder you are working in and for how long, and can upload that to a web account
you control. It handles sign-in tokens and billing time, so security reports are welcome and taken seriously.

## Reporting a vulnerability

Please **do not open a public issue** for a security problem.

Report it privately through GitHub:
**<https://github.com/richtom80/termtime/security/advisories/new>**
(the repository's *Security* tab, then *Report a vulnerability*).

Include what you found, the steps to reproduce it, which part is affected (see below) and the version or commit.
A proof of concept helps; please don't test against anyone else's account or data.

What to expect, as targets rather than guarantees: an acknowledgement within 7 days, an assessment within 14 days, and
a fix or a clear plan for one soon after. You will be credited in the advisory unless you prefer not to be.

## Supported versions

Only the latest release, and the current `main` branch, receive security fixes. Update with the installer for your
platform, or `web/deploy.sh` for a self-hosted web app.

## What is in scope

| Part | Examples |
| --- | --- |
| Web app (`web/`) | Authentication or role bypass (individual, project, accounting, admin), seeing another person's time, the sync and ledger API, injection, cross-site scripting, request forgery, CSV or Excel export injection |
| `termtime` command (`bin/termtime`) | Handling of the sign-in token and local files, anything that makes it read or write outside its own data folder |
| Shell hooks (`shell/termtime.zsh`, `shell/termtime.ps1`, `windows/clink/termtime.lua`) | Logging anything beyond time, session and folder; breaking the user's shell or prompt |
| Mac app and Windows tray, installers (`app/`, `windows/`) | Privilege escalation, unsafe handling of files or paths, tampering with the installer or its bundled Python |

Out of scope: problems that need an attacker who already controls your account or has full access to your computer,
denial of service by sending a very large volume of requests, and findings in third-party software that Termtime
only uses (report those upstream, though do tell us if Termtime uses it unsafely).

## What Termtime does to protect you

- **Command text is never recorded.** The log holds a time, a session, an event type and a folder path, and nothing
  else. The hooks see what you type only to notice that you pressed Enter.
- **Nothing leaves your computer unless you connect a web account.** When you do, only time segments, manual
  entries and the settings listed under *Web sync* in the README are uploaded, over HTTPS (plain HTTP is accepted only
  for `localhost`).
- **Per-device tokens.** Each computer signs in with its own token, shown once and revocable from the website. A
  revoked token or disabled user is refused straight away.
- **Roles are enforced on the server**, not only hidden in the interface: people see only the projects and
  colleagues they are allowed to.
- **Manual time is append-only.** Entries and adjustments are never edited or deleted, an undo adds a reversing row,
  and each carries its note, source and time, so changes can be audited.
- **Spreadsheet-safe exports.** Names that look like formulas are neutralised in CSV and kept as plain text in Excel files.
- On macOS and Linux the token file is created readable by you only.

## Known limitations

- **The installers are not code-signed.** macOS Gatekeeper and Windows SmartScreen will warn when you first open
  them. Download them only from this repository's Releases page, and check that they came from a build you trust.
- **On Windows the token file relies on your user profile's permissions** (the default on Windows keeps other
  standard users out) rather than on file modes.
- **The Windows installer bundles its own copy of Python**, pinned to one version. It is updated when Termtime is
  released, not automatically. Use a newer release to pick up a newer Python.
- The local activity log and ledger are plain text in `~/.termtime`. Anyone who can read your account's files can see
  which folders you worked in.
- cmd.exe can only be tracked through Clink, a third-party tool. Termtime does not install it for you.

## For people running their own server

The web app is a standard Laravel application. Keep `.env` out of version control and out of the web root, serve it
over HTTPS only, keep PHP and the Composer dependencies updated, and give the first admin a strong password. If you
suspect a token has leaked, revoke that device on the Devices page, which stops it immediately.
