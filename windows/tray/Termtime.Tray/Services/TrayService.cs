using CommunityToolkit.Mvvm.Input;
using H.NotifyIcon;
using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Controls;
using Microsoft.UI.Xaml.Media.Imaging;
using Termtime_Tray.Models;

namespace Termtime_Tray.Services;

/// <summary>
/// The tray icon itself - ports the PS1 tray's $ni/Refresh-TrayIcon/$timer: a left click opens
/// the flyout, the context menu offers Open/Quit, and a timer polls the CLI to keep the icon
/// (idle vs. the active green dot) and tooltip current, auto-syncing periodically if enabled.
/// </summary>
public sealed partial class TrayService : IDisposable
{
    private readonly TaskbarIcon _icon;
    private readonly CliService _cli;
    private readonly TrayPrefsService _prefsService;
    private readonly DispatcherTimer _timer = new();

    private TrayPrefs _prefs;
    private bool? _lastActive;
    private DateTimeOffset _lastAutoSync = DateTimeOffset.MinValue;

    public event EventHandler? OpenRequested;
    public event EventHandler? QuitRequested;

    public TrayService(CliService cli, TrayPrefsService prefsService)
    {
        _cli = cli;
        _prefsService = prefsService;
        _prefs = prefsService.Load();

        _icon = new TaskbarIcon
        {
            ToolTipText = "Termtime",
            IconSource = LoadIconSource(active: false),
            LeftClickCommand = new RelayCommand(() => OpenRequested?.Invoke(this, EventArgs.Empty)),
            NoLeftClickDelay = true, // no double-click action exists here, so respond immediately
        };

        var openItem = new MenuFlyoutItem { Text = "Open Termtime" };
        openItem.Click += (_, _) => OpenRequested?.Invoke(this, EventArgs.Empty);
        var quitItem = new MenuFlyoutItem { Text = "Quit Termtime" };
        quitItem.Click += (_, _) => QuitRequested?.Invoke(this, EventArgs.Empty);
        _icon.ContextFlyout = new MenuFlyout
        {
            Items = { openItem, new MenuFlyoutSeparator(), quitItem },
        };

        _icon.ForceCreate(enablesEfficiencyMode: false);

        ApplyRefreshInterval();
        _timer.Tick += async (_, _) => await RefreshAsync();
        _timer.Start();
    }

    /// <summary>Refresh-TrayIcon: re-checks activity/connection state and updates the icon,
    /// tooltip, and (if due) runs an automatic sync.</summary>
    public async Task RefreshAsync()
    {
        var summary = await _cli.GetSummaryAsync();
        var account = await _cli.GetAccountAsync();

        var active = summary?.Active ?? false;
        if (_lastActive != active)
        {
            _lastActive = active;
            _icon.IconSource = LoadIconSource(active);
        }

        var tip = PanelPresenter.GetTooltip(summary);
        _icon.ToolTipText = tip.Length > 63 ? tip[..63] : tip; // the tray tooltip's own limit

        if (_prefs.AutoSync && account is { Connected: true } &&
            (DateTimeOffset.UtcNow - _lastAutoSync).TotalSeconds > 300)
        {
            _lastAutoSync = DateTimeOffset.UtcNow;
            await _cli.SyncAsync();
        }
    }

    /// <summary>Call after Settings (Tracking tab) saves a new refresh interval or auto-sync choice.</summary>
    public void ReloadPrefs()
    {
        _prefs = _prefsService.Load();
        ApplyRefreshInterval();
    }

    private void ApplyRefreshInterval() =>
        _timer.Interval = TimeSpan.FromSeconds(Math.Max(10, _prefs.RefreshSeconds));

    private static BitmapImage LoadIconSource(bool active) =>
        new(new Uri($"ms-appx:///Assets/Tray{(active ? "Active" : "Idle")}.ico"));

    public void Dispose()
    {
        _timer.Stop();
        _icon.Dispose();
    }
}
