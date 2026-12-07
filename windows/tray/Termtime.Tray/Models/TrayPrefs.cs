using System.Text.Json.Serialization;

namespace Termtime_Tray.Models;

/// <summary>The handful of tray-app-level settings the PS1 tray kept in
/// ~/.termtime/tray-settings.json (separate from the CLI's own config.ini) - menu bar display
/// style, the icon/tooltip refresh interval, and whether to auto-sync periodically.</summary>
public sealed class TrayPrefs
{
    [JsonPropertyName("menuBarStyle")]
    public string MenuBarStyle { get; set; } = "total";

    [JsonPropertyName("refreshSeconds")]
    public int RefreshSeconds { get; set; } = 30;

    [JsonPropertyName("autoSync")]
    public bool AutoSync { get; set; } = true;
}
