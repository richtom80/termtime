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
foreach ($d in 'bin', 'shell', 'windows\clink', 'windows\tray', 'python') { New-Item -ItemType Directory -Force -Path (Join-Path $stage $d) | Out-Null }

Copy-Item (Join-Path $root 'bin\termtime') (Join-Path $stage 'bin')
Copy-Item (Join-Path $root 'windows\termtime.cmd') (Join-Path $stage 'bin')
Copy-Item (Join-Path $root 'shell\termtime.ps1') (Join-Path $stage 'shell')
foreach ($f in 'install.ps1', 'termtime.cmd') { Copy-Item (Join-Path $root "windows\$f") (Join-Path $stage 'windows') }
Copy-Item (Join-Path $root 'windows\clink\termtime.lua') (Join-Path $stage 'windows\clink')
Copy-Item (Join-Path $root 'app\icon\preview.png') (Join-Path $stage 'windows\icon.png')
Copy-Item (Join-Path $root 'LICENSE') $stage

# The tray app: a self-contained Native AOT publish, so nothing beyond this installer is
# needed at runtime (no separate Windows App SDK install). Needs the MSVC C++ Desktop
# workload wherever this runs (dev box or CI) - see aka.ms/nativeaot-prerequisites.
$trayOut = Join-Path $PSScriptRoot 'tray-publish'
if (Test-Path $trayOut) { Remove-Item $trayOut -Recurse -Force }
dotnet publish (Join-Path $root 'windows\tray\Termtime.Tray\Termtime.Tray.csproj') -c Release -r win-x64 `
    --self-contained -p:PublishAot=true -p:WindowsPackageType=None -o $trayOut
if ($LASTEXITCODE -ne 0) { throw "tray publish failed ($LASTEXITCODE)" }
Copy-Item (Join-Path $trayOut '*') (Join-Path $stage 'windows\tray') -Recurse -Force

$zip = Join-Path $PSScriptRoot "python-$PythonVersion-embed-amd64.zip"
if (-not (Test-Path $zip)) {
    Invoke-WebRequest "https://www.python.org/ftp/python/$PythonVersion/python-$PythonVersion-embed-amd64.zip" -OutFile $zip
}
$sha = (Get-FileHash $zip -Algorithm SHA256).Hash
Write-Host "Python zip SHA256: $sha"
if ($PythonVersion -eq '3.12.10' -and $sha -ne '4ACBED6DD1C744B0376E3B1CF57CE906F9DC9E95E68824584C8099A63025A3C3') {
    throw 'The downloaded Python does not match the pinned checksum.'
}
Expand-Archive $zip -DestinationPath (Join-Path $stage 'python') -Force

# WiX 5's build does no ICE validation; the CI workflow installs and removes the result on a real machine instead.
wix build -arch x64 -d "Version=$Version" -d "Stage=$stage" -o $Out (Join-Path $PSScriptRoot 'Termtime.wxs')
if ($LASTEXITCODE -ne 0) { wix --version; wix build -? | Select-Object -First 60; throw "wix build failed ($LASTEXITCODE)" }
Write-Host "Built $Out"
