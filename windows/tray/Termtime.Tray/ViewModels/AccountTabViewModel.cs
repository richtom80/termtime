using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Helpers;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>Ports Build-AccountTab: connected/disconnected state, sync-now, connect/disconnect,
/// and the "sync automatically" tray pref.</summary>
public sealed partial class AccountTabViewModel : ObservableObject
{
    private readonly CliService _cli;
    private readonly TrayPrefsService _prefsService;
    private TrayPrefs _prefs = new();
    private bool _loaded;

    [ObservableProperty]
    public partial bool Connected { get; set; }

    [ObservableProperty]
    public partial string? Server { get; set; }

    [ObservableProperty]
    public partial string SyncText { get; set; } = "";

    [ObservableProperty]
    public partial bool SyncHealthy { get; set; } = true;

    [ObservableProperty]
    public partial bool AutoSync { get; set; }

    [ObservableProperty]
    public partial string ServerInput { get; set; } = "https://termtime.itdesk.io";

    [ObservableProperty]
    public partial string TokenInput { get; set; } = "";

    [ObservableProperty]
    public partial string? StatusText { get; set; }

    public string ServerLine => $"Server: {Server}";

    partial void OnServerChanged(string? value) => OnPropertyChanged(nameof(ServerLine));

    /// <summary>Close-SettingsAndReopen's equivalent after a connect/disconnect - the view
    /// reloads the whole settings draft+tabs in place, staying on this tab.</summary>
    public event EventHandler? ReloadRequested;

    public AccountTabViewModel(CliService cli, TrayPrefsService prefsService)
    {
        _cli = cli;
        _prefsService = prefsService;
    }

    public async Task RefreshAsync()
    {
        _prefs = _prefsService.Load();
        var account = await _cli.GetAccountAsync();
        Connected = account?.Connected ?? false;
        Server = account?.Server;
        var sync = TimeFormat.GetSyncDescription(account);
        SyncText = sync.Text;
        SyncHealthy = sync.Healthy;

        _loaded = false;
        AutoSync = _prefs.AutoSync;
        _loaded = true;
    }

    partial void OnAutoSyncChanged(bool value)
    {
        if (!_loaded) return;
        _prefs.AutoSync = value;
        _prefsService.Save(_prefs);
    }

    [RelayCommand]
    private async Task SyncNowAsync()
    {
        await _cli.SyncAsync();
        var account = await _cli.GetAccountAsync();
        var sync = TimeFormat.GetSyncDescription(account);
        SyncText = sync.Text;
        SyncHealthy = sync.Healthy;
    }

    [RelayCommand]
    private async Task DisconnectAsync()
    {
        await _cli.LogoutAsync();
        ReloadRequested?.Invoke(this, EventArgs.Empty);
    }

    [RelayCommand]
    private async Task ConnectAsync()
    {
        var token = TokenInput.Trim();
        if (token.Length == 0) return;
        var r = await _cli.LoginAsync(ServerInput.Trim(), token);
        if (r.Ok) ReloadRequested?.Invoke(this, EventArgs.Empty);
        else StatusText = r.Output;
    }
}
