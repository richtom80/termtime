using System.Text;

namespace Termtime_Tray.Services;

/// <summary>
/// Hooks/unhooks the user's PowerShell profiles so new shells start tracking - ports the PS1
/// tray's Get-ProfileTargets/Test-ProfileHooked/Add-ProfileHook/Remove-ProfileHook verbatim
/// (same marker line, same two profile paths, same backup-once rule).
/// </summary>
public sealed class ShellHookService
{
    private const string Marker = "# termtime";

    private readonly IReadOnlyList<string>? _profilePathsOverride;
    private readonly string _hookScriptPath;

    /// <param name="profilePathsOverride">Overrides which profile files count as "hooked" - the
    /// `--profile-paths` CLI switch's equivalent of the PS1's -ProfilePaths test parameter.</param>
    /// <param name="hookScriptPath">Path to shell/termtime.ps1, dot-sourced by the hook line.</param>
    public ShellHookService(string hookScriptPath, IReadOnlyList<string>? profilePathsOverride = null)
    {
        _hookScriptPath = hookScriptPath;
        _profilePathsOverride = profilePathsOverride;
    }

    /// <summary>Get-ProfileTargets.</summary>
    public IReadOnlyList<string> GetProfileTargets()
    {
        if (_profilePathsOverride is { Count: > 0 }) return _profilePathsOverride;

        var docs = Environment.GetFolderPath(Environment.SpecialFolder.MyDocuments);
        var files = new List<string> { Path.Combine(docs, "WindowsPowerShell", "profile.ps1") };
        if (CommandExists("pwsh") || Directory.Exists(Path.Combine(docs, "PowerShell")))
        {
            files.Add(Path.Combine(docs, "PowerShell", "profile.ps1"));
        }
        return files;
    }

    /// <summary>Test-ProfileHooked.</summary>
    public bool IsHooked()
    {
        foreach (var path in GetProfileTargets())
        {
            if (File.Exists(path) && File.ReadLines(path).Any(line => line.TrimEnd().EndsWith(Marker)))
            {
                return true;
            }
        }
        return false;
    }

    /// <summary>Appends the hook line to every profile that doesn't have it yet - Add-ProfileHook.</summary>
    public void AddHook()
    {
        var hookPath = _hookScriptPath.Replace("'", "''");
        foreach (var path in GetProfileTargets())
        {
            var dir = Path.GetDirectoryName(path);
            if (!string.IsNullOrEmpty(dir)) Directory.CreateDirectory(dir);

            var existing = File.Exists(path) ? File.ReadAllText(path) : null;
            if (existing is not null && existing.Split('\n').Any(line => line.TrimEnd('\r', ' ', '\t').EndsWith(Marker)))
            {
                continue; // already there
            }

            var backupPath = path + ".termtime-backup";
            if (existing is not null && !File.Exists(backupPath)) File.Copy(path, backupPath);

            var text = existing is not null ? existing.TrimEnd() + "\n" : "";
            text += $". '{hookPath}'  {Marker}\n";
            File.WriteAllText(path, text, new UTF8Encoding(false));
        }
    }

    /// <summary>Removes only the lines Termtime added, from every profile - Remove-ProfileHook.</summary>
    public void RemoveHook()
    {
        foreach (var path in GetProfileTargets())
        {
            if (!File.Exists(path)) continue;
            var keep = File.ReadAllLines(path).Where(line => !line.TrimEnd().EndsWith(Marker)).ToArray();
            var text = keep.Length > 0 ? string.Join("\n", keep) + "\n" : "";
            File.WriteAllText(path, text, new UTF8Encoding(false));
        }
    }

    /// <summary>Get-Command &lt;name&gt; -ErrorAction SilentlyContinue, approximated via PATH scanning.</summary>
    internal static bool CommandExists(string name)
    {
        var path = Environment.GetEnvironmentVariable("PATH") ?? "";
        var extensions = (Environment.GetEnvironmentVariable("PATHEXT") ?? ".COM;.EXE;.BAT;.CMD").Split(';');
        foreach (var dir in path.Split(Path.PathSeparator))
        {
            if (string.IsNullOrWhiteSpace(dir)) continue;
            foreach (var ext in extensions)
            {
                try
                {
                    if (File.Exists(Path.Combine(dir, name + ext))) return true;
                }
                catch (ArgumentException)
                {
                    // malformed PATH entry - skip it, same as Get-Command would
                }
            }
        }
        return false;
    }
}
