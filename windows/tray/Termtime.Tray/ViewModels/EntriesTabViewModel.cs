using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray.ViewModels;

/// <summary>Ports Build-EntriesTab: add/adjust time, and the entry history with undo. The undo
/// confirmation/reason prompt is a ContentDialog owned by the view (it needs a XamlRoot); this
/// just runs the CLI call once a reason is given.</summary>
public sealed partial class EntriesTabViewModel : ObservableObject
{
    private readonly CliService _cli;
    private List<Entry> _entries = [];

    public ObservableCollection<string> HistoryLines { get; } = [];

    [ObservableProperty]
    public partial bool IsAdjust { get; set; }

    [ObservableProperty]
    public partial string Project { get; set; } = "";

    [ObservableProperty]
    public partial DateTimeOffset Date { get; set; } = DateTimeOffset.Now;

    [ObservableProperty]
    public partial string Duration { get; set; } = "";

    [ObservableProperty]
    public partial string Note { get; set; } = "";

    [ObservableProperty]
    public partial string? StatusText { get; set; }

    [ObservableProperty]
    public partial int SelectedIndex { get; set; } = -1;

    public EntriesTabViewModel(CliService cli) => _cli = cli;

    public async Task RefreshAsync()
    {
        _entries = await _cli.GetEntriesAsync() ?? [];
        HistoryLines.Clear();
        foreach (var e in _entries)
        {
            var sign = e.Minutes < 0 ? '-' : '+';
            var mins = Math.Abs(e.Minutes);
            var timeText = $"{sign}{mins / 60}:{mins % 60:D2}";
            var undone = e.Reversed ? " (undone)" : "";
            HistoryLines.Add($"{e.WorkDate}  {e.Project}  {timeText}  {e.Kind}  {e.Status}  {e.Note}{undone}");
        }
    }

    [RelayCommand]
    private async Task SaveAsync()
    {
        var project = Project.Trim();
        var dur = Duration.Trim();
        var note = Note.Trim();
        if (project.Length == 0 || dur.Length == 0 || note.Length == 0)
        {
            StatusText = "Project, time and note are all required.";
            return;
        }

        var date = DateOnly.FromDateTime(Date.Date);
        var r = IsAdjust
            ? await _cli.AdjustEntryAsync(project, dur, note, date)
            : await _cli.AddEntryAsync(project, dur, note, date);

        if (r.Ok)
        {
            StatusText = null;
            Duration = "";
            Note = "";
            await RefreshAsync();
        }
        else
        {
            StatusText = r.Output;
        }
    }

    public bool CanUndoSelected()
    {
        if (SelectedIndex < 0 || SelectedIndex >= _entries.Count) return false;
        var e = _entries[SelectedIndex];
        return e.Kind != "reversal" && !e.Reversed && !e.Status.StartsWith("rejected");
    }

    public string? SelectedShortId => SelectedIndex >= 0 && SelectedIndex < _entries.Count ? _entries[SelectedIndex].ShortId : null;

    public Task<CliResult> UndoAsync(string shortId, string reason) => _cli.UndoEntryAsync(shortId, reason);
}
