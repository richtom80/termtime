using System.Text.Json.Serialization;

namespace Termtime_Tray.Models;

/// <summary>
/// One project's row in the panel's project list for the selected period.
/// Field names/casing match the PS1 tray's Get-PanelModel exactly, since
/// `--preview-model`'s JSON output is a drop-in replacement for `-PreviewModel`.
/// </summary>
public sealed class PanelRow
{
    [JsonPropertyName("name")]
    public string Name { get; set; } = "";

    [JsonPropertyName("seconds")]
    public double Seconds { get; set; }

    [JsonPropertyName("text")]
    public string Text { get; set; } = "";

    [JsonPropertyName("pct")]
    public double Pct { get; set; }
}

/// <summary>
/// Everything the flyout panel shows, as one plain-data model - mirrors the PS1 tray's
/// Get-PanelModel field-for-field so `--preview-model`'s JSON output matches `-PreviewModel`'s.
/// </summary>
public sealed class PanelModel
{
    [JsonPropertyName("active")]
    public bool Active { get; set; }

    [JsonPropertyName("currentProject")]
    public string? CurrentProject { get; set; }

    [JsonPropertyName("currentFolder")]
    public string? CurrentFolder { get; set; }

    [JsonPropertyName("todayText")]
    public string TodayText { get; set; } = "";

    [JsonPropertyName("hookInstalled")]
    public bool HookInstalled { get; set; }

    [JsonPropertyName("logExists")]
    public bool LogExists { get; set; }

    [JsonPropertyName("period")]
    public string Period { get; set; } = "today";

    [JsonPropertyName("rows")]
    public List<PanelRow> Rows { get; set; } = [];

    [JsonPropertyName("totalText")]
    public string TotalText { get; set; } = "";

    [JsonPropertyName("hasRows")]
    public bool HasRows { get; set; }

    [JsonPropertyName("connected")]
    public bool Connected { get; set; }

    [JsonPropertyName("syncText")]
    public string SyncText { get; set; } = "";

    [JsonPropertyName("syncHealthy")]
    public bool SyncHealthy { get; set; }
}
