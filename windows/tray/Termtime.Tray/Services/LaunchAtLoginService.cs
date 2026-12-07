using Microsoft.Win32;

namespace Termtime_Tray.Services;

/// <summary>
/// "Start Termtime when I sign in" - a HKCU Run-key value pointing straight at this exe.
/// The PS1 tray used a Startup-folder .lnk to powershell.exe with -File Termtime-Tray.ps1;
/// since there's a real exe now (no interpreter wrapper needed), the Run key is the simpler,
/// equally-standard mechanism and avoids classic COM shell-link interop under Native AOT.
/// </summary>
public sealed class LaunchAtLoginService
{
    private const string RunKeyPath = @"Software\Microsoft\Windows\CurrentVersion\Run";
    private const string ValueName = "Termtime";

    public bool IsEnabled()
    {
        using var key = Registry.CurrentUser.OpenSubKey(RunKeyPath);
        return key?.GetValue(ValueName) as string == ExePath;
    }

    public void SetEnabled(bool on)
    {
        using var key = Registry.CurrentUser.CreateSubKey(RunKeyPath);
        if (on) key.SetValue(ValueName, ExePath);
        else key.DeleteValue(ValueName, throwOnMissingValue: false);
    }

    private static string ExePath => Environment.ProcessPath!;
}
