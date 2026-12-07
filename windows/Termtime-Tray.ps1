# Termtime for Windows: a tray icon with today's total and the per-project breakdown.
# It only reads what `termtime summary` reports, so it never touches your log.
#
#   powershell -STA -File Termtime-Tray.ps1            run the tray icon
#   powershell -File Termtime-Tray.ps1 -Preview        print what the menu would say, then exit

param([switch]$Preview)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$cli = Join-Path (Split-Path -Parent $here) 'bin\termtime.cmd'
if (-not (Test-Path $cli)) { $cli = Join-Path $here 'termtime.cmd' }   # running from a repo checkout
if ($env:TERMTIME_CLI) { $cli = $env:TERMTIME_CLI }                    # tests point this at their own command
$refreshSeconds = 30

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

Add-Type -AssemblyName System.Windows.Forms, System.Drawing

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
    $icon = [System.Drawing.Icon]::FromHandle($bmp.GetHicon())
    $icon
}

$ni = New-Object System.Windows.Forms.NotifyIcon
$ni.Visible = $true
$menu = New-Object System.Windows.Forms.ContextMenuStrip
$ni.ContextMenuStrip = $menu
$lastActive = $null

function Add-Action($Text, [scriptblock]$Do) {
    $mi = $menu.Items.Add($Text)
    $mi.Add_Click($Do)
}

function Refresh-Tray {
    $s = Get-Summary
    $active = [bool]($s -and $s.active)
    if ($active -ne $script:lastActive) {
        $script:lastActive = $active
        $old = $ni.Icon
        $ni.Icon = New-TrayIcon $active
        if ($old) { $old.Dispose() }
    }
    $tip = Get-Tooltip $s
    $ni.Text = $tip.Substring(0, [math]::Min(63, $tip.Length))   # the tray limit

    $menu.Items.Clear()
    foreach ($it in (Get-MenuModel $s)) {
        $mi = $menu.Items.Add($it.text)
        $mi.Enabled = $false
        if ($it.kind -eq 'head') { $mi.Font = New-Object System.Drawing.Font($mi.Font, [System.Drawing.FontStyle]::Bold) }
    }
    [void]$menu.Items.Add('-')
    Add-Action 'Sync to website' {
        $out = (& $cli sync 2>&1 | Out-String).Trim()
        $ni.ShowBalloonTip(4000, 'Termtime', $(if ($out) { $out } else { 'Done.' }), 'Info')
    }
    Add-Action 'Show this week...' { Start-Process cmd.exe -ArgumentList '/k', ('"{0}" report' -f $cli) }
    Add-Action 'Edit settings' { Start-Process notepad.exe -ArgumentList (Join-Path $HOME '.termtime\config.ini') }
    Add-Action 'Open data folder' { Start-Process explorer.exe -ArgumentList (Join-Path $HOME '.termtime') }
    [void]$menu.Items.Add('-')
    Add-Action 'Quit Termtime' { $ni.Visible = $false; $ni.Dispose(); [System.Windows.Forms.Application]::Exit() }
}

# A left click shows the same menu as a right click.
$ni.Add_MouseClick({
    param($sender, $e)
    if ($e.Button -eq [System.Windows.Forms.MouseButtons]::Left) {
        Refresh-Tray
        $m = [System.Windows.Forms.NotifyIcon].GetMethod('ShowContextMenu', [System.Reflection.BindingFlags]'NonPublic,Instance')
        $m.Invoke($ni, $null)
    }
})

$timer = New-Object System.Windows.Forms.Timer
$timer.Interval = $refreshSeconds * 1000
$timer.Add_Tick({ Refresh-Tray })
$timer.Start()

Refresh-Tray
[System.Windows.Forms.Application]::Run()
$mutex.ReleaseMutex()
