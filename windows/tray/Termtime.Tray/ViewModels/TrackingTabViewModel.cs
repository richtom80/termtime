using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Helpers;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>Ports Build-TrackingTab: PowerShell hook status, Clink detection, data paths, and
/// which Python the CLI resolves to.</summary>
public sealed partial class TrackingTabViewModel : ObservableObject
{
    private readonly CliService _cli;
    private readonly ShellHookService _shellHook;

    [ObservableProperty]
    public partial bool Hooked { get; set; }

    [ObservableProperty]
    public partial bool ClinkInstalled { get; set; }

    [ObservableProperty]
    public partial string LogPathText { get; set; } = "";

    [ObservableProperty]
    public partial string ConfigPathText { get; set; } = "";

    [ObservableProperty]
    public partial string PythonText { get; set; } = "";

    public string HookStatusText => Hooked
        ? "PowerShell profile is hooked. New windows are tracked."
        : "Not hooked. PowerShell sessions are not being tracked.";

    public string HookButtonText => Hooked ? "Remove from profile" : "Add to profile";

    public string ClinkStatusText => ClinkInstalled
        ? "Command Prompt (Clink) is installed."
        : "Command Prompt isn't tracked. Install Clink: winget install chrisant996.Clink";

    partial void OnHookedChanged(bool value)
    {
        OnPropertyChanged(nameof(HookStatusText));
        OnPropertyChanged(nameof(HookButtonText));
    }

    partial void OnClinkInstalledChanged(bool value) => OnPropertyChanged(nameof(ClinkStatusText));

    /// <summary>Close-SettingsAndReopen 'Tracking' equivalent, after toggling the hook.</summary>
    public event EventHandler? ReloadRequested;

    public TrackingTabViewModel(CliService cli, ShellHookService shellHook)
    {
        _cli = cli;
        _shellHook = shellHook;
    }

    public async Task RefreshAsync()
    {
        Hooked = _shellHook.IsHooked();
        ClinkInstalled = ShellHookService.CommandExists("clink");

        var summary = await _cli.GetSummaryAsync();
        LogPathText = "Activity log: " + TimeFormat.ConvertToTildePath(summary?.LogPath ?? @"~\.termtime\activity.log");
        ConfigPathText = "Settings: " + TimeFormat.ConvertToTildePath(summary?.ConfigPath ?? @"~\.termtime\config.ini");
        PythonText = "Python: " + ResolvePythonText();
    }

    [RelayCommand]
    private void ToggleHook()
    {
        if (_shellHook.IsHooked()) _shellHook.RemoveHook();
        else _shellHook.AddHook();
        ReloadRequested?.Invoke(this, EventArgs.Empty);
    }

    private static string ResolvePythonText()
    {
        var bundled = PathResolver.FindNearExe(Path.Combine("python", "python.exe"));
        if (bundled is not null) return bundled;
        if (ShellHookService.CommandExists("py")) return "py -3 (on PATH)";
        if (ShellHookService.CommandExists("python")) return "python (on PATH)";
        return "not found";
    }
}
