# Installs Termtime on Windows: the termtime command, the PowerShell hook, the tray icon,
# and (if Clink is installed) cmd.exe tracking.
#
#   powershell -ExecutionPolicy Bypass -File windows\install.ps1
#   powershell -ExecutionPolicy Bypass -File windows\install.ps1 -Remove
#
# Needs Python 3 (winget install Python.Python.3.12). Nothing is installed system-wide:
# files go in %USERPROFILE%\.termtime\app, and your PowerShell profile gets one line (backed up first).

param(
    [string]$Prefix = (Join-Path $HOME '.termtime\app'),
    [string[]]$ProfilePaths,          # override which profile files get the line (used by the tests)
    [switch]$Remove,                  # take everything back out
    [switch]$SkipPath,                # leave the user PATH alone
    [switch]$SkipTray,                # no tray icon, no start-up shortcut
    [switch]$SkipClink,               # no cmd.exe (Clink) script
    [switch]$FixExecutionPolicy,      # allow your own profile to run (RemoteSigned, current user only)
    [switch]$InPlace                  # files are already where they belong (the MSI put them there): only hook shells
)

$ErrorActionPreference = 'Stop'
$src = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
if ($InPlace) { $Prefix = $src }
$onWindows = $env:OS -eq 'Windows_NT'
$marker = '# termtime'
$startup = if ($onWindows) { Join-Path ([Environment]::GetFolderPath('Startup')) 'Termtime.lnk' } else { $null }

function Get-ProfileFiles {
    if ($ProfilePaths) { return @($ProfilePaths | ForEach-Object { $_ -split ',' } | Where-Object { $_ }) }   # -File passes a list as one string
    $docs = [Environment]::GetFolderPath('MyDocuments')   # follows OneDrive folder redirection
    $files = @(Join-Path $docs 'WindowsPowerShell\profile.ps1')
    if ((Get-Command pwsh -ErrorAction SilentlyContinue) -or (Test-Path (Join-Path $docs 'PowerShell'))) {
        $files += Join-Path $docs 'PowerShell\profile.ps1'
    }
    $files
}

function Remove-ProfileLine([string]$Path) {
    if (-not (Test-Path $Path)) { return }
    $keep = @(Get-Content -LiteralPath $Path | Where-Object { -not $_.TrimEnd().EndsWith($marker) })
    [IO.File]::WriteAllText($Path, $(if ($keep.Count) { ($keep -join "`n") + "`n" } else { '' }), (New-Object Text.UTF8Encoding($false)))
}

function Stop-Tray {
    if (-not $onWindows) { return }
    Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" -ErrorAction SilentlyContinue |
        Where-Object { $_.CommandLine -like '*Termtime-Tray.ps1*' } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}

function Set-UserPath([string]$Dir, [bool]$Add) {
    if (-not $onWindows) { return }
    $cur = [Environment]::GetEnvironmentVariable('Path', 'User')
    $parts = @($cur -split ';' | Where-Object { $_ -and ($_.TrimEnd('\') -ne $Dir.TrimEnd('\')) })
    if ($Add) { $parts += $Dir }
    [Environment]::SetEnvironmentVariable('Path', ($parts -join ';'), 'User')
}

if ($Remove) {
    foreach ($p in Get-ProfileFiles) { Remove-ProfileLine $p }
    Stop-Tray
    if (-not $InPlace) {
        Set-UserPath (Join-Path $Prefix 'bin') $false
        if ($startup -and (Test-Path $startup)) { Remove-Item $startup -Force }
    }
    if ($onWindows -and (Get-Command clink -ErrorAction SilentlyContinue)) { try { & clink uninstallscripts (Join-Path $Prefix 'windows\clink') | Out-Null } catch { } }
    if (-not $InPlace -and (Test-Path $Prefix)) { Remove-Item $Prefix -Recurse -Force }
    Write-Host 'Termtime is removed. Your time log in ~\.termtime is untouched.'
    return
}

# 1. Files
if (-not $InPlace) {
foreach ($d in 'bin', 'shell', 'windows\clink') { New-Item -ItemType Directory -Force -Path (Join-Path $Prefix $d) | Out-Null }
Copy-Item (Join-Path $src 'bin\termtime') (Join-Path $Prefix 'bin\termtime') -Force
Copy-Item (Join-Path $src 'windows\termtime.cmd') (Join-Path $Prefix 'bin\termtime.cmd') -Force
Copy-Item (Join-Path $src 'shell\termtime.ps1') (Join-Path $Prefix 'shell\termtime.ps1') -Force
Copy-Item (Join-Path $src 'windows\Termtime-Tray.ps1') (Join-Path $Prefix 'windows\Termtime-Tray.ps1') -Force
Copy-Item (Join-Path $src 'windows\termtime.cmd') (Join-Path $Prefix 'windows\termtime.cmd') -Force
Copy-Item (Join-Path $src 'windows\clink\termtime.lua') (Join-Path $Prefix 'windows\clink\termtime.lua') -Force
Copy-Item (Join-Path $src 'app\icon\preview.png') (Join-Path $Prefix 'windows\icon.png') -Force
}

# 2. The command on PATH (new terminals pick it up)
if (-not $SkipPath -and -not $InPlace) { Set-UserPath (Join-Path $Prefix 'bin') $true }

# 3. PowerShell profile: one line at the END, so it wraps your prompt theme rather than being replaced by it.
$hook = (Join-Path $Prefix 'shell\termtime.ps1') -replace "'", "''"
foreach ($p in Get-ProfileFiles) {
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $p) | Out-Null
    $existing = if (Test-Path $p) { Get-Content -LiteralPath $p -Raw } else { $null }
    if ($existing -and ($existing -split "`r?`n" | Where-Object { $_.TrimEnd().EndsWith($marker) })) { continue }   # already there
    if ($existing -and -not (Test-Path "$p.termtime-backup")) { Copy-Item -LiteralPath $p "$p.termtime-backup" }
    $text = if ($existing) { $existing.TrimEnd() + "`n" } else { '' }
    $text += ". '$hook'  $marker`n"
    [IO.File]::WriteAllText($p, $text, (New-Object Text.UTF8Encoding($false)))
}

# 4. Windows PowerShell blocks profiles by default on a fresh PC.
if ($onWindows) {
    $policy = Get-ExecutionPolicy
    if ($policy -in 'Restricted', 'AllSigned') {
        if ($FixExecutionPolicy) {
            Set-ExecutionPolicy -Scope CurrentUser -ExecutionPolicy RemoteSigned -Force
            Write-Host 'PowerShell may now run your own profile (RemoteSigned, for your account only).'
        } else {
            Write-Warning "PowerShell's execution policy is '$policy', so it will not run your profile. Re-run this with -FixExecutionPolicy to allow your own scripts (current user only)."
        }
    }
}

# 5. cmd.exe needs Clink
if (-not $SkipClink) {
    if ($onWindows -and (Get-Command clink -ErrorAction SilentlyContinue)) {
        & clink installscripts (Join-Path $Prefix 'windows\clink') | Out-Null
        Write-Host 'Command Prompt: tracking enabled through Clink (open a new cmd window).'
    } else {
        Write-Host 'Command Prompt: cmd.exe has no hooks of its own. To track it, install Clink'
        Write-Host '  (winget install chrisant996.Clink) and run this installer again.'
    }
}

# 6. Tray icon, started at sign-in
if (-not $SkipTray -and $onWindows) {
    Stop-Tray   # so an update replaces the running icon
    $ps = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $tray = Join-Path $Prefix 'windows\Termtime-Tray.ps1'
    $args = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -STA -File `"$tray`""
    if (-not $InPlace) {   # the MSI owns its own start-up shortcut
        $lnk = (New-Object -ComObject WScript.Shell).CreateShortcut($startup)
        $lnk.TargetPath = $ps
        $lnk.Arguments = $args
        $lnk.WindowStyle = 7
        $lnk.Description = 'Termtime'
        $lnk.Save()
    }
    Start-Process $ps -ArgumentList $args -WindowStyle Hidden
}

# 7. A starter settings file, if Python is available
try { & (Join-Path $Prefix 'bin\termtime.cmd') config 2>$null | Out-Null } catch { }

Write-Host ''
Write-Host "Installed to $Prefix"
Write-Host 'Open a new PowerShell (or Windows Terminal) window to start tracking, then run:  termtime'
if (-not (Test-Path (Join-Path $Prefix 'python\python.exe')) -and -not (Get-Command py -ErrorAction SilentlyContinue) -and -not (Get-Command python -ErrorAction SilentlyContinue)) {
    Write-Warning 'Python 3 was not found. Termtime needs it: winget install Python.Python.3.12'
}
