# termtime

<img src="app/icon/preview.png" alt="Termtime icon" width="128" align="right">

Tracks how long you actively work in each project folder in Terminal, and turns it into timesheets.
A macOS menu bar app (or a Windows tray icon) shows today's total and a per-project breakdown; a shell hook does the logging (zsh on Mac, PowerShell and cmd on Windows).

<img src="app/icon/menubar-preview.png" alt="Menu bar icon, idle and tracking, in light and dark menu bars" width="352">

## Download

Installers for each release are on the [Releases page](https://github.com/richtom80/termtime/releases).
The current beta is **v1.0.0-beta.1**:

| | Download | Needs |
| --- | --- | --- |
| **Mac** | [Termtime-1.0.0-beta.1.dmg](https://github.com/richtom80/termtime/releases/download/v1.0.0-beta.1/Termtime-1.0.0-beta.1.dmg) | macOS 13 or later |
| **Windows** | [Termtime-1.0.0-beta.1.msi](https://github.com/richtom80/termtime/releases/download/v1.0.0-beta.1/Termtime-1.0.0-beta.1.msi) | Windows 10 or 11 |

**Mac**

1. Open the `.dmg` and drag **Termtime** onto **Applications**.
2. The beta isn't notarised by Apple yet, so the first time, right-click Termtime and choose **Open**, then **Open** again.
3. Termtime adds its shell hook to `~/.zshrc` on first launch. Open a new Terminal tab and the menu bar shows your time.

**Windows**

1. Run the `.msi`. It installs for your account only and needs no administrator rights; Python is included.
2. The beta isn't code-signed yet, so SmartScreen may say "Windows protected your PC": choose **More info**, then **Run anyway**.
3. Open a new PowerShell or Windows Terminal window and run `termtime`. A tray icon appears with today's total.
4. To track Command Prompt (cmd.exe) as well, install [Clink](https://chrisant996.github.io/clink/) (`winget install chrisant996.Clink`),
   then run this once in PowerShell to register it:
   `powershell -ExecutionPolicy Bypass -File "$env:LOCALAPPDATA\Programs\Termtime\windows\install.ps1" -InPlace`
5. Remove it any time from Settings, Apps. Your time log in `%USERPROFILE%\.termtime` is kept.

If Windows PowerShell says it can't run scripts, run `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned` once.
Both installers are unsigned betas; if you want to check what you downloaded, every build is made by
[GitHub Actions](https://github.com/richtom80/termtime/actions/workflows/installers.yml) from the tagged source.

Prefer to build it yourself? See [Install](#install) (Mac) and [Windows](#windows).

## Requirements

- macOS 13 or later (or Windows 10/11, see [Windows](#windows))
- zsh (the macOS default shell)
- python3 (comes with the Xcode command line tools)
- To build the app: Xcode, or the command line tools (with Xcode installed, the build script uses it automatically)

## How it works

1. **A zsh hook** (`shell/termtime.zsh`) writes one line to `~/.termtime/activity.log` whenever you
   open a tab, change folder, run a command, a command finishes, or you type at the prompt
   (at most once every 30 seconds). It records the time, the tab and the folder. It never records
   the commands you type.
2. **The `termtime` command** reads that log and adds up active time per project:
   - The time between two events counts as work, but any gap longer than the idle threshold
     (5 minutes by default) only counts as 5 minutes. Walking away doesn't inflate the timesheet.
   - All tabs share one timeline, so two open tabs never double-count. Each moment goes to the
     folder that saw the most recent activity.
   - A folder maps to a project by your `[projects]` list first, then by its git repository name,
     then by its first folder under `~/Development`, `~/Projects`, `~/Code` or `~/Sites`. Anything else is
     `(unassigned)`.
3. **Termtime.app**, a menu bar app (`app/`), shows today's total in the menu bar and a panel with
   today, this week and this month per project, plus CSV export. Its settings window covers the
   idle threshold, long commands, billing rounding, project names and grouping, menu bar display, refresh
   rate and launch at login. It adds the shell hook to `~/.zshrc` on first launch, and can remove it again from Settings.
   (`extras/termtime.1m.sh` is a lighter SwiftBar alternative.)

By default everything stays on your Mac (see [Web sync](#web-sync-optional) to change that). It needs only zsh (the macOS default) and python3 (comes with the
Xcode command line tools: run `xcode-select --install` if `python3` asks for it).

## Install

Download `Termtime-x.y.z.dmg` from the [Releases page](https://github.com/richtom80/termtime/releases) and drag Termtime to Applications
(it is not notarised, so the first time, right-click it and choose Open). Or build the menu bar app yourself
(needs macOS 13+ and Xcode or the command line tools):

```bash
app/build-app.sh --install     # builds, copies to ~/Applications and opens it
```

On first launch the app appends two lines to the end of `~/.zshrc` (a comment and a `source` line
ending in `# termtime`) and keeps a copy of your original at `~/.zshrc.termtime-backup`. If
`~/.zshrc` is a symlink, the file it points to is edited and the link is left alone. Open a new
Terminal tab to start tracking. It only does this once: to take it out, use Settings > Tracking >
"Remove from ~/.zshrc" (it won't be added back), and "Add again" puts it back.

For the `termtime` command line tool as well:

```bash
./install.sh
```

It links `termtime` into `~/.local/bin` and prints the `~/.zshrc` line, without editing the file.

## Windows

Termtime also runs on Windows 10 and 11. It tracks **PowerShell** (Windows PowerShell 5.1 and PowerShell 7),
**Command Prompt** (cmd.exe) and anything in **Windows Terminal** that runs one of those, and writes the same
log, so reports, billing rounding, manual time and web sync all work the same way.

The easiest way is the installer from the [Releases page](https://github.com/richtom80/termtime/releases): `Termtime-x.y.z.msi` installs for
your account only (no administrator rights) and includes its own Python. The installers are not code-signed, so
SmartScreen may ask you to confirm. Or install from a checkout of this repo, which needs Python 3
(`winget install Python.Python.3.12`):

```powershell
powershell -ExecutionPolicy Bypass -File windows\install.ps1
```

That gets you the `termtime` command and the shell hooks. The tray icon (`windows/tray/Termtime.Tray`) is a
compiled WinUI 3 app, so to also get a tray icon from a checkout, build it first (needs the .NET SDK and Visual
Studio's "Desktop development with C++" workload, for its Native AOT build) and then run the installer:

```powershell
dotnet publish windows\tray\Termtime.Tray -c Release --self-contained -p:PublishAot=true -p:WindowsPackageType=None
powershell -ExecutionPolicy Bypass -File windows\install.ps1
```

The installer copies Termtime to `%USERPROFILE%\.termtime\app`, puts the `termtime` command on your PATH, adds one
line to the end of your PowerShell profile (a copy of the original is kept as `profile.ps1.termtime-backup`),
and starts a tray icon at sign-in. Open a new terminal window to start tracking. Remove it all with
`windows\install.ps1 -Remove` (your time log is left alone).

| Where you work | How it's tracked |
| --- | --- |
| PowerShell, in the console, Windows Terminal or VS Code | `shell/termtime.ps1` wraps your prompt and the Enter key. Your prompt theme (oh-my-posh, starship) keeps working. |
| Command Prompt (cmd.exe) | cmd has no hooks, so this needs [Clink](https://chrisant996.github.io/clink/) (`winget install chrisant996.Clink`). Run the installer again afterwards and it registers `windows/clink/termtime.lua`. Without Clink, cmd is not tracked. |
| WSL (Linux shells inside Windows) | Not tracked by the Windows hooks. Use the zsh hook inside WSL; its log stays in the Linux home folder. |

The tray icon shows a green dot while time is being recorded. Click it for a panel with today's, this week's
and this month's per-project bars, the web account's sync status, and buttons to export a CSV, refresh, or open
Settings. Settings has tabs for idle/rounding rules, named projects, manual time and adjustments (with undo), the
web account, and the PowerShell/cmd hooks - the same things the Mac app's Settings window has.

Differences from the Mac: Windows records when you run a command and when it finishes, not every pause while typing,
so long stretches of only reading or typing at a prompt count up to the idle threshold, as usual. Windows PowerShell 5.1
refuses to run your own profile on a fresh PC; the installer warns and `-FixExecutionPolicy` fixes it for your account only.

## Use

```bash
termtime                     # today so far, and which project this folder counts toward
termtime report              # this week as a grid, projects by day
termtime report --last-week
termtime report --month      # per-day list
termtime csv --last-month -o ~/Desktop/november.csv
termtime folders             # every folder seen and its project: handy for setting up [projects]
termtime config              # where the settings file is
```

Time Termtime couldn't see, or time it got wrong, can be added and corrected, with a required note:

```bash
termtime add "Acme website" 1h30m --date 2026-12-01 --note "Client workshop, off-machine"
termtime adjust "Acme website" -45m --date 2026-12-03 --note "Left the agent running over lunch"
termtime entries --month                       # the audit trail: what, when, why, and whether it has synced
termtime entries --undo 3f9a1c2e --note "Entered twice"   # adds a reversing row; nothing is ever deleted
```

Entries are saved in `~/.termtime/ledger.jsonl` (works offline) and uploaded with `termtime sync`. The app has the
same under **Settings > Entries**, and the website under **Entries**. You can only change your own time, on projects
you are assigned to, and a project's day can't go below zero. Names must match the website's project names.

Ranges: `--today`, `--yesterday`, `--week`, `--last-week`, `--month`, `--last-month`, or
`--from 2026-12-01 --to 2026-12-15`.

## Settings

`~/.termtime/config.ini`:

```ini
[settings]
idle_minutes = 5            # longest gap that still counts as working
long_command_minutes = 0    # count running builds/tests up to this long (0 = treat like idle)
auto_project = git          # git | roots | none
roots = ~/Development, ~/Projects, ~/Code, ~/Sites
round_minutes = 0           # billing block: each project's day is rounded UP to whole blocks (e.g. 30: 2 min -> 30, 31 -> 60)
hide_unassigned = false

[projects]
~/Code/acme-site = Acme website
~/Code/acme-* = Acme        # globs work; the longest match wins
```

## How the app and the command fit together

The app bundles the `termtime` script and the zsh hook, copies them into `~/.termtime/app/` on
launch, and runs `termtime summary` (JSON) every minute. Settings are saved with
`termtime config --set-json`, so the app and the command always read the same
`~/.termtime/config.ini`.

## Tests

```bash
python3 -m unittest discover -s tests
```

## Known limits (v1)

- zsh only. Bash and fish would need their own hook.
- Time reading docs or in your editor counts only if Terminal sees activity within the idle window.
- After each break, up to one idle window (5 minutes) is credited to the folder you left.

## Privacy

Everything stays on your Mac unless you connect a web account. The log holds timestamps, a tab id and the folder you were in; the
commands you type are never recorded. With a web account, only the items under [Web sync](#web-sync-optional) are uploaded.

## License

MIT. See [LICENSE](LICENSE).

## Web sync (optional)

`web/` is a Laravel site (deployed at `termtime.itdesk.io`) where people log in, share clients and
projects, and see reports by role (individual, project, accounting, admin). Sync is off until you
connect a Mac:

```bash
# On the website: Devices > Add device, then paste the command it shows once:
termtime login --server https://termtime.itdesk.io --token 1|abc...
termtime sync          # upload new time; safe to run any time or from cron; offline is fine
termtime logout        # forget the account on this Mac
```

The menu bar app does the same from **Settings > Web account**: paste the server and the device
token, then it syncs about every 5 minutes (switch off under the same tab) and the panel shows
"Synced 2 minutes ago", "Offline, will retry" or a warning if the token was revoked. The token is
handed to the CLI on stdin, so it never appears in the process list.

**Linking folders to website projects:** in Settings > Projects, each named project has a link button
that lists the projects you're assigned to on the website (a green tick means linked, an orange
triangle means the name isn't on the site, so that time uploads as unassigned). "Folders seen" has a
"Link…" menu too. When you press Save after changing links, past time is sent again and moves to the
linked project (`termtime sync --resync` does the same by hand; `termtime projects` lists the choices).

**Billing rounding** (`round_minutes`) is applied the same way on the Mac and on the website: per person, per
project, per day, after manual time and adjustments are added. Reports show the billable (rounded) time, the real
time, and an "adjusted" marker where a person added or changed time. Unassigned time is never rounded.

What is uploaded: for each stretch of active time, its start, end and the website's project id
(matched by project name, otherwise "unassigned"), plus a snapshot of non-path settings (idle
minutes, rounding), and any manual time or adjustments you add, with their notes. Never folder paths, commands or tab names. Deploy notes: `web/DEPLOY.md`.

## Releasing

Installers are built only when a release is tagged, never on ordinary commits:

```bash
git tag v1.2.3 && git push origin v1.2.3
```

GitHub Actions then builds the Windows MSI (and installs, runs and removes it on a clean Windows machine as a check)
and the Mac disk image, and attaches both to a new release.
