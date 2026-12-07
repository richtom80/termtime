using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>
/// Backs the flyout popup. Ports the PS1 tray's Render-Flyout/Get-PanelModel/Invoke-SyncNow -
/// loads the CLI's summary/account, builds a PanelModel for the selected period, and exposes
/// it as bindable properties plus the panel's commands (period switch, sync, export, settings, quit).
/// </summary>
public sealed partial class PanelViewModel : ObservableObject
{
    private readonly CliService _cli;
    private readonly ShellHookService _shellHook;

    private Summary? _summary;
    private Account? _account;

    public PanelViewModel(CliService cli, ShellHookService shellHook)
    {
        _cli = cli;
        _shellHook = shellHook;
    }

    [ObservableProperty]
    public partial bool Active { get; set; }

    [ObservableProperty]
    public partial string? CurrentProject { get; set; }

    [ObservableProperty]
    public partial string? CurrentFolder { get; set; }

    [ObservableProperty]
    public partial string TodayText { get; set; } = "0:00";

    [ObservableProperty]
    public partial bool HookInstalled { get; set; }

    [ObservableProperty]
    public partial bool LogExists { get; set; }

    [ObservableProperty]
    public partial string Period { get; set; } = "today";

    [ObservableProperty]
    public partial string TotalText { get; set; } = "0:00";

    [ObservableProperty]
    public partial bool HasRows { get; set; }

    [ObservableProperty]
    public partial bool Connected { get; set; }

    [ObservableProperty]
    public partial string SyncText { get; set; } = "Not connected";

    [ObservableProperty]
    public partial bool SyncHealthy { get; set; } = true;

    [ObservableProperty]
    public partial bool Syncing { get; set; }

    [ObservableProperty]
    public partial string? LastError { get; set; }

    public ObservableCollection<PanelRow> Rows { get; } = [];

    /// <summary>"Working on {project}" or "Idle" - the header title the PS1 computes inline in Render-Flyout.</summary>
    public string StatusTitle => Active && !string.IsNullOrEmpty(CurrentProject) ? $"Working on {CurrentProject}" : "Idle";

    public event EventHandler? SettingsRequested;
    public event EventHandler? QuitRequested;

    /// <summary>Raised once per full model rebuild (after RefreshAsync/SetPeriod/SyncNowAsync),
    /// so the flyout can re-measure and resize to its new content in one pass.</summary>
    public event EventHandler? ModelUpdated;

    /// <summary>Show-Flyout: reloads summary+account from the CLI, then rebuilds the model for the current period.</summary>
    [RelayCommand]
    public async Task RefreshAsync()
    {
        _summary = await _cli.GetSummaryAsync();
        _account = await _cli.GetAccountAsync();
        ApplyModel();
    }

    [RelayCommand]
    public void SetPeriod(string period)
    {
        Period = period;
        ApplyModel();
    }

    /// <summary>Invoke-SyncNow.</summary>
    [RelayCommand]
    public async Task SyncNowAsync()
    {
        if (Syncing || _account is not { Connected: true }) return;
        Syncing = true;
        ApplySyncingText();
        var r = await _cli.SyncAsync();
        LastError = r.Ok ? null : r.Output;
        _account = await _cli.GetAccountAsync();
        Syncing = false;
        ApplyModel();
    }

    /// <summary>Export-Timesheet's CLI half; the caller supplies the destination path from a FileSavePicker.</summary>
    public Task<CliResult> ExportCsvAsync(string rangeFlag, string outputPath) =>
        _cli.ExportCsvAsync(rangeFlag, outputPath);

    [RelayCommand]
    private void OpenSettings() => SettingsRequested?.Invoke(this, EventArgs.Empty);

    [RelayCommand]
    private void Quit() => QuitRequested?.Invoke(this, EventArgs.Empty);

    private void ApplySyncingText()
    {
        // Mirrors Render-Flyout showing "Syncing..." in place of the normal sync text while a sync is in flight.
        SyncText = "Syncing...";
    }

    private void ApplyModel()
    {
        var model = PanelPresenter.BuildPanelModel(_summary, _account, Period, _shellHook.IsHooked());

        Active = model.Active;
        CurrentProject = model.CurrentProject;
        CurrentFolder = model.CurrentFolder;
        TodayText = model.TodayText;
        HookInstalled = model.HookInstalled;
        LogExists = model.LogExists;
        TotalText = model.TotalText;
        HasRows = model.HasRows;
        Connected = model.Connected;
        if (!Syncing)
        {
            SyncText = model.SyncText;
        }
        SyncHealthy = model.SyncHealthy;

        Rows.Clear();
        foreach (var row in model.Rows) Rows.Add(row);

        OnPropertyChanged(nameof(StatusTitle));
        ModelUpdated?.Invoke(this, EventArgs.Empty);
    }
}
