namespace Termtime_Tray.Services;

/// <summary>Finds a file by walking up from the exe's own directory - the installed layout
/// puts the exe a couple of folders under the install prefix (prefix\windows\tray\Termtime.Tray.exe),
/// so a relative path like "bin\termtime.cmd" or "shell\termtime.ps1" is found a few levels up.</summary>
internal static class PathResolver
{
    public static string? FindNearExe(string relativePath)
    {
        for (var dir = new DirectoryInfo(AppContext.BaseDirectory); dir is not null; dir = dir.Parent)
        {
            var candidate = Path.Combine(dir.FullName, relativePath);
            if (File.Exists(candidate)) return candidate;
        }
        return null;
    }
}
