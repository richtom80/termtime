# Builds Termtime.msi (per-user, with its own Python so nothing else needs installing).
#
#   dotnet tool install --global wix --version 5.0.2
#   powershell -File windows\installer\build-msi.ps1 -Version 1.0.0
#
# Python comes from python.org's "embeddable" zip; the version is pinned below.

param(
    [string]$Version = '0.1.0',                 # numeric a.b.c, as MSI requires
    [string]$Out = (Join-Path $PSScriptRoot 'Termtime.msi'),
    [string]$PythonVersion = '3.12.10'
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$stage = Join-Path $PSScriptRoot 'stage'
if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
foreach ($d in 'bin', 'shell', 'windows\clink', 'python') { New-Item -ItemType Directory -Force -Path (Join-Path $stage $d) | Out-Null }

Copy-Item (Join-Path $root 'bin\termtime') (Join-Path $stage 'bin')
Copy-Item (Join-Path $root 'windows\termtime.cmd') (Join-Path $stage 'bin')
Copy-Item (Join-Path $root 'shell\termtime.ps1') (Join-Path $stage 'shell')
foreach ($f in 'install.ps1', 'Termtime-Tray.ps1', 'termtime.cmd') { Copy-Item (Join-Path $root "windows\$f") (Join-Path $stage 'windows') }
Copy-Item (Join-Path $root 'windows\clink\termtime.lua') (Join-Path $stage 'windows\clink')
Copy-Item (Join-Path $root 'app\icon\preview.png') (Join-Path $stage 'windows\icon.png')
Copy-Item (Join-Path $root 'LICENSE') $stage

$zip = Join-Path $PSScriptRoot "python-$PythonVersion-embed-amd64.zip"
if (-not (Test-Path $zip)) {
    Invoke-WebRequest "https://www.python.org/ftp/python/$PythonVersion/python-$PythonVersion-embed-amd64.zip" -OutFile $zip
}
Write-Host ("Python zip SHA256: " + (Get-FileHash $zip -Algorithm SHA256).Hash)
Expand-Archive $zip -DestinationPath (Join-Path $stage 'python') -Force

# ICE38/64/91 complain about per-user installs that put files under LocalAppData; that is what we want.
wix build (Join-Path $PSScriptRoot 'Termtime.wxs') -arch x64 -d "Version=$Version" -d "Stage=$stage" -sice ICE38 -sice ICE64 -sice ICE91 -o $Out
if ($LASTEXITCODE -ne 0) { throw "wix build failed ($LASTEXITCODE)" }
Write-Host "Built $Out"
