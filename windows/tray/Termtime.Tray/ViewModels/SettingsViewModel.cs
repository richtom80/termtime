using System.Text.Json;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>
/// Ports Show-SettingsForm: loads a single config draft shared by the General/Projects tabs,
/// written back only on Save (Revert discards it); Entries/Web account/Tracking act immediately
/// through their own CLI calls, independent of Save/Revert, same as the PS1.
/// Use <see cref="CreateAsync"/> rather than a public constructor, so a SettingsWindow is never
/// bound to a half-loaded view model.
/// </summary>
public sealed partial class SettingsViewModel : ObservableObject
{
    private readonly CliService _cli;
    private readonly TrayPrefsService _prefsService;
    private readonly TrayService _tray;
    private readonly ShellHookService _shellHook;
    private readonly LaunchAtLoginService _launchAtLogin;

    private ConfigDraft _draft = null!;

    public GeneralTabViewModel General { get; private set; } = null!;
    public ProjectsTabViewModel Projects { get; private set; } = null!;
    public EntriesTabViewModel Entries { get; private set; } = null!;
    public AccountTabViewModel Account { get; private set; } = null!;
    public TrackingTabViewModel Tracking { get; private set; } = null!;

    [ObservableProperty]
    public partial int SelectedIndex { get; set; }

    [ObservableProperty]
    public partial string? ErrorText { get; set; }

    private SettingsViewModel(CliService cli, TrayPrefsService prefsService, TrayService tray,
        ShellHookService shellHook, LaunchAtLoginService launchAtLogin)
    {
        _cli = cli;
        _prefsService = prefsService;
        _tray = tray;
        _shellHook = shellHook;
        _launchAtLogin = launchAtLogin;
    }

    public static async Task<SettingsViewModel> CreateAsync(CliService cli, TrayPrefsService prefsService,
        TrayService tray, ShellHookService shellHook, LaunchAtLoginService launchAtLogin, string? selectTab = null)
    {
        var vm = new SettingsViewModel(cli, prefsService, tray, shellHook, launchAtLogin);
        await vm.LoadAsync(IndexForTab(selectTab));
        return vm;
    }

    public static int IndexForTab(string? tab) => tab switch
    {
        "Projects" => 1,
        "Entries" => 2,
        "Web account" => 3,
        "Tracking" => 4,
        _ => 0,
    };

    private async Task LoadAsync(int selectIndex)
    {
        _draft = await _cli.GetConfigAsync() ?? new ConfigDraft { Roots = ["~/Development"] };
        _draft.Projects ??= [];
        _draft.Roots ??= [];

        General = new GeneralTabViewModel(_draft, _prefsService, _tray, _launchAtLogin);
        Projects = new ProjectsTabViewModel(_draft);

        Entries = new EntriesTabViewModel(_cli);
        await Entries.RefreshAsync();

        Account = new AccountTabViewModel(_cli, _prefsService);
        Account.ReloadRequested += async (_, _) => await ReloadAsync(3);
        await Account.RefreshAsync();

        Tracking = new TrackingTabViewModel(_cli, _shellHook);
        Tracking.ReloadRequested += async (_, _) => await ReloadAsync(4);
        await Tracking.RefreshAsync();

        ErrorText = null;
        SelectedIndex = selectIndex;
        OnPropertyChanged(nameof(General));
        OnPropertyChanged(nameof(Projects));
        OnPropertyChanged(nameof(Entries));
        OnPropertyChanged(nameof(Account));
        OnPropertyChanged(nameof(Tracking));
    }

    /// <summary>Close-SettingsAndReopen's equivalent: reload the draft and every tab in place,
    /// keeping the window open on (by default) the same tab.</summary>
    public Task ReloadAsync(int? selectIndex = null) => LoadAsync(selectIndex ?? SelectedIndex);

    [RelayCommand]
    public async Task SaveAsync()
    {
        var json = JsonSerializer.Serialize(_draft, CliJsonContext.Default.ConfigDraft);
        var r = await _cli.SetConfigAsync(json);
        if (r.Ok) await ReloadAsync();
        else ErrorText = r.Output;
    }

    [RelayCommand]
    public Task RevertAsync() => ReloadAsync();
}
