using System.Text.Json;
using Termtime_Tray.Models;

namespace Termtime_Tray.Services;

/// <summary>Reads/writes ~/.termtime/tray-settings.json - ports the PS1 tray's
/// Get-TrayPrefs/Save-TrayPrefs, including its per-key merge over defaults (so an older prefs
/// file missing a newer key still gets that key's default instead of 0/false/null).</summary>
public sealed class TrayPrefsService
{
    private static readonly string PrefsPath = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".termtime", "tray-settings.json");

    public TrayPrefs Load()
    {
        var prefs = new TrayPrefs();
        if (!File.Exists(PrefsPath)) return prefs;

        try
        {
            using var doc = JsonDocument.Parse(File.ReadAllText(PrefsPath));
            var root = doc.RootElement;
            if (root.TryGetProperty("menuBarStyle", out var style) && style.ValueKind == JsonValueKind.String)
                prefs.MenuBarStyle = style.GetString()!;
            if (root.TryGetProperty("refreshSeconds", out var refresh) && refresh.TryGetInt32(out var seconds))
                prefs.RefreshSeconds = seconds;
            if (root.TryGetProperty("autoSync", out var autoSync) &&
                (autoSync.ValueKind == JsonValueKind.True || autoSync.ValueKind == JsonValueKind.False))
                prefs.AutoSync = autoSync.GetBoolean();
        }
        catch (JsonException)
        {
            // malformed prefs file - fall back to defaults, same as the PS1's empty catch
        }
        return prefs;
    }

    public void Save(TrayPrefs prefs)
    {
        var dir = Path.GetDirectoryName(PrefsPath)!;
        Directory.CreateDirectory(dir);
        File.WriteAllText(PrefsPath, JsonSerializer.Serialize(prefs, CliJsonContext.Default.TrayPrefs));
    }
}
