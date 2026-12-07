using CommunityToolkit.Mvvm.ComponentModel;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>Ports Build-GeneralTab. Idle/long-command/round/hide-unassigned write straight into
/// the shared config draft (committed only on Save); tooltip style, refresh interval and
/// start-at-login save immediately, exactly like the PS1 (they're not part of the config draft
/// at all - they're tray prefs / a registry value).</summary>
public sealed partial class GeneralTabViewModel : ObservableObject
{
    public static readonly string[] RoundLabels = ["No rounding", "6 min", "10 min", "15 min", "30 min", "60 min"];
    private static readonly double[] RoundValues = [0, 6, 10, 15, 30, 60];

    public static readonly string[] TooltipLabels = ["Today's total", "Project and today's total", "Icon only"];
    private static readonly string[] TooltipValues = ["total", "projectAndTotal", "iconOnly"];

    public static readonly string[] RefreshLabels = ["30 seconds", "1 minute", "5 minutes"];
    private static readonly int[] RefreshValues = [30, 60, 300];

    private readonly ConfigDraft _draft;
    private readonly TrayPrefsService _prefsService;
    private readonly TrayService _tray;
    private readonly LaunchAtLoginService _launchAtLogin;
    private readonly TrayPrefs _prefs;
    private readonly bool _loaded;

    [ObservableProperty]
    public partial double IdleMinutes { get; set; }

    [ObservableProperty]
    public partial double LongCommandMinutes { get; set; }

    [ObservableProperty]
    public partial int RoundIndex { get; set; }

    [ObservableProperty]
    public partial bool HideUnassigned { get; set; }

    [ObservableProperty]
    public partial int TooltipIndex { get; set; }

    [ObservableProperty]
    public partial int RefreshIndex { get; set; }

    [ObservableProperty]
    public partial bool StartAtLogin { get; set; }

    public GeneralTabViewModel(ConfigDraft draft, TrayPrefsService prefsService, TrayService tray, LaunchAtLoginService launchAtLogin)
    {
        _draft = draft;
        _prefsService = prefsService;
        _tray = tray;
        _launchAtLogin = launchAtLogin;
        _prefs = prefsService.Load();

        IdleMinutes = Math.Clamp(draft.IdleMinutes, 1, 60);
        LongCommandMinutes = Math.Clamp(draft.LongCommandMinutes, 0, 480);
        RoundIndex = Math.Max(0, Array.IndexOf(RoundValues, Math.Clamp(draft.RoundMinutes, 0, 60)));
        HideUnassigned = draft.HideUnassigned;
        TooltipIndex = Math.Max(0, Array.IndexOf(TooltipValues, _prefs.MenuBarStyle));
        RefreshIndex = Math.Max(0, Array.IndexOf(RefreshValues, _prefs.RefreshSeconds));
        StartAtLogin = launchAtLogin.IsEnabled();

        _loaded = true; // everything after this point is a real user edit, not initial load
    }

    partial void OnIdleMinutesChanged(double value) => _draft.IdleMinutes = value;

    partial void OnLongCommandMinutesChanged(double value) => _draft.LongCommandMinutes = value;

    partial void OnRoundIndexChanged(int value) =>
        _draft.RoundMinutes = RoundValues[Math.Clamp(value, 0, RoundValues.Length - 1)];

    partial void OnHideUnassignedChanged(bool value) => _draft.HideUnassigned = value;

    partial void OnTooltipIndexChanged(int value)
    {
        _prefs.MenuBarStyle = TooltipValues[Math.Clamp(value, 0, TooltipValues.Length - 1)];
        if (_loaded) _prefsService.Save(_prefs);
    }

    partial void OnRefreshIndexChanged(int value)
    {
        _prefs.RefreshSeconds = RefreshValues[Math.Clamp(value, 0, RefreshValues.Length - 1)];
        if (!_loaded) return;
        _prefsService.Save(_prefs);
        _tray.ReloadPrefs();
    }

    partial void OnStartAtLoginChanged(bool value)
    {
        if (_loaded) _launchAtLogin.SetEnabled(value);
    }
}
