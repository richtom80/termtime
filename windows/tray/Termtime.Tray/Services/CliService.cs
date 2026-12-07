using System.Diagnostics;
using System.Text.Json;
using System.Text.Json.Serialization;
using System.Text.Json.Serialization.Metadata;
using Termtime_Tray.Models;

namespace Termtime_Tray.Services;

/// <summary>Result of one CLI invocation - combined stdout+stderr (trimmed), success flag, exit code.</summary>
public readonly record struct CliResult(bool Ok, string Output, int Code);

/// <summary>
/// Shells out to the bundled `termtime` CLI and nothing else - the tray never touches
/// ~/.termtime directly. Ports the PS1 tray's Invoke-Cli/Invoke-CliJson/Get-Summary/Get-Account/
/// Get-SiteProjects/Get-Entries/Get-Config.
/// </summary>
public sealed class CliService
{
    private readonly string _cliPath;

    public CliService() : this(ResolveCliPath())
    {
    }

    public CliService(string cliPath)
    {
        _cliPath = cliPath;
    }

    /// <summary>
    /// `TERMTIME_CLI` overrides everything (tests point this at their own command, same as the PS1).
    /// Otherwise looks for `bin\termtime.cmd` near the exe (installed layout: the exe sits a couple
    /// of folders under the install prefix, e.g. prefix\windows\tray\Termtime.Tray.exe), then falls
    /// back to the repo's own windows\termtime.cmd when run from a dev checkout's deeply-nested
    /// build output folder.
    /// </summary>
    private static string ResolveCliPath()
    {
        var env = Environment.GetEnvironmentVariable("TERMTIME_CLI");
        if (!string.IsNullOrEmpty(env)) return env;

        return PathResolver.FindNearExe(Path.Combine("bin", "termtime.cmd"))
            ?? PathResolver.FindNearExe(Path.Combine("windows", "termtime.cmd"))
            ?? Path.Combine(AppContext.BaseDirectory, "termtime.cmd");
    }

    /// <summary>Runs `termtime &lt;args&gt;`, optionally piping text on stdin - Invoke-Cli.</summary>
    public async Task<CliResult> RunAsync(IReadOnlyList<string> args, string? stdin = null, CancellationToken ct = default)
    {
        try
        {
            using var process = new Process
            {
                StartInfo = new ProcessStartInfo
                {
                    FileName = _cliPath,
                    UseShellExecute = false,
                    CreateNoWindow = true,
                    RedirectStandardOutput = true,
                    RedirectStandardError = true,
                    RedirectStandardInput = stdin is not null,
                },
            };
            foreach (var arg in args) process.StartInfo.ArgumentList.Add(arg);

            process.Start();
            if (stdin is not null)
            {
                await process.StandardInput.WriteAsync(stdin);
                process.StandardInput.Close();
            }

            var stdoutTask = process.StandardOutput.ReadToEndAsync(ct);
            var stderrTask = process.StandardError.ReadToEndAsync(ct);
            await process.WaitForExitAsync(ct);
            var combined = (await stdoutTask) + (await stderrTask);
            return new CliResult(process.ExitCode == 0, combined.Trim(), process.ExitCode);
        }
        catch (Exception ex)
        {
            return new CliResult(false, ex.Message, -1);
        }
    }

    /// <summary>Runs `termtime &lt;args&gt;` and parses its combined output as JSON - Invoke-CliJson.</summary>
    private async Task<T?> RunJsonAsync<T>(IReadOnlyList<string> args, Func<CliJsonContext, JsonTypeInfo<T>> typeInfoSelector, string? stdin = null, CancellationToken ct = default)
        where T : class
    {
        var r = await RunAsync(args, stdin, ct);
        if (!r.Ok || string.IsNullOrWhiteSpace(r.Output)) return null;
        try { return JsonSerializer.Deserialize(r.Output, typeInfoSelector(CliJsonContext.Default)); }
        catch (JsonException) { return null; }
    }

    /// <summary>`termtime summary` - Get-Summary. Unlike the other JSON calls, stderr is discarded
    /// rather than merged in, matching the PS1's `2>$null` on this one call.</summary>
    public async Task<Summary?> GetSummaryAsync(CancellationToken ct = default)
    {
        try
        {
            using var process = new Process
            {
                StartInfo = new ProcessStartInfo
                {
                    FileName = _cliPath,
                    UseShellExecute = false,
                    CreateNoWindow = true,
                    RedirectStandardOutput = true,
                    RedirectStandardError = true,
                },
            };
            process.StartInfo.ArgumentList.Add("summary");
            process.Start();
            var stdoutTask = process.StandardOutput.ReadToEndAsync(ct);
            _ = process.StandardError.ReadToEndAsync(ct); // discarded, as the PS1 does with 2>$null
            await process.WaitForExitAsync(ct);
            var json = (await stdoutTask).Trim();
            if (string.IsNullOrEmpty(json)) return null;
            return JsonSerializer.Deserialize(json, CliJsonContext.Default.Summary);
        }
        catch
        {
            return null;
        }
    }

    public Task<Account?> GetAccountAsync(CancellationToken ct = default) =>
        RunJsonAsync(["account"], c => c.Account, ct: ct);

    public Task<List<Entry>?> GetEntriesAsync(CancellationToken ct = default) =>
        RunJsonAsync(["entries", "--from", "2020-01-01", "--json"], c => c.ListEntry, ct: ct);

    /// <summary>`termtime config` (creates a starter file the first time) then `config --json` - Get-Config.</summary>
    public async Task<ConfigDraft?> GetConfigAsync(CancellationToken ct = default)
    {
        await RunAsync(["config"], ct: ct);
        return await RunJsonAsync(["config", "--json"], c => c.ConfigDraft, ct: ct);
    }

    public Task<CliResult> SetConfigAsync(string json, CancellationToken ct = default) =>
        RunAsync(["config", "--set-json"], json, ct);

    public Task<CliResult> SyncAsync(CancellationToken ct = default) => RunAsync(["sync"], ct: ct);

    public Task<CliResult> LoginAsync(string server, string token, CancellationToken ct = default) =>
        RunAsync(["login", "--server", server, "--token-stdin"], token, ct);

    public Task<CliResult> LogoutAsync(CancellationToken ct = default) => RunAsync(["logout"], ct: ct);

    public Task<CliResult> AddEntryAsync(string project, string duration, string note, DateOnly date, CancellationToken ct = default) =>
        RunAsync(["add", project, duration, "--note", note, "--date", date.ToString("yyyy-MM-dd")], ct: ct);

    public Task<CliResult> AdjustEntryAsync(string project, string duration, string note, DateOnly date, CancellationToken ct = default) =>
        RunAsync(["adjust", project, duration, "--note", note, "--date", date.ToString("yyyy-MM-dd")], ct: ct);

    public Task<CliResult> UndoEntryAsync(string shortId, string reason, CancellationToken ct = default) =>
        RunAsync(["entries", "--undo", shortId, "--note", reason], ct: ct);

    public Task<CliResult> ExportCsvAsync(string rangeFlag, string outputPath, CancellationToken ct = default) =>
        RunAsync(["csv", rangeFlag, "-o", outputPath], ct: ct);
}
