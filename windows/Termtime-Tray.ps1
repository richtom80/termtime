# Termtime for Windows: a tray icon with a dropdown panel (today/week/month per project,
# web account sync, CSV export) and a Settings window (general, projects, entries, account,
# tracking) - parity with the Mac menu bar app, built on WinForms so nothing extra need be
# installed. It only talks to the bundled `termtime` CLI, so it never touches your log directly.
#
#   powershell -STA -File Termtime-Tray.ps1            run the tray icon
#   powershell -File Termtime-Tray.ps1 -Preview        print what the menu would say, then exit
#   powershell -File Termtime-Tray.ps1 -PreviewModel    print the panel's data model as JSON, then exit

param(
    [switch]$Preview,
    [switch]$PreviewModel,
    [string]$Period = 'today',           # for -PreviewModel: today | week | month
    [string[]]$ProfilePaths              # override which profile files count as "hooked" (used by tests)
)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$prefix = Split-Path -Parent $here
$cli = Join-Path $prefix 'bin\termtime.cmd'
if (-not (Test-Path $cli)) { $cli = Join-Path $here 'termtime.cmd' }   # running from a repo checkout
if ($env:TERMTIME_CLI) { $cli = $env:TERMTIME_CLI }                    # tests point this at their own command

function Format-Hm([double]$Seconds) {
    $m = [int][math]::Round($Seconds / 60)
    '{0}:{1:00}' -f [math]::Floor($m / 60), ($m % 60)
}

function Get-Summary {
    try {
        $json = (& $cli summary 2>$null | Out-String).Trim()
        if (-not $json) { return $null }
        $json | ConvertFrom-Json
    } catch { $null }
}

function Sum-Seconds($Rows) { ($Rows | Measure-Object -Property seconds -Sum).Sum }

# The menu as plain data, so the same code serves the tray and -Preview.
function Get-MenuModel($s) {
    if (-not $s) { return @(@{ text = 'Termtime: could not read your time (is Python installed?)'; kind = 'note' }) }
    $items = @()
    $today = [double](Sum-Seconds $s.today)
    $items += @{ text = ('Today   {0}' -f (Format-Hm $today)); kind = 'head' }
    foreach ($p in ($s.today | Select-Object -First 8)) {
        $items += @{ text = ('   {0}   {1}' -f $p.name, (Format-Hm $p.seconds)); kind = 'row' }
    }
    if (-not $s.today) { $items += @{ text = '   nothing recorded yet'; kind = 'note' } }
    $items += @{ text = ('This week   {0}' -f (Format-Hm ([double](Sum-Seconds $s.week)))); kind = 'head' }
    $items += @{ text = ('This month   {0}' -f (Format-Hm ([double](Sum-Seconds $s.month)))); kind = 'head' }
    if ($s.current_project) { $items += @{ text = ('Now: {0}' -f $s.current_project); kind = 'note' } }
    if (-not $s.log_exists) { $items += @{ text = 'No activity yet: open a new PowerShell or cmd window'; kind = 'note' } }
    $items
}

function Get-Tooltip($s) {
    if (-not $s) { return 'Termtime' }
    $t = 'Termtime {0} today' -f (Format-Hm ([double](Sum-Seconds $s.today)))
    if ($s.active) { $t += ' (tracking)' }
    $t
}

if ($Preview) {
    $s = Get-Summary
    Get-Tooltip $s
    (Get-MenuModel $s) | ForEach-Object { $_.text }
    return
}

# --- shared helpers for the rich panel and settings window ---------------------------------------

function Format-RelativeTime($Epoch) {
    if ($null -eq $Epoch) { return $null }
    $delta = [int]([DateTimeOffset]::UtcNow.ToUnixTimeSeconds()) - [int64]$Epoch
    if ($delta -lt 45) { return 'just now' }
    if ($delta -lt 90) { return '1 minute ago' }
    if ($delta -lt 45 * 60) { return "$([math]::Round($delta / 60)) minutes ago" }
    if ($delta -lt 90 * 60) { return '1 hour ago' }
    if ($delta -lt 22 * 3600) { return "$([math]::Round($delta / 3600)) hours ago" }
    if ($delta -lt 36 * 3600) { return 'yesterday' }
    if ($delta -lt 25 * 24 * 3600) { return "$([math]::Round($delta / (24 * 3600))) days ago" }
    "$([math]::Round($delta / (30 * 24 * 3600))) months ago"
}

# One line describing the state of the web account, and whether it is healthy (mirrors the Mac app).
function Get-SyncDescription($Account) {
    if (-not $Account -or -not $Account.connected) { return @{ text = 'Not connected'; healthy = $true } }
    $when = Format-RelativeTime $Account.last_sync
    switch ($Account.last_status) {
        'auth' { return @{ text = 'Token rejected. Add this PC again from Devices on the website.'; healthy = $false } }
        'offline' {
            $t = 'Offline, will retry.'
            if ($when) { $t += " Last synced $when." }
            return @{ text = $t; healthy = $false }
        }
        'ok' { return @{ text = 'Synced ' + $(if ($when) { $when } else { 'just now' }); healthy = $true } }
        default { return @{ text = 'Not synced yet'; healthy = $true } }
    }
}

function Get-ProfileTargets {
    if ($ProfilePaths) { return @($ProfilePaths | ForEach-Object { $_ -split ',' } | Where-Object { $_ }) }
    $docs = [Environment]::GetFolderPath('MyDocuments')
    $files = @(Join-Path $docs 'WindowsPowerShell\profile.ps1')
    if ((Get-Command pwsh -ErrorAction SilentlyContinue) -or (Test-Path (Join-Path $docs 'PowerShell'))) {
        $files += Join-Path $docs 'PowerShell\profile.ps1'
    }
    $files
}

function Test-ProfileHooked {
    foreach ($p in Get-ProfileTargets) {
        if ((Test-Path $p) -and (Select-String -LiteralPath $p -Pattern '# termtime' -Quiet)) { return $true }
    }
    $false
}

# Appends the hook line to every profile that doesn't have it yet (never rewrites the rest).
function Add-ProfileHook {
    $hookPath = (Join-Path $prefix 'shell\termtime.ps1') -replace "'", "''"
    $marker = '# termtime'
    foreach ($p in Get-ProfileTargets) {
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $p) | Out-Null
        $existing = if (Test-Path $p) { Get-Content -LiteralPath $p -Raw } else { $null }
        if ($existing -and ($existing -split "`r?`n" | Where-Object { $_.TrimEnd().EndsWith($marker) })) { continue }
        if ($existing -and -not (Test-Path "$p.termtime-backup")) { Copy-Item -LiteralPath $p "$p.termtime-backup" }
        $text = if ($existing) { $existing.TrimEnd() + "`n" } else { '' }
        $text += ". '$hookPath'  $marker`n"
        [IO.File]::WriteAllText($p, $text, (New-Object Text.UTF8Encoding($false)))
    }
}

# Removes only the lines Termtime added (those ending in the marker), from every profile.
function Remove-ProfileHook {
    $marker = '# termtime'
    foreach ($p in Get-ProfileTargets) {
        if (-not (Test-Path $p)) { continue }
        $keep = @(Get-Content -LiteralPath $p | Where-Object { -not $_.TrimEnd().EndsWith($marker) })
        [IO.File]::WriteAllText($p, $(if ($keep.Count) { ($keep -join "`n") + "`n" } else { '' }), (New-Object Text.UTF8Encoding($false)))
    }
}

function ConvertTo-TildePath([string]$Path) {
    if (-not $Path) { return $Path }
    $h = $HOME
    if ($Path -ieq $h) { return '~' }
    $sep = [IO.Path]::DirectorySeparatorChar
    if ($Path.ToLowerInvariant().StartsWith(($h + $sep).ToLowerInvariant())) { return '~' + $Path.Substring($h.Length) }
    $Path
}

# Runs `termtime <args>`, optionally piping text in on stdin (e.g. a token or JSON settings).
function Invoke-Cli {
    param([string[]]$CliArgs, [string]$StdIn)
    try {
        if ($null -ne $StdIn) { $out = $StdIn | & $cli @CliArgs 2>&1 } else { $out = & $cli @CliArgs 2>&1 }
        [ordered]@{ ok = ($LASTEXITCODE -eq 0); output = (($out | Out-String)).Trim(); code = $LASTEXITCODE }
    } catch {
        [ordered]@{ ok = $false; output = $_.Exception.Message; code = -1 }
    }
}

function Invoke-CliJson {
    param([string[]]$CliArgs, [string]$StdIn)
    $r = Invoke-Cli -CliArgs $CliArgs -StdIn $StdIn
    if (-not $r.ok -or -not $r.output) { return $null }
    try { $r.output | ConvertFrom-Json } catch { $null }
}

function Get-Account { Invoke-CliJson -CliArgs @('account') }
function Get-SiteProjects { Invoke-CliJson -CliArgs @('projects') }
function Get-Entries { @(Invoke-CliJson -CliArgs @('entries', '--from', '2020-01-01', '--json')) }
function Get-Config {
    Invoke-Cli -CliArgs @('config') | Out-Null   # creates a starter file the first time
    Invoke-CliJson -CliArgs @('config', '--json')
}

# Everything the dropdown panel shows, as one plain-data model (so it can be rendered or
# printed as JSON by -PreviewModel without needing a display).
function Get-PanelModel($Summary, $Account, [string]$Per, [bool]$HookInstalled) {
    $rows = switch ($Per) { 'week' { $Summary.week }; 'month' { $Summary.month }; default { $Summary.today } }
    $total = [double](Sum-Seconds $rows)
    $barRows = @()
    foreach ($r in @($rows | Select-Object -First 12)) {
        $pct = if ($total -gt 0) { [double]$r.seconds / $total } else { 0 }
        $barRows += [ordered]@{ name = $r.name; seconds = $r.seconds; text = (Format-Hm $r.seconds); pct = $pct }
    }
    $sync = Get-SyncDescription $Account
    [ordered]@{
        active         = [bool]($Summary -and $Summary.active)
        currentProject = $Summary.current_project
        currentFolder  = $(if ($Summary.current_folder) { ConvertTo-TildePath $Summary.current_folder } else { $null })
        todayText      = Format-Hm ([double](Sum-Seconds $Summary.today))
        hookInstalled  = $HookInstalled
        logExists      = [bool]$Summary.log_exists
        period         = $Per
        rows           = $barRows
        totalText      = Format-Hm $total
        hasRows        = ($barRows.Count -gt 0)
        connected      = [bool]($Account -and $Account.connected)
        syncText       = $sync.text
        syncHealthy    = $sync.healthy
    }
}

if ($PreviewModel) {
    $s = Get-Summary
    $model = Get-PanelModel -Summary $s -Account (Get-Account) -Per $Period -HookInstalled (Test-ProfileHooked)
    $model | ConvertTo-Json -Depth 6
    return
}

# --- tray prefs: the handful of app-level settings the Mac app keeps in UserDefaults -------------

$prefsPath = Join-Path $HOME '.termtime\tray-settings.json'

function Get-TrayPrefs {
    $defaults = [ordered]@{ menuBarStyle = 'total'; refreshSeconds = 30; autoSync = $true }
    if (-not (Test-Path $prefsPath)) { return $defaults }
    try {
        $saved = Get-Content -LiteralPath $prefsPath -Raw | ConvertFrom-Json
        foreach ($k in $defaults.Keys) { if ($null -ne $saved.$k) { $defaults[$k] = $saved.$k } }
    } catch { }
    $defaults
}

function Save-TrayPrefs($Prefs) {
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $prefsPath) | Out-Null
    $Prefs | ConvertTo-Json | Set-Content -LiteralPath $prefsPath -Encoding utf8
}

function Get-LaunchAtLoginPath { Join-Path ([Environment]::GetFolderPath('Startup')) 'Termtime.lnk' }
function Get-LaunchAtLogin { Test-Path (Get-LaunchAtLoginPath) }

function Set-LaunchAtLogin([bool]$On) {
    $path = Get-LaunchAtLoginPath
    if ($On) {
        $ps = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
        $tray = Join-Path $here 'Termtime-Tray.ps1'
        $lnk = (New-Object -ComObject WScript.Shell).CreateShortcut($path)
        $lnk.TargetPath = $ps
        $lnk.Arguments = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -STA -File `"$tray`""
        $lnk.WindowStyle = 7
        $lnk.Description = 'Termtime'
        $lnk.Save()
    } elseif (Test-Path $path) {
        Remove-Item $path -Force
    }
}

# --- WinForms ---------------------------------------------------------------------------------

Add-Type -AssemblyName System.Windows.Forms, System.Drawing, Microsoft.VisualBasic

# Without this, WinForms renders every control in the old unthemed (Windows 2000) style:
# PowerShell hosts have no application manifest that turns on visual styles by default.
[System.Windows.Forms.Application]::EnableVisualStyles()
[System.Windows.Forms.Application]::SetCompatibleTextRenderingDefault($false)

# A small palette, close to the Mac app's system colors, used throughout the panel and Settings.
$UIFont = New-Object System.Drawing.Font('Segoe UI', 9)
$UIFontMedium = New-Object System.Drawing.Font('Segoe UI Semibold', 9)
$UIFontTitle = New-Object System.Drawing.Font('Segoe UI Semibold', 20)
$UIFontSmall = New-Object System.Drawing.Font('Segoe UI', 8)
$TextColor = [System.Drawing.Color]::FromArgb(28, 28, 30)
$SubTextColor = [System.Drawing.Color]::FromArgb(134, 134, 139)
$BorderColor = [System.Drawing.Color]::FromArgb(226, 226, 230)
$SurfaceColor = [System.Drawing.Color]::FromArgb(244, 244, 247)
$TrackColor = [System.Drawing.Color]::FromArgb(230, 230, 234)
$AccentColor = [System.Drawing.Color]::FromArgb(10, 132, 255)
$SuccessColor = [System.Drawing.Color]::FromArgb(40, 190, 110)
$WarningColor = [System.Drawing.Color]::FromArgb(255, 149, 0)
$DangerColor = [System.Drawing.Color]::FromArgb(255, 59, 48)

$created = $false
$mutex = New-Object System.Threading.Mutex($true, 'Local\TermtimeTray', [ref]$created)
if (-not $created) { return }   # already running

function New-TrayIcon([bool]$Active) {
    $png = Join-Path $here 'icon.png'
    $bmp = New-Object System.Drawing.Bitmap 32, 32
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.InterpolationMode = 'HighQualityBicubic'
    if (Test-Path $png) {
        $src = [System.Drawing.Image]::FromFile($png)
        $g.DrawImage($src, 0, 0, 32, 32)
        $src.Dispose()
    } else {
        $g.Clear([System.Drawing.Color]::FromArgb(30, 34, 44))
    }
    if ($Active) {   # a green dot while time is being recorded
        $g.FillEllipse([System.Drawing.Brushes]::White, 17, 17, 14, 14)
        $g.FillEllipse((New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(52, 208, 138))), 19, 19, 10, 10)
    }
    $g.Dispose()
    [System.Drawing.Icon]::FromHandle($bmp.GetHicon())
}

$script:currentPeriod = 'today'
$script:lastSummary = $null
$script:lastAccount = $null
$script:lastError = $null
$script:syncing = $false
$script:lastAutoSync = [DateTime]::MinValue
$script:flyout = $null
$script:settingsForm = $null
$script:prefs = Get-TrayPrefs

function Show-InputPrompt([string]$Prompt, [string]$Title) {
    [Microsoft.VisualBasic.Interaction]::InputBox($Prompt, $Title, '')
}

# --- the dropdown panel ------------------------------------------------------------------------

$RowWidth = 300

function New-Label([string]$Text, [System.Drawing.Font]$Font, [System.Drawing.Color]$Color, [int]$Width = 0) {
    $l = New-Object System.Windows.Forms.Label
    $l.Text = $Text
    $l.AutoSize = ($Width -eq 0)
    if ($Width -gt 0) { $l.Width = $Width; $l.AutoEllipsis = $true }
    if ($Font) { $l.Font = $Font }
    $l.ForeColor = $Color
    $l.BackColor = [System.Drawing.Color]::Transparent
    $l
}

function Style-Button([System.Windows.Forms.Button]$Btn, [string]$Kind = 'ghost') {
    $Btn.FlatStyle = 'Flat'; $Btn.FlatAppearance.BorderSize = 0; $Btn.Cursor = 'Hand'
    $Btn.Font = $UIFontSmall; $Btn.Padding = '6,2,6,2'
    switch ($Kind) {
        'primary' {
            $Btn.BackColor = $AccentColor; $Btn.ForeColor = [System.Drawing.Color]::White
            $Btn.FlatAppearance.MouseOverBackColor = [System.Drawing.Color]::FromArgb(0, 110, 230)
            $Btn.FlatAppearance.MouseDownBackColor = [System.Drawing.Color]::FromArgb(0, 92, 200)
        }
        'danger' {
            $Btn.BackColor = [System.Drawing.Color]::White; $Btn.ForeColor = $DangerColor
            $Btn.FlatAppearance.MouseOverBackColor = $SurfaceColor
            $Btn.FlatAppearance.MouseDownBackColor = $TrackColor
        }
        default {
            $Btn.BackColor = [System.Drawing.Color]::White; $Btn.ForeColor = $TextColor
            $Btn.FlatAppearance.MouseOverBackColor = $SurfaceColor
            $Btn.FlatAppearance.MouseDownBackColor = $TrackColor
        }
    }
}

function New-RoundedPath([int]$X, [int]$Y, [int]$Width, [int]$Height, [int]$Radius) {
    $path = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = [Math]::Max(0, [Math]::Min($Radius * 2, [Math]::Min($Width, $Height)))
    if ($d -le 1) { [void]$path.AddRectangle((New-Object System.Drawing.Rectangle $X, $Y, $Width, $Height)); return $path }
    $arc = New-Object System.Drawing.Rectangle $X, $Y, $d, $d
    $path.AddArc($arc, 180, 90)
    $arc.X = $X + $Width - $d
    $path.AddArc($arc, 270, 90)
    $arc.Y = $Y + $Height - $d
    $path.AddArc($arc, 0, 90)
    $arc.X = $X
    $path.AddArc($arc, 90, 90)
    $path.CloseFigure()
    $path
}

function Add-BarRow([System.Windows.Forms.FlowLayoutPanel]$Container, $Row) {
    $panel = New-Object System.Windows.Forms.Panel
    $panel.Width = $RowWidth; $panel.Height = 34; $panel.Margin = '0,3,0,3'

    $name = New-Label $Row.name $UIFont $TextColor 210
    $name.Location = '0,0'
    $time = New-Label $Row.text $UIFont $SubTextColor
    $time.Location = (New-Object System.Drawing.Point (($RowWidth - 60), 0))
    $time.TextAlign = 'TopRight'; $time.Width = 60

    $bar = New-Object System.Windows.Forms.Panel
    $bar.Location = '0,22'; $bar.Size = (New-Object System.Drawing.Size $RowWidth, 6)
    $pct = [double]$Row.pct
    $bar.Add_Paint({
            param($paintSender, $paintArgs)
            $g = $paintArgs.Graphics
            $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
            $w = $paintSender.Width; $h = $paintSender.Height
            $track = New-RoundedPath 0 0 $w $h ($h / 2)
            $g.FillPath((New-Object System.Drawing.SolidBrush $TrackColor), $track)
            if ($pct -gt 0) {
                $fillWidth = [Math]::Max($h, [int]($w * $pct))
                $fill = New-RoundedPath 0 0 $fillWidth $h ($h / 2)
                $g.FillPath((New-Object System.Drawing.SolidBrush $AccentColor), $fill)
            }
        }.GetNewClosure())

    $panel.Controls.AddRange(@($name, $time, $bar))
    $Container.Controls.Add($panel)
}

function Get-FlyoutLocation([System.Drawing.Size]$Size) {
    $cursor = [System.Windows.Forms.Cursor]::Position
    $wa = [System.Windows.Forms.Screen]::FromPoint($cursor).WorkingArea
    $x = [Math]::Min($cursor.X, $wa.Right - $Size.Width)
    $x = [Math]::Max($x, $wa.Left)
    $y = $wa.Bottom - $Size.Height
    if ($cursor.Y -lt ($wa.Top + $wa.Height / 2)) { $y = $cursor.Y }   # taskbar at the top: drop down instead
    New-Object System.Drawing.Point $x, $y
}

function Close-Flyout {
    if ($script:flyout -and -not $script:flyout.IsDisposed) { $script:flyout.Close() }
    $script:flyout = $null
}

function Render-Flyout {
    $model = Get-PanelModel -Summary $script:lastSummary -Account $script:lastAccount -Per $script:currentPeriod -HookInstalled (Test-ProfileHooked)

    $form = New-Object System.Windows.Forms.Form
    $form.FormBorderStyle = 'None'
    $form.ShowInTaskbar = $false
    $form.StartPosition = 'Manual'
    $form.BackColor = [System.Drawing.Color]::White
    $form.Font = $UIFont
    $form.Padding = '16,14,16,14'

    $root = New-Object System.Windows.Forms.FlowLayoutPanel
    $root.FlowDirection = 'TopDown'; $root.WrapContents = $false; $root.AutoSize = $true
    $root.Width = $RowWidth
    $root.BackColor = [System.Drawing.Color]::Transparent

    # Header: status dot, "Working on X" / "Idle", folder, today's total.
    $header = New-Object System.Windows.Forms.Panel
    $header.Width = $RowWidth; $header.Height = 44
    $dot = New-Object System.Windows.Forms.Panel
    $dot.Size = '10,10'; $dot.Location = '0,6'
    $dot.BackColor = if ($model.active) { $SuccessColor } else { $BorderColor }
    $titleText = if ($model.active -and $model.currentProject) { "Working on $($model.currentProject)" } else { 'Idle' }
    $title = New-Label $titleText $UIFontMedium $TextColor
    $title.Location = '18,2'
    $folder = New-Label $(if ($model.currentFolder) { $model.currentFolder } else { '' }) $UIFontSmall $SubTextColor 180
    $folder.Location = '18,20'
    $total = New-Label $model.todayText $UIFontTitle $TextColor
    $total.TextAlign = 'TopRight'; $total.Width = 100; $total.Location = (New-Object System.Drawing.Point (($RowWidth - 100), -4))
    $header.Controls.AddRange(@($dot, $title, $folder, $total))
    $root.Controls.Add($header)

    if (-not $model.hookInstalled) {
        $banner = New-Object System.Windows.Forms.Panel
        $banner.Width = $RowWidth; $banner.Height = 40; $banner.BackColor = [System.Drawing.Color]::FromArgb(255, 249, 230)
        $bl = New-Label "Tracking isn't set up in PowerShell yet." $UIFontSmall $TextColor 190
        $bl.Location = '8,6'
        $setupLink = New-Object System.Windows.Forms.LinkLabel
        $setupLink.Text = 'Set up...'; $setupLink.Location = '8,21'; $setupLink.AutoSize = $true
        $setupLink.LinkColor = $AccentColor
        $setupLink.Add_Click({ Close-Flyout; Show-SettingsForm 'Tracking' })
        $banner.Controls.AddRange(@($bl, $setupLink))
        $root.Controls.Add($banner)
    } elseif (-not $model.logExists) {
        $note = New-Label 'Open a new PowerShell or cmd window to start tracking' $UIFontSmall $SubTextColor $RowWidth
        $root.Controls.Add($note)
    }

    # Today / This week / This month toggle.
    $picker = New-Object System.Windows.Forms.FlowLayoutPanel
    $picker.FlowDirection = 'LeftToRight'; $picker.AutoSize = $true; $picker.Margin = '0,10,0,6'
    foreach ($opt in @(@{ tag = 'today'; label = 'Today' }, @{ tag = 'week'; label = 'This week' }, @{ tag = 'month'; label = 'This month' })) {
        $btn = New-Object System.Windows.Forms.Button
        $btn.Text = $opt.label; $btn.Tag = $opt.tag; $btn.Width = 96; $btn.Height = 28
        $btn.Font = $UIFontSmall
        $btn.FlatStyle = 'Flat'; $btn.FlatAppearance.BorderSize = 0; $btn.Cursor = 'Hand'
        if ($opt.tag -eq $model.period) {
            $btn.BackColor = $AccentColor; $btn.ForeColor = [System.Drawing.Color]::White
            $btn.FlatAppearance.MouseOverBackColor = $AccentColor
            $btn.FlatAppearance.MouseDownBackColor = $AccentColor
        } else {
            $btn.BackColor = $SurfaceColor; $btn.ForeColor = $TextColor
            $btn.FlatAppearance.MouseOverBackColor = $TrackColor
            $btn.FlatAppearance.MouseDownBackColor = $BorderColor
        }
        $btn.Add_Click({ $script:currentPeriod = $this.Tag; Render-Flyout })
        $picker.Controls.Add($btn)
    }
    $root.Controls.Add($picker)

    # Project bars for the selected period.
    $rowsPanel = New-Object System.Windows.Forms.FlowLayoutPanel
    $rowsPanel.FlowDirection = 'TopDown'; $rowsPanel.WrapContents = $false; $rowsPanel.AutoSize = $true
    $rowsPanel.Width = $RowWidth
    if (-not $model.hasRows) {
        $rowsPanel.Controls.Add((New-Label 'No activity recorded yet.' $null ($SubTextColor)))
    } else {
        foreach ($row in $model.rows) { Add-BarRow $rowsPanel $row }
        $totalRow = New-Object System.Windows.Forms.Panel
        $totalRow.Width = $RowWidth; $totalRow.Height = 22
        $tl = New-Label 'Total' $UIFontMedium ($TextColor)
        $tl.Location = '0,0'
        $tv = New-Label $model.totalText $UIFontMedium ($TextColor)
        $tv.TextAlign = 'TopRight'; $tv.Width = 60; $tv.Location = (New-Object System.Drawing.Point (($RowWidth - 60), 0))
        $totalRow.Controls.AddRange(@($tl, $tv))
        $rowsPanel.Controls.Add($totalRow)
    }
    $root.Controls.Add($rowsPanel)

    if ($script:lastError) {
        $err = New-Label $script:lastError $UIFontSmall ($DangerColor) $RowWidth
        $root.Controls.Add($err)
    }

    if ($model.connected) {
        $syncRow = New-Object System.Windows.Forms.Panel
        $syncRow.Width = $RowWidth; $syncRow.Height = 24
        $st = New-Label $(if ($script:syncing) { 'Syncing...' } else { $model.syncText }) $UIFontSmall $(if ($model.syncHealthy) { $SubTextColor } else { $WarningColor }) 220
        $st.Location = '0,4'
        $syncBtn = New-Object System.Windows.Forms.LinkLabel
        $syncBtn.Text = 'Sync now'; $syncBtn.Width = 70; $syncBtn.TextAlign = 'TopRight'
        $syncBtn.Location = (New-Object System.Drawing.Point (($RowWidth - 70), 4))
        $syncBtn.Enabled = -not $script:syncing
        $syncBtn.Add_Click({ Invoke-SyncNow; Render-Flyout })
        $syncRow.Controls.AddRange(@($st, $syncBtn))
        $root.Controls.Add($syncRow)
    }

    $divider = New-Object System.Windows.Forms.Panel
    $divider.Width = $RowWidth; $divider.Height = 1; $divider.BackColor = $BorderColor
    $divider.Margin = '0,8,0,8'
    $root.Controls.Add($divider)

    $footer = New-Object System.Windows.Forms.FlowLayoutPanel
    $footer.FlowDirection = 'LeftToRight'; $footer.AutoSize = $true
    $exportBtn = New-Object System.Windows.Forms.Button
    $exportBtn.Text = 'Export CSV'; $exportBtn.AutoSize = $true
    Style-Button $exportBtn
    $exportMenu = New-Object System.Windows.Forms.ContextMenuStrip
    foreach ($range in @(
            @{ label = 'This week'; flag = '--week'; stem = 'this-week' },
            @{ label = 'Last week'; flag = '--last-week'; stem = 'last-week' },
            @{ label = 'This month'; flag = '--month'; stem = 'this-month' },
            @{ label = 'Last month'; flag = '--last-month'; stem = 'last-month' })) {
        $item = $exportMenu.Items.Add($range.label)
        $item.Tag = $range
        $item.Add_Click({ Export-Timesheet $this.Tag })
    }
    $exportBtn.Add_Click({ $exportMenu.Show($exportBtn, (New-Object System.Drawing.Point(0, $exportBtn.Height))) }.GetNewClosure())
    $refreshBtn = New-Object System.Windows.Forms.Button
    $refreshBtn.Text = 'Refresh'; $refreshBtn.AutoSize = $true
    Style-Button $refreshBtn
    $refreshBtn.Add_Click({ Show-Flyout })
    $settingsBtn = New-Object System.Windows.Forms.Button
    $settingsBtn.Text = 'Settings'; $settingsBtn.AutoSize = $true
    Style-Button $settingsBtn
    $settingsBtn.Add_Click({ Close-Flyout; Show-SettingsForm })
    $quitBtn = New-Object System.Windows.Forms.Button
    $quitBtn.Text = 'Quit'; $quitBtn.AutoSize = $true
    Style-Button $quitBtn 'danger'
    $quitBtn.Add_Click({ $ni.Visible = $false; $ni.Dispose(); [System.Windows.Forms.Application]::Exit() })
    $footer.Controls.AddRange(@($exportBtn, $refreshBtn, $settingsBtn, $quitBtn))
    $root.Controls.Add($footer)

    $form.Controls.Add($root)
    $form.Add_Shown({
            $form.Size = (New-Object System.Drawing.Size ($root.Width + 32), ($root.Height + 28))
            $form.Region = [System.Drawing.Region]::new((New-RoundedPath 0 0 $form.Width $form.Height 10))
        }.GetNewClosure())
    $form.Add_Paint({
            param($paintSender, $paintArgs)
            $pen = New-Object System.Drawing.Pen $BorderColor
            $paintArgs.Graphics.DrawPath($pen, (New-RoundedPath 0 0 ($form.Width - 1) ($form.Height - 1) 10))
        }.GetNewClosure())
    $form.Add_Deactivate({ Close-Flyout })

    Close-Flyout
    $script:flyout = $form
    $form.Size = (New-Object System.Drawing.Size ($RowWidth + 32), 400)
    $form.Location = Get-FlyoutLocation $form.Size
    $form.Show()
    $form.Activate()
}

function Show-Flyout {
    $script:lastSummary = Get-Summary
    $script:lastAccount = Get-Account
    Render-Flyout
}

function Invoke-SyncNow {
    if ($script:syncing -or -not ($script:lastAccount -and $script:lastAccount.connected)) { return }
    $script:syncing = $true
    $r = Invoke-Cli -CliArgs @('sync')
    $script:lastError = if (-not $r.ok) { $r.output } else { $null }
    $script:lastAccount = Get-Account
    $script:syncing = $false
}

function Export-Timesheet($Range) {
    $dialog = New-Object System.Windows.Forms.SaveFileDialog
    $dialog.Filter = 'CSV files (*.csv)|*.csv'
    $dialog.FileName = "timesheet-$($Range.stem)-$(Get-Date -Format yyyy-MM-dd).csv"
    $dialog.InitialDirectory = [Environment]::GetFolderPath('Desktop')
    if ($dialog.ShowDialog() -ne [System.Windows.Forms.DialogResult]::OK) { return }
    $r = Invoke-Cli -CliArgs @('csv', $Range.flag, '-o', $dialog.FileName)
    if ($r.ok) { Start-Process explorer.exe -ArgumentList "/select,`"$($dialog.FileName)`"" }
    else { [System.Windows.Forms.MessageBox]::Show($r.output, 'Termtime') }
}

# --- settings window ----------------------------------------------------------------------------

function Build-GeneralTab($Draft) {
    $tab = New-Object System.Windows.Forms.TabPage 'General'
    $script:gy = 10

    $idleLbl = New-Label 'Idle after (minutes):' $null ($TextColor)
    $idleLbl.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $idleNum = New-Object System.Windows.Forms.NumericUpDown
    $idleNum.Minimum = 1; $idleNum.Maximum = 60; $idleNum.Value = [Math]::Max(1, [Math]::Min(60, [int]$Draft.idle_minutes))
    $idleNum.Location = (New-Object System.Drawing.Point 220, ($script:gy - 2)); $idleNum.Width = 70
    $idleNum.Add_ValueChanged({ $Draft.idle_minutes = [double]$idleNum.Value }.GetNewClosure())
    $tab.Controls.AddRange(@($idleLbl, $idleNum)); $script:gy += 34

    $longLbl = New-Label 'Count running commands for up to (minutes, 0 = off):' $null ($TextColor)
    $longLbl.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $longNum = New-Object System.Windows.Forms.NumericUpDown
    $longNum.Minimum = 0; $longNum.Maximum = 480; $longNum.Increment = 5
    $longNum.Value = [Math]::Max(0, [Math]::Min(480, [int]$Draft.long_command_minutes))
    $longNum.Location = (New-Object System.Drawing.Point 10, ($script:gy + 18)); $longNum.Width = 70
    $longNum.Add_ValueChanged({ $Draft.long_command_minutes = [double]$longNum.Value }.GetNewClosure())
    $tab.Controls.AddRange(@($longLbl, $longNum)); $script:gy += 50

    $roundLbl = New-Label 'Round each day''s total up to:' $null ($TextColor)
    $roundLbl.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $roundCombo = New-Object System.Windows.Forms.ComboBox
    $roundCombo.DropDownStyle = 'DropDownList'
    $roundOptions = @(0, 6, 10, 15, 30, 60)
    foreach ($o in $roundOptions) { [void]$roundCombo.Items.Add($(if ($o -eq 0) { 'No rounding' } else { "$o min" })) }
    $roundCombo.SelectedIndex = [Math]::Max(0, $roundOptions.IndexOf([int]$Draft.round_minutes))
    $roundCombo.Location = (New-Object System.Drawing.Point 220, ($script:gy - 2)); $roundCombo.Width = 110
    $roundCombo.Add_SelectedIndexChanged({ $Draft.round_minutes = $roundOptions[$roundCombo.SelectedIndex] }.GetNewClosure())
    $tab.Controls.AddRange(@($roundLbl, $roundCombo)); $script:gy += 34

    $hideChk = New-Object System.Windows.Forms.CheckBox
    $hideChk.Text = 'Leave unassigned time out of totals'; $hideChk.AutoSize = $true
    $hideChk.Checked = [bool]$Draft.hide_unassigned
    $hideChk.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $hideChk.Add_CheckedChanged({ $Draft.hide_unassigned = $hideChk.Checked }.GetNewClosure())
    $tab.Controls.Add($hideChk); $script:gy += 40

    $tipLbl = New-Label 'Tray tooltip shows:' $null ($TextColor)
    $tipLbl.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $tipCombo = New-Object System.Windows.Forms.ComboBox
    $tipCombo.DropDownStyle = 'DropDownList'
    $tipOptions = @('total', 'projectAndTotal', 'iconOnly')
    [void]$tipCombo.Items.AddRange(@("Today's total", 'Project and today''s total', 'Icon only'))
    $tipCombo.SelectedIndex = [Math]::Max(0, $tipOptions.IndexOf($script:prefs.menuBarStyle))
    $tipCombo.Location = (New-Object System.Drawing.Point 220, ($script:gy - 2)); $tipCombo.Width = 170
    $tipCombo.Add_SelectedIndexChanged({
            $script:prefs.menuBarStyle = $tipOptions[$tipCombo.SelectedIndex]
            Save-TrayPrefs $script:prefs
        }.GetNewClosure())
    $tab.Controls.AddRange(@($tipLbl, $tipCombo)); $script:gy += 34

    $refreshLbl = New-Label 'Refresh every:' $null ($TextColor)
    $refreshLbl.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $refreshCombo = New-Object System.Windows.Forms.ComboBox
    $refreshCombo.DropDownStyle = 'DropDownList'
    $refreshOptions = @(30, 60, 300)
    [void]$refreshCombo.Items.AddRange(@('30 seconds', '1 minute', '5 minutes'))
    $refreshCombo.SelectedIndex = [Math]::Max(0, $refreshOptions.IndexOf([int]$script:prefs.refreshSeconds))
    $refreshCombo.Location = (New-Object System.Drawing.Point 220, ($script:gy - 2)); $refreshCombo.Width = 170
    $refreshCombo.Add_SelectedIndexChanged({
            $script:prefs.refreshSeconds = $refreshOptions[$refreshCombo.SelectedIndex]
            Save-TrayPrefs $script:prefs
            $timer.Interval = [Math]::Max(10, $script:prefs.refreshSeconds) * 1000
        }.GetNewClosure())
    $tab.Controls.AddRange(@($refreshLbl, $refreshCombo)); $script:gy += 34

    $loginChk = New-Object System.Windows.Forms.CheckBox
    $loginChk.Text = 'Start Termtime when I sign in'; $loginChk.AutoSize = $true
    $loginChk.Checked = Get-LaunchAtLogin
    $loginChk.Location = (New-Object System.Drawing.Point 10, $script:gy)
    $loginChk.Add_CheckedChanged({ Set-LaunchAtLogin $loginChk.Checked }.GetNewClosure())
    $tab.Controls.Add($loginChk)

    $tab
}

function Build-ProjectsTab($Draft) {
    $tab = New-Object System.Windows.Forms.TabPage 'Projects'

    $listLbl = New-Label 'Named projects (folder => project name):' $null ($TextColor)
    $listLbl.Location = '10,10'
    $list = New-Object System.Windows.Forms.ListBox
    $list.Location = '10,30'; $list.Size = '500,110'
    # A scriptblock, not a function: GetNewClosure() below only captures variables, not nested
    # functions, so handlers that need to call this after Build-ProjectsTab returns use "& $RefreshProjectList".
    $RefreshProjectList = {
        $list.Items.Clear()
        foreach ($p in $Draft.projects) { [void]$list.Items.Add("$($p.folder)  =>  $($p.name)") }
    }.GetNewClosure()
    & $RefreshProjectList

    $folderLbl = New-Label 'Folder:' $null ($TextColor); $folderLbl.Location = '10,148'
    $folderBox = New-Object System.Windows.Forms.TextBox
    $folderBox.Location = '70,145'; $folderBox.Width = 300
    $browseBtn = New-Object System.Windows.Forms.Button
    $browseBtn.Text = 'Browse...'; $browseBtn.Location = '380,144'; $browseBtn.AutoSize = $true
    Style-Button $browseBtn
    $nameLbl = New-Label 'Project name:' $null ($TextColor); $nameLbl.Location = '10,178'
    $nameBox = New-Object System.Windows.Forms.TextBox
    $nameBox.Location = '100,175'; $nameBox.Width = 180
    $browseBtn.Add_Click({
            $fbd = New-Object System.Windows.Forms.FolderBrowserDialog
            if ($fbd.ShowDialog() -eq [System.Windows.Forms.DialogResult]::OK) {
                $folderBox.Text = ConvertTo-TildePath $fbd.SelectedPath
                $nameBox.Text = Split-Path -Leaf $fbd.SelectedPath
            }
        }.GetNewClosure())

    $addBtn = New-Object System.Windows.Forms.Button
    $addBtn.Text = 'Add / Update'; $addBtn.Location = '10,205'; $addBtn.AutoSize = $true
    Style-Button $addBtn 'primary'
    $addBtn.Add_Click({
            $folder = $folderBox.Text.Trim(); $name = $nameBox.Text.Trim()
            if (-not $folder -or -not $name) { return }
            $existing = $Draft.projects | Where-Object { $_.folder -eq $folder }
            if ($existing) { $existing.name = $name }
            else { $Draft.projects += [ordered]@{ folder = $folder; name = $name } }
            & $RefreshProjectList
        }.GetNewClosure())
    $removeBtn = New-Object System.Windows.Forms.Button
    $removeBtn.Text = 'Remove selected'; $removeBtn.Location = '120,205'; $removeBtn.AutoSize = $true
    Style-Button $removeBtn
    $removeBtn.Add_Click({
            if ($list.SelectedIndex -lt 0) { return }
            $Draft.projects = @($Draft.projects | Where-Object { $_ -ne $Draft.projects[$list.SelectedIndex] })
            & $RefreshProjectList
        }.GetNewClosure())
    $list.Add_SelectedIndexChanged({
            if ($list.SelectedIndex -lt 0) { return }
            $p = $Draft.projects[$list.SelectedIndex]
            $folderBox.Text = $p.folder; $nameBox.Text = $p.name
        }.GetNewClosure())

    $autoLbl = New-Label 'Folders that aren''t named above:' $null ($TextColor)
    $autoLbl.Location = '10,240'
    $autoCombo = New-Object System.Windows.Forms.ComboBox
    $autoCombo.DropDownStyle = 'DropDownList'
    [void]$autoCombo.Items.AddRange(@('Name after their git repository, else their top folder', 'Name after their top folder under a root below', 'Leave unassigned'))
    $autoMap = @('git', 'roots', 'none')
    $autoCombo.SelectedIndex = [Math]::Max(0, $autoMap.IndexOf($Draft.auto_project))
    $autoCombo.Location = '10,260'; $autoCombo.Width = 480
    $autoCombo.Add_SelectedIndexChanged({ $Draft.auto_project = $autoMap[$autoCombo.SelectedIndex] }.GetNewClosure())

    $rootsLbl = New-Label 'Root folders:' $null ($TextColor); $rootsLbl.Location = '10,295'
    $rootsList = New-Object System.Windows.Forms.ListBox
    $rootsList.Location = '10,315'; $rootsList.Size = '300,60'
    foreach ($r in $Draft.roots) { [void]$rootsList.Items.Add($r) }
    $addRootBtn = New-Object System.Windows.Forms.Button
    $addRootBtn.Text = 'Add root...'; $addRootBtn.Location = '320,315'; $addRootBtn.AutoSize = $true
    Style-Button $addRootBtn
    $addRootBtn.Add_Click({
            $fbd = New-Object System.Windows.Forms.FolderBrowserDialog
            if ($fbd.ShowDialog() -eq [System.Windows.Forms.DialogResult]::OK) {
                $p = ConvertTo-TildePath $fbd.SelectedPath
                if ($Draft.roots -notcontains $p) { $Draft.roots += $p; [void]$rootsList.Items.Add($p) }
            }
        }.GetNewClosure())
    $removeRootBtn = New-Object System.Windows.Forms.Button
    $removeRootBtn.Text = 'Remove selected'; $removeRootBtn.Location = '320,345'; $removeRootBtn.AutoSize = $true
    Style-Button $removeRootBtn
    $removeRootBtn.Add_Click({
            if ($rootsList.SelectedIndex -lt 0) { return }
            $removed = $rootsList.SelectedItem
            $Draft.roots = @($Draft.roots | Where-Object { $_ -ne $removed })
            $rootsList.Items.Remove($removed)
        }.GetNewClosure())

    $tab.Controls.AddRange(@($listLbl, $list, $folderLbl, $folderBox, $browseBtn, $nameLbl, $nameBox, $addBtn, $removeBtn,
            $autoLbl, $autoCombo, $rootsLbl, $rootsList, $addRootBtn, $removeRootBtn))
    $tab
}

function Build-EntriesTab {
    $tab = New-Object System.Windows.Forms.TabPage 'Entries'

    $typeLbl = New-Label 'Type:' $null ($TextColor); $typeLbl.Location = '10,10'
    $addRadio = New-Object System.Windows.Forms.RadioButton
    $addRadio.Text = 'Add time'; $addRadio.Checked = $true; $addRadio.Location = '60,8'; $addRadio.AutoSize = $true
    $adjustRadio = New-Object System.Windows.Forms.RadioButton
    $adjustRadio.Text = 'Adjust (+/-)'; $adjustRadio.Location = '160,8'; $adjustRadio.AutoSize = $true

    $projLbl = New-Label 'Project:' $null ($TextColor); $projLbl.Location = '10,38'
    $projBox = New-Object System.Windows.Forms.TextBox
    $projBox.Location = '60,35'; $projBox.Width = 160

    $dateLbl = New-Label 'Day:' $null ($TextColor); $dateLbl.Location = '230,38'
    $datePicker = New-Object System.Windows.Forms.DateTimePicker
    $datePicker.Format = 'Short'; $datePicker.MaxDate = (Get-Date)
    $datePicker.Location = '270,35'; $datePicker.Width = 110

    $durLbl = New-Label 'Time (e.g. 1h30m, or -45m to adjust):' $null ($TextColor); $durLbl.Location = '10,68'
    $durBox = New-Object System.Windows.Forms.TextBox
    $durBox.Location = '230,65'; $durBox.Width = 100

    $noteLbl = New-Label 'Note (required):' $null ($TextColor); $noteLbl.Location = '10,98'
    $noteBox = New-Object System.Windows.Forms.TextBox
    $noteBox.Location = '120,95'; $noteBox.Width = 260

    $saveBtn = New-Object System.Windows.Forms.Button
    $saveBtn.Text = 'Save'; $saveBtn.Location = '10,125'; $saveBtn.AutoSize = $true
    Style-Button $saveBtn 'primary'
    $statusLbl = New-Label '' $UIFontSmall $DangerColor 420
    $statusLbl.Location = '90,128'

    $history = New-Object System.Windows.Forms.ListBox
    $history.Location = '10,160'; $history.Size = '500,160'
    $script:entryRows = @()

    # A scriptblock, not a function: GetNewClosure() below only captures variables, not nested
    # functions, so handlers that need to call this after Build-EntriesTab returns use "& $RefreshEntries".
    $RefreshEntries = {
        $script:entryRows = @(Get-Entries)
        $history.Items.Clear()
        foreach ($e in $script:entryRows) {
            $sign = if ($e.minutes -lt 0) { '-' } else { '+' }
            $mins = [Math]::Abs([int]$e.minutes)
            $timeText = '{0}{1}:{2:D2}' -f $sign, [Math]::Floor($mins / 60), ($mins % 60)
            $undone = if ($e.reversed) { ' (undone)' } else { '' }
            [void]$history.Items.Add("$($e.work_date)  $($e.project)  $timeText  $($e.kind)  $($e.status)  $($e.note)$undone")
        }
    }.GetNewClosure()
    & $RefreshEntries

    $undoBtn = New-Object System.Windows.Forms.Button
    $undoBtn.Text = 'Undo selected'; $undoBtn.Location = '10,325'; $undoBtn.AutoSize = $true
    Style-Button $undoBtn
    $undoBtn.Add_Click({
            if ($history.SelectedIndex -lt 0) { return }
            $e = $script:entryRows[$history.SelectedIndex]
            if ($e.kind -eq 'reversal' -or $e.reversed -or ("$($e.status)".StartsWith('rejected'))) { return }
            $note = Show-InputPrompt 'Why are you undoing this entry? (required)' 'Undo entry'
            if (-not $note) { return }
            $r = Invoke-Cli -CliArgs @('entries', '--undo', $e.short_id, '--note', $note)
            if (-not $r.ok) { [System.Windows.Forms.MessageBox]::Show($r.output, 'Termtime') }
            & $RefreshEntries
        }.GetNewClosure())

    $saveBtn.Add_Click({
            $project = $projBox.Text.Trim(); $dur = $durBox.Text.Trim(); $note = $noteBox.Text.Trim()
            if (-not $project -or -not $dur -or -not $note) { $statusLbl.Text = 'Project, time and note are all required.'; return }
            $cmd = if ($adjustRadio.Checked) { 'adjust' } else { 'add' }
            $r = Invoke-Cli -CliArgs @($cmd, $project, $dur, '--note', $note, '--date', $datePicker.Value.ToString('yyyy-MM-dd'))
            if ($r.ok) { $statusLbl.Text = ''; $durBox.Text = ''; $noteBox.Text = ''; & $RefreshEntries }
            else { $statusLbl.Text = $r.output }
        }.GetNewClosure())

    $tab.Controls.AddRange(@($typeLbl, $addRadio, $adjustRadio, $projLbl, $projBox, $dateLbl, $datePicker,
            $durLbl, $durBox, $noteLbl, $noteBox, $saveBtn, $statusLbl, $history, $undoBtn))
    $tab
}

function Build-AccountTab {
    $tab = New-Object System.Windows.Forms.TabPage 'Web account'
    $account = Get-Account

    if ($account -and $account.connected) {
        $serverLbl = New-Label "Server: $($account.server)" $null ($TextColor); $serverLbl.Location = '10,10'
        $sync = Get-SyncDescription $account
        $statusLbl = New-Label $sync.text $null $(if ($sync.healthy) { $SuccessColor } else { $WarningColor }) 460
        $statusLbl.Location = '10,34'
        $autoChk = New-Object System.Windows.Forms.CheckBox
        $autoChk.Text = 'Sync automatically (about every 5 minutes)'; $autoChk.AutoSize = $true
        $autoChk.Checked = [bool]$script:prefs.autoSync; $autoChk.Location = '10,58'
        $autoChk.Add_CheckedChanged({ $script:prefs.autoSync = $autoChk.Checked; Save-TrayPrefs $script:prefs }.GetNewClosure())
        $syncBtn = New-Object System.Windows.Forms.Button
        $syncBtn.Text = 'Sync now'; $syncBtn.Location = '10,88'; $syncBtn.AutoSize = $true
        Style-Button $syncBtn 'primary'
        $syncBtn.Add_Click({ Invoke-SyncNow; $statusLbl.Text = (Get-SyncDescription (Get-Account)).text }.GetNewClosure())
        $disconnectBtn = New-Object System.Windows.Forms.Button
        $disconnectBtn.Text = 'Disconnect'; $disconnectBtn.Location = '115,88'; $disconnectBtn.AutoSize = $true
        Style-Button $disconnectBtn 'danger'
        $disconnectBtn.Add_Click({
                Invoke-Cli -CliArgs @('logout') | Out-Null
                Close-SettingsAndReopen
            }.GetNewClosure())
        $tab.Controls.AddRange(@($serverLbl, $statusLbl, $autoChk, $syncBtn, $disconnectBtn))
    } else {
        $serverLbl = New-Label 'Server:' $null ($TextColor); $serverLbl.Location = '10,10'
        $serverBox = New-Object System.Windows.Forms.TextBox
        $serverBox.Text = 'https://termtime.itdesk.io'; $serverBox.Location = '70,7'; $serverBox.Width = 300
        $tokenLbl = New-Label 'Device token:' $null ($TextColor); $tokenLbl.Location = '10,38'
        $tokenBox = New-Object System.Windows.Forms.TextBox
        $tokenBox.Location = '100,35'; $tokenBox.Width = 270; $tokenBox.UseSystemPasswordChar = $true
        $statusLbl = New-Label '' $UIFontSmall $DangerColor 460
        $statusLbl.Location = '10,92'
        $connectBtn = New-Object System.Windows.Forms.Button
        $connectBtn.Text = 'Connect'; $connectBtn.Location = '10,65'; $connectBtn.AutoSize = $true
        Style-Button $connectBtn 'primary'
        $connectBtn.Add_Click({
                $token = $tokenBox.Text.Trim()
                if (-not $token) { return }
                $r = Invoke-Cli -CliArgs @('login', '--server', $serverBox.Text.Trim(), '--token-stdin') -StdIn $token
                if ($r.ok) { Close-SettingsAndReopen } else { $statusLbl.Text = $r.output }
            }.GetNewClosure())
        $hintLbl = New-Label 'On the website open Devices, choose Add device, and paste the token it shows (only shown once).' $null ($SubTextColor) 460
        $hintLbl.Location = '10,120'
        $tab.Controls.AddRange(@($serverLbl, $serverBox, $tokenLbl, $tokenBox, $connectBtn, $statusLbl, $hintLbl))
    }

    $sharedLbl = New-Label 'Only the start, end and project of each stretch of active time, plus your idle and rounding settings, and any manual time or adjustments you add (with their notes), are uploaded. Folder paths, commands and window titles never leave this PC.' $null ($SubTextColor) 460
    $sharedLbl.Location = '10,160'
    $tab.Controls.Add($sharedLbl)
    $tab
}

function Build-TrackingTab {
    $tab = New-Object System.Windows.Forms.TabPage 'Tracking'
    $hooked = Test-ProfileHooked

    $hookLbl = New-Label $(if ($hooked) { 'PowerShell profile is hooked. New windows are tracked.' } else { 'Not hooked. PowerShell sessions are not being tracked.' }) $null $(if ($hooked) { $SuccessColor } else { $WarningColor }) 460
    $hookLbl.Location = '10,10'
    $hookBtn = New-Object System.Windows.Forms.Button
    $hookBtn.Text = if ($hooked) { 'Remove from profile' } else { 'Add to profile' }
    $hookBtn.Location = '10,34'; $hookBtn.AutoSize = $true
    Style-Button $hookBtn
    $hookBtn.Add_Click({
            if (Test-ProfileHooked) { Remove-ProfileHook } else { Add-ProfileHook }
            Close-SettingsAndReopen 'Tracking'
        }.GetNewClosure())

    $clinkOk = [bool](Get-Command clink -ErrorAction SilentlyContinue)
    $clinkLbl = New-Label $(if ($clinkOk) { 'Command Prompt (Clink) is installed.' } else { "Command Prompt isn't tracked. Install Clink: winget install chrisant996.Clink" }) $null $(if ($clinkOk) { $SuccessColor } else { $WarningColor }) 460
    $clinkLbl.Location = '10,70'

    $summary = Get-Summary
    $logLbl = New-Label "Activity log: $(ConvertTo-TildePath $(if ($summary) { $summary.log_path } else { '~\.termtime\activity.log' }))" $null ($TextColor) 460
    $logLbl.Location = '10,104'
    $cfgLbl = New-Label "Settings: $(ConvertTo-TildePath $(if ($summary) { $summary.config_path } else { '~\.termtime\config.ini' }))" $null ($TextColor) 460
    $cfgLbl.Location = '10,124'
    $openBtn = New-Object System.Windows.Forms.Button
    $openBtn.Text = 'Open data folder'; $openBtn.Location = '10,150'; $openBtn.AutoSize = $true
    Style-Button $openBtn
    $openBtn.Add_Click({ Start-Process explorer.exe (Join-Path $HOME '.termtime') })
    $editBtn = New-Object System.Windows.Forms.Button
    $editBtn.Text = 'Edit settings file'; $editBtn.Location = '140,150'; $editBtn.AutoSize = $true
    Style-Button $editBtn
    $editBtn.Add_Click({ Start-Process notepad.exe (Join-Path $HOME '.termtime\config.ini') })

    $pyPath = Join-Path $prefix 'python\python.exe'
    $pyText = if (Test-Path $pyPath) { $pyPath } elseif (Get-Command py -ErrorAction SilentlyContinue) { 'py -3 (on PATH)' } elseif (Get-Command python -ErrorAction SilentlyContinue) { (Get-Command python).Source } else { 'not found' }
    $pyLbl = New-Label "Python: $pyText" $null ($TextColor) 460
    $pyLbl.Location = '10,184'

    $tab.Controls.AddRange(@($hookLbl, $hookBtn, $clinkLbl, $logLbl, $cfgLbl, $openBtn, $editBtn, $pyLbl))
    $tab
}

function Close-SettingsAndReopen([string]$SelectTab) {
    if ($script:settingsForm -and -not $script:settingsForm.IsDisposed) { $script:settingsForm.Close() }
    $script:settingsForm = $null
    Show-SettingsForm $SelectTab
}

function Show-SettingsForm([string]$SelectTab) {
    if ($script:settingsForm -and -not $script:settingsForm.IsDisposed) { $script:settingsForm.Activate(); return }

    $draft = Get-Config
    if (-not $draft) { $draft = [ordered]@{ idle_minutes = 5; long_command_minutes = 0; auto_project = 'git'; roots = @('~/Development'); round_minutes = 0; hide_unassigned = $false; projects = @() } }
    $draft.projects = @($draft.projects)
    $draft.roots = @($draft.roots)
    $baseline = $draft | ConvertTo-Json -Depth 6

    $form = New-Object System.Windows.Forms.Form
    $form.Text = 'Termtime Settings'
    $form.Size = '580,480'
    $form.FormBorderStyle = 'FixedDialog'; $form.MaximizeBox = $false; $form.MinimizeBox = $false
    $form.StartPosition = 'CenterScreen'
    $form.Font = $UIFont
    $form.BackColor = [System.Drawing.Color]::White

    $tabs = New-Object System.Windows.Forms.TabControl
    $tabs.Dock = 'Top'; $tabs.Height = 410
    $generalTab = Build-GeneralTab $draft
    $projectsTab = Build-ProjectsTab $draft
    $tabs.TabPages.AddRange(@($generalTab, $projectsTab, (Build-EntriesTab), (Build-AccountTab), (Build-TrackingTab)))
    foreach ($p in $tabs.TabPages) { $p.BackColor = [System.Drawing.Color]::White; $p.Padding = '4,4,4,4' }
    if ($SelectTab) {
        $match = $tabs.TabPages | Where-Object { $_.Text -eq $SelectTab }
        if ($match) { $tabs.SelectedTab = $match }
    }

    $bottom = New-Object System.Windows.Forms.Panel
    $bottom.Dock = 'Bottom'; $bottom.Height = 54; $bottom.BackColor = $SurfaceColor
    $errLbl = New-Label '' $UIFontSmall $DangerColor 330
    $errLbl.Location = '14,19'
    $revertBtn = New-Object System.Windows.Forms.Button
    $revertBtn.Text = 'Revert'; $revertBtn.Location = '356,13'; $revertBtn.Size = '90,28'
    Style-Button $revertBtn
    $revertBtn.Add_Click({ Close-SettingsAndReopen }.GetNewClosure())
    $saveBtn = New-Object System.Windows.Forms.Button
    $saveBtn.Text = 'Save'; $saveBtn.Location = '456,13'; $saveBtn.Size = '90,28'
    Style-Button $saveBtn 'primary'
    $saveBtn.Add_Click({
            $json = $draft | ConvertTo-Json -Depth 6
            $r = Invoke-Cli -CliArgs @('config', '--set-json') -StdIn $json
            if ($r.ok) { Close-SettingsAndReopen } else { $errLbl.Text = $r.output }
        }.GetNewClosure())
    $bottom.Controls.AddRange(@($errLbl, $revertBtn, $saveBtn))

    $form.Controls.AddRange(@($tabs, $bottom))
    $script:settingsForm = $form
    $form.Add_FormClosed({ $script:settingsForm = $null })
    $form.Show()
    $form.Activate()
}

# --- tray icon, context menu, refresh timer ------------------------------------------------------

$ni = New-Object System.Windows.Forms.NotifyIcon
$ni.Visible = $true
$lastActive = $null

$ctx = New-Object System.Windows.Forms.ContextMenuStrip
$openItem = $ctx.Items.Add('Open Termtime')
$openItem.Add_Click({ Show-Flyout })
[void]$ctx.Items.Add('-')
$quitItem = $ctx.Items.Add('Quit Termtime')
$quitItem.Add_Click({ $ni.Visible = $false; $ni.Dispose(); [System.Windows.Forms.Application]::Exit() })
$ni.ContextMenuStrip = $ctx

function Refresh-TrayIcon {
    $s = Get-Summary
    $account = Get-Account
    $active = [bool]($s -and $s.active)
    if ($active -ne $script:lastActive) {
        $script:lastActive = $active
        $old = $ni.Icon
        $ni.Icon = New-TrayIcon $active
        if ($old) { $old.Dispose() }
    }
    $tip = Get-Tooltip $s
    $ni.Text = $tip.Substring(0, [math]::Min(63, $tip.Length))   # the tray limit

    if ($script:prefs.autoSync -and $account -and $account.connected -and ((Get-Date) - $script:lastAutoSync).TotalSeconds -gt 300) {
        $script:lastAutoSync = Get-Date
        Invoke-SyncNow
    }
}

$ni.Add_MouseClick({
        param($sender, $e)
        if ($e.Button -eq [System.Windows.Forms.MouseButtons]::Left) { Show-Flyout }
    })

$timer = New-Object System.Windows.Forms.Timer
$timer.Interval = [Math]::Max(10, $script:prefs.refreshSeconds) * 1000
$timer.Add_Tick({ Refresh-TrayIcon })
$timer.Start()

Refresh-TrayIcon
[System.Windows.Forms.Application]::Run()
$mutex.ReleaseMutex()
