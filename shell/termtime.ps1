# termtime.ps1: log PowerShell activity per folder so `termtime` can build timesheets.
#
# Dot-source this at the END of your PowerShell profile (windows\install.ps1 does it for you):
#   . "$HOME\.termtime\app\shell\termtime.ps1"
#
# It writes the same log as the zsh hook (one line per event):
#   <epoch>\t<session>\t<event>\t<folder>
#   events: start, cd, cmd (a command was entered), prompt (it finished), exit
# Nothing leaves your PC. Command text is never logged, only the folder.
# Works in Windows PowerShell 5.1 and PowerShell 7, in the console, Windows Terminal and VS Code.

param([switch]$Force)   # -Force tracks even when not at an interactive prompt (used by the tests)

if ($global:__termtime_loaded) { return }
if (-not $Force) {
    # A script, a scheduled task or a pipe is not someone working at a prompt.
    if ([Console]::IsInputRedirected -or [Console]::IsOutputRedirected) { return }
    if ([Environment]::GetCommandLineArgs() -contains '-NonInteractive') { return }
}
$global:__termtime_loaded = $true

$global:__termtime_dir = if ($env:TERMTIME_DIR) { $env:TERMTIME_DIR } else { Join-Path $HOME '.termtime' }
$global:__termtime_log_path = if ($env:TERMTIME_LOG) { $env:TERMTIME_LOG } else { Join-Path $global:__termtime_dir 'activity.log' }
$global:__termtime_session = "ps-$PID"
$global:__termtime_cwd = $null
$global:__termtime_utf8 = New-Object System.Text.UTF8Encoding($false)   # no byte-order mark

# Append one line. Never throws: tracking must not be able to break your prompt.
function global:__termtime_log([string]$Kind, [string]$Folder) {
    try {
        if (-not $Folder) {
            $loc = Get-Location
            if ($loc.Provider.Name -ne 'FileSystem') { return }   # HKLM:, Env:, ... are not folders
            $Folder = $loc.ProviderPath
        }
        $Folder = $Folder -replace "[`t`r`n]", ' '
        $line = "{0}`t{1}`t{2}`t{3}`n" -f [DateTimeOffset]::UtcNow.ToUnixTimeSeconds(), $global:__termtime_session, $Kind, $Folder
        $bytes = $global:__termtime_utf8.GetBytes($line)
        [void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($global:__termtime_log_path))
        for ($i = 0; $i -lt 3; $i++) {
            try {
                # Share read+write so several terminals can append to the one log at the same time.
                $fs = [IO.File]::Open($global:__termtime_log_path, [IO.FileMode]::Append, [IO.FileAccess]::Write, [IO.FileShare]::ReadWrite)
                try { $fs.Write($bytes, 0, $bytes.Length) } finally { $fs.Dispose() }
                return
            } catch [IO.IOException] { Start-Sleep -Milliseconds 20 }
        }
    } catch { }
}

function global:__termtime_on_prompt {
    try {
        $loc = Get-Location
        if ($loc.Provider.Name -ne 'FileSystem') { return }
        $p = $loc.ProviderPath
        if ($p -ne $global:__termtime_cwd) { $global:__termtime_cwd = $p; __termtime_log 'cd' $p }
        __termtime_log 'prompt' $p
    } catch { }
}

# PSReadLine calls this when you press Enter on a command. It sees the text; we never store it.
function global:__termtime_history([string]$Line) {
    if ($Line -and $Line.Trim()) { __termtime_log 'cmd' }
    $prev = $global:__termtime_prev_handler
    if ($prev) { try { return (& $prev $Line) } catch { } }
    return $true
}

try {
    $opt = Get-PSReadLineOption -ErrorAction Stop
    $global:__termtime_prev_handler = $opt.AddToHistoryHandler   # keep any filter you already had
    Set-PSReadLineOption -AddToHistoryHandler { param([string]$line) __termtime_history $line }
} catch { }

# Wrap whatever prompt you have (the default, oh-my-posh, starship, your own) and leave it untouched:
# its output, $? and $LASTEXITCODE all reach it as if we were not here.
$global:__termtime_orig_prompt = $null
$existing = Get-Command prompt -CommandType Function -ErrorAction SilentlyContinue
if ($existing) { $global:__termtime_orig_prompt = $existing.ScriptBlock }

function global:prompt {
    $ok = $?
    $code = $global:LASTEXITCODE
    __termtime_on_prompt
    $global:LASTEXITCODE = $code
    if (-not $ok) { Write-Error 'x' -ErrorAction Ignore }   # hand `$?` back as we found it
    if ($global:__termtime_orig_prompt) { & $global:__termtime_orig_prompt }
    else { "PS $($executionContext.SessionState.Path.CurrentLocation)$('>' * ($nestedPromptLevel + 1)) " }
}

try {
    Register-EngineEvent -SourceIdentifier PowerShell.Exiting -Action { __termtime_log 'exit' } | Out-Null
} catch { }

$__tt_start = Get-Location
if ($__tt_start.Provider.Name -eq 'FileSystem') { $global:__termtime_cwd = $__tt_start.ProviderPath }
__termtime_log 'start'
Remove-Variable __tt_start, existing, opt -ErrorAction SilentlyContinue
