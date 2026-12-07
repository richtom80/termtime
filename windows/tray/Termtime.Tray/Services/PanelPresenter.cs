using Termtime_Tray.Helpers;
using Termtime_Tray.Models;

namespace Termtime_Tray.Services;

/// <summary>
/// Builds the flyout's plain-data model and the tray's menu/tooltip text from the CLI's summary
/// and account JSON - ports the PS1 tray's Get-PanelModel/Get-Tooltip/Get-MenuModel so the real
/// flyout and the headless --preview/--preview-model CLI modes share exactly the same logic.
/// </summary>
public static class PanelPresenter
{
    private static double SumSeconds(IReadOnlyList<ProjectTotal>? rows) =>
        rows is null ? 0 : rows.Sum(r => r.Seconds);

    /// <summary>Get-Tooltip.</summary>
    public static string GetTooltip(Summary? summary)
    {
        if (summary is null) return "Termtime";
        var t = $"Termtime {TimeFormat.FormatHm(SumSeconds(summary.Today))} today";
        if (summary.Active) t += " (tracking)";
        return t;
    }

    /// <summary>Get-MenuModel, flattened to the text lines -Preview/--preview print (kind is unused by callers).</summary>
    public static List<string> GetMenuLines(Summary? summary)
    {
        if (summary is null) return ["Termtime: could not read your time (is Python installed?)"];

        var lines = new List<string>
        {
            $"Today   {TimeFormat.FormatHm(SumSeconds(summary.Today))}",
        };
        foreach (var p in summary.Today.Take(8))
        {
            lines.Add($"   {p.Name}   {TimeFormat.FormatHm(p.Seconds)}");
        }
        if (summary.Today.Count == 0) lines.Add("   nothing recorded yet");
        lines.Add($"This week   {TimeFormat.FormatHm(SumSeconds(summary.Week))}");
        lines.Add($"This month   {TimeFormat.FormatHm(SumSeconds(summary.Month))}");
        if (!string.IsNullOrEmpty(summary.CurrentProject)) lines.Add($"Now: {summary.CurrentProject}");
        if (!summary.LogExists) lines.Add("No activity yet: open a new PowerShell or cmd window");
        return lines;
    }

    /// <summary>Get-PanelModel: everything the flyout shows, as one plain-data model.</summary>
    public static PanelModel BuildPanelModel(Summary? summary, Account? account, string period, bool hookInstalled)
    {
        IReadOnlyList<ProjectTotal> rows = period switch
        {
            "week" => summary?.Week ?? [],
            "month" => summary?.Month ?? [],
            _ => summary?.Today ?? [],
        };
        var total = SumSeconds(rows);

        var barRows = rows.Take(12).Select(r => new PanelRow
        {
            Name = r.Name,
            Seconds = r.Seconds,
            Text = TimeFormat.FormatHm(r.Seconds),
            Pct = total > 0 ? r.Seconds / total : 0,
        }).ToList();

        var (syncText, syncHealthy) = TimeFormat.GetSyncDescription(account);

        return new PanelModel
        {
            Active = summary?.Active ?? false,
            CurrentProject = summary?.CurrentProject,
            CurrentFolder = summary?.CurrentFolder is { } f ? TimeFormat.ConvertToTildePath(f) : null,
            TodayText = TimeFormat.FormatHm(SumSeconds(summary?.Today)),
            HookInstalled = hookInstalled,
            LogExists = summary?.LogExists ?? false,
            Period = period,
            Rows = barRows,
            TotalText = TimeFormat.FormatHm(total),
            HasRows = barRows.Count > 0,
            Connected = account?.Connected ?? false,
            SyncText = syncText,
            SyncHealthy = syncHealthy,
        };
    }
}
