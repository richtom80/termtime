# Termtime.Tray

The Windows tray icon: a self-contained, Native AOT WinUI 3 app (no Windows App SDK runtime
install, no admin rights). Ported from the old `windows/Termtime-Tray.ps1` PowerShell/WinForms
script for feature parity - see `CliService`, `PanelPresenter` and the Settings view-models for
where each PS1 function landed.

## Dev loop

```powershell
cd windows\tray\Termtime.Tray
winapp run .      # packaged JIT build, full WinUI tooling (winapp ui, DevTools, ...)
```

## Building the shipped artifact

The installer (`windows/install.ps1`, `windows/installer/build-msi.ps1`) needs a self-contained,
Native AOT publish, which needs the MSVC C++ Desktop workload (Visual Studio or the standalone
Build Tools, "Desktop development with C++"):

```powershell
dotnet publish windows\tray\Termtime.Tray -c Release -r win-x64 --self-contained `
    -p:PublishAot=true -p:WindowsPackageType=None -o <out>
```

The output folder (the exe plus its loose native WinAppSDK dependencies) is copied as a unit -
there is no single-file publish here. `build-msi.ps1` runs this step itself; `install.ps1` looks
for an already-built exe anywhere under `windows/tray` (most recently built wins) when installing
directly from a checkout instead of the MSI.

## Regenerating the icons

`make-icons.ps1` turns `app/icon/preview.png` into every asset size the WinUI template's `Assets`
folder expects (replacing the placeholder purple-square logos), plus the two tray icons - idle and
active-with-green-dot, matching the old PS1 tray's `New-TrayIcon` - as `.ico` files baked at build
time rather than drawn at runtime (GDI+ fights AOT/trimming). Re-run it whenever the app icon
changes:

```powershell
windows\tray\make-icons.ps1
```
