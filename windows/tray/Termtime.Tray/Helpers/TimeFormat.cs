namespace Termtime_Tray.Helpers;

/// <summary>
/// Pure, UI-free formatting helpers ported from the PS1 tray's Format-Hm/Format-RelativeTime/
/// Get-SyncDescription/ConvertTo-TildePath. Kept free of any WinUI dependency so they stay
/// unit-testable and so --preview/--preview-model can run before any window exists.
/// </summary>
public static class TimeFormat
{
    /// <summary>Formats a duration in seconds as "H:MM" - Format-Hm. Uses banker's rounding (ToEven),
    /// matching PowerShell's [math]::Round default - the same as .NET's Math.Round default.</summary>
    public static string FormatHm(double seconds)
    {
        var m = (int)Math.Round(seconds / 60);
        return $"{m / 60}:{m % 60:00}";
    }

    /// <summary>Formats a Unix epoch as "just now" / "5 minutes ago" / etc. - Format-RelativeTime.</summary>
    public static string? FormatRelativeTime(long? epoch, DateTimeOffset? now = null)
    {
        if (epoch is null) return null;
        var delta = (now ?? DateTimeOffset.UtcNow).ToUnixTimeSeconds() - epoch.Value;
        if (delta < 45) return "just now";
        if (delta < 90) return "1 minute ago";
        if (delta < 45 * 60) return $"{Round(delta / 60.0)} minutes ago";
        if (delta < 90 * 60) return "1 hour ago";
        if (delta < 22 * 3600) return $"{Round(delta / 3600.0)} hours ago";
        if (delta < 36 * 3600) return "yesterday";
        if (delta < 25 * 24 * 3600) return $"{Round(delta / (24.0 * 3600))} days ago";
        return $"{Round(delta / (30.0 * 24 * 3600))} months ago";
    }

    private static long Round(double value) => (long)Math.Round(value);

    /// <summary>One line describing the web account's sync state, and whether it's healthy - Get-SyncDescription.</summary>
    public static (string Text, bool Healthy) GetSyncDescription(Models.Account? account, DateTimeOffset? now = null)
    {
        if (account is null || !account.Connected) return ("Not connected", true);
        var when = FormatRelativeTime(account.LastSync, now);
        return account.LastStatus switch
        {
            "auth" => ("Token rejected. Add this PC again from Devices on the website.", false),
            "offline" => ($"Offline, will retry.{(when is null ? "" : $" Last synced {when}.")}", false),
            "ok" => ($"Synced {when ?? "just now"}", true),
            _ => ("Not synced yet", true),
        };
    }

    /// <summary>Shortens a path under the home folder to "~\...", preserving the original separator - ConvertTo-TildePath.</summary>
    public static string? ConvertToTildePath(string? path)
    {
        if (string.IsNullOrEmpty(path)) return path;
        var home = Environment.GetFolderPath(Environment.SpecialFolder.UserProfile);
        if (string.Equals(path, home, StringComparison.OrdinalIgnoreCase)) return "~";
        var prefix = home + Path.DirectorySeparatorChar;
        if (path.StartsWith(prefix, StringComparison.OrdinalIgnoreCase)) return "~" + path[home.Length..];
        return path;
    }
}
