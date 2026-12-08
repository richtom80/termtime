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
    Get-Process -Name 'Termtime.Tray' -ErrorAction SilentlyContinue |
        ForEach-Object { Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue }
}

function Find-TrayExe {
    # The most recently built Termtime.Tray.exe under windows\tray (any configuration/RID),
    # same convention as tests/shells.py's find_tray_exe - a plain `dotnet publish` or
    # `dotnet build` output both work. Returns $null if it hasn't been built yet. Skips
    # bin\**\native\Termtime.Tray.exe: that is `dotnet publish`'s raw AOT-linker intermediate
    # output, sitting bare (no sibling WinAppSDK DLLs) with a mtime that can be newer than the
    # real publish folder's copy.
    $candidates = Get-ChildItem (Join-Path $src 'windows\tray') -Recurse -Filter 'Termtime.Tray.exe' -ErrorAction SilentlyContinue |
        Where-Object { $_.Directory.Name -ne 'native' }
    if (-not $candidates) { return $null }
    ($candidates | Sort-Object LastWriteTime -Descending | Select-Object -First 1).FullName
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
    if ($onWindows -and -not $SkipTray) { Remove-ItemProperty 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name 'Termtime' -ErrorAction SilentlyContinue }
    if (-not $InPlace) {
        Set-UserPath (Join-Path $Prefix 'bin') $false
    }
    if ($onWindows -and (Get-Command clink -ErrorAction SilentlyContinue)) { try { & clink uninstallscripts (Join-Path $Prefix 'windows\clink') | Out-Null } catch { } }
    if (-not $InPlace -and (Test-Path $Prefix)) { Remove-Item $Prefix -Recurse -Force }
    Write-Host 'Termtime is removed. Your time log in ~\.termtime is untouched.'
    return
}

# 1. Files
if (-not $InPlace) {
foreach ($d in 'bin', 'shell', 'windows\clink', 'windows\tray') { New-Item -ItemType Directory -Force -Path (Join-Path $Prefix $d) | Out-Null }
Copy-Item (Join-Path $src 'bin\termtime') (Join-Path $Prefix 'bin\termtime') -Force
Copy-Item (Join-Path $src 'windows\termtime.cmd') (Join-Path $Prefix 'bin\termtime.cmd') -Force
Copy-Item (Join-Path $src 'shell\termtime.ps1') (Join-Path $Prefix 'shell\termtime.ps1') -Force
Copy-Item (Join-Path $src 'windows\termtime.cmd') (Join-Path $Prefix 'windows\termtime.cmd') -Force
Copy-Item (Join-Path $src 'windows\clink\termtime.lua') (Join-Path $Prefix 'windows\clink\termtime.lua') -Force
Copy-Item (Join-Path $src 'app\icon\preview.png') (Join-Path $Prefix 'windows\icon.png') -Force
$trayExe = Find-TrayExe
if ($trayExe) {
    Copy-Item (Join-Path (Split-Path -Parent $trayExe) '*') (Join-Path $Prefix 'windows\tray') -Recurse -Force
} else {
    Write-Warning 'Termtime.Tray.exe has not been built - no tray icon this time. Build it with:'
    Write-Warning '  dotnet publish windows\tray\Termtime.Tray -c Release --self-contained -p:PublishAot=true -p:WindowsPackageType=None'
    Write-Warning 'then run this installer again.'
}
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

# 6. Tray icon, started at sign-in (an HKCU Run-key entry - the same mechanism the tray app's
#    own Settings > General > "Start Termtime when I sign in" toggle uses, so there is exactly
#    one on/off switch instead of two disagreeing with each other).
if (-not $SkipTray -and $onWindows) {
    Stop-Tray   # so an update replaces the running icon
    $trayExe = Join-Path $Prefix 'windows\tray\Termtime.Tray.exe'
    if (Test-Path $trayExe) {
        if (-not $InPlace) {   # the MSI owns its own Run-key entry
            New-Item -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Force | Out-Null
            Set-ItemProperty 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name 'Termtime' -Value $trayExe
        }
        Start-Process $trayExe
    }
}

# 7. A starter settings file, if Python is available
try { & (Join-Path $Prefix 'bin\termtime.cmd') config 2>$null | Out-Null } catch { }

Write-Host ''
Write-Host "Installed to $Prefix"
Write-Host 'Open a new PowerShell (or Windows Terminal) window to start tracking, then run:  termtime'
if (-not (Test-Path (Join-Path $Prefix 'python\python.exe')) -and -not (Get-Command py -ErrorAction SilentlyContinue) -and -not (Get-Command python -ErrorAction SilentlyContinue)) {
    Write-Warning 'Python 3 was not found. Termtime needs it: winget install Python.Python.3.12'
}
