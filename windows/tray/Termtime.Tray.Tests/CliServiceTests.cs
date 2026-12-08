using Termtime_Tray.Services;
using Xunit;

namespace Termtime_Tray.Tests;

/// <summary>Exercises CliService against a fake "termtime" - a batch file standing in for the
/// real CLI, matching tests/test_windows_tray.py's approach on the Python side.</summary>
public class CliServiceTests : IDisposable
{
    private readonly string _dir;
    private readonly string _cliPath;

    public CliServiceTests()
    {
        _dir = Directory.CreateTempSubdirectory("termtime-tests-").FullName;
        _cliPath = Path.Combine(_dir, "tt.cmd");
    }

    public void Dispose() => Directory.Delete(_dir, recursive: true);

    private void WriteCli(string batchBody) => File.WriteAllText(_cliPath, "@echo off\r\n" + batchBody);

    [Fact]
    public async Task RunAsync_captures_stdout_and_a_zero_exit_code()
    {
        WriteCli("echo hello\r\n");
        var cli = new CliService(_cliPath);
        var r = await cli.RunAsync(["whoami"]);
        Assert.True(r.Ok);
        Assert.Equal(0, r.Code);
        Assert.Equal("hello", r.Output);
    }

    [Fact]
    public async Task RunAsync_reports_a_nonzero_exit_code_as_not_ok()
    {
        WriteCli("exit /b 1\r\n");
        var cli = new CliService(_cliPath);
        var r = await cli.RunAsync(["whoami"]);
        Assert.False(r.Ok);
        Assert.Equal(1, r.Code);
    }

    [Fact]
    public async Task RunAsync_passes_arguments_through()
    {
        WriteCli("echo %1 %2\r\n");
        var cli = new CliService(_cliPath);
        var r = await cli.RunAsync(["add", "acme"]);
        Assert.Equal("add acme", r.Output);
    }

    [Fact]
    public async Task RunAsync_pipes_stdin_when_given()
    {
        WriteCli("findstr .\r\n");   // batch has no "cat"; findstr echoes stdin lines back
        var cli = new CliService(_cliPath);
        var r = await cli.RunAsync(["login", "--token-stdin"], stdin: "secret-token\n");
        Assert.Equal("secret-token", r.Output);
    }

    [Fact]
    public async Task GetSummaryAsync_parses_the_cli_json()
    {
        WriteCli("""echo {"log_exists":true,"active":true,"current_project":"Acme","today":[{"name":"Acme","seconds":60}],"week":[],"month":[]}""" + "\r\n");
        var cli = new CliService(_cliPath);
        var summary = await cli.GetSummaryAsync();
        Assert.NotNull(summary);
        Assert.True(summary!.Active);
        Assert.Equal("Acme", summary.CurrentProject);
        Assert.Single(summary.Today);
        Assert.Equal(60, summary.Today[0].Seconds);
    }

    [Fact]
    public async Task GetSummaryAsync_returns_null_on_empty_output()
    {
        WriteCli("rem nothing\r\n");
        var cli = new CliService(_cliPath);
        Assert.Null(await cli.GetSummaryAsync());
    }

    [Fact]
    public async Task GetSummaryAsync_returns_null_on_invalid_json()
    {
        WriteCli("echo not json\r\n");
        var cli = new CliService(_cliPath);
        Assert.Null(await cli.GetSummaryAsync());
    }

    [Fact]
    public async Task GetAccountAsync_parses_connection_state()
    {
        WriteCli("""echo {"connected":true,"server":"https://example.test","last_status":"ok"}""" + "\r\n");
        var cli = new CliService(_cliPath);
        var account = await cli.GetAccountAsync();
        Assert.NotNull(account);
        Assert.True(account!.Connected);
        Assert.Equal("https://example.test", account.Server);
    }

    [Fact]
    public async Task AddEntryAsync_passes_project_duration_note_and_date()
    {
        WriteCli("echo %*\r\n");
        var cli = new CliService(_cliPath);
        var r = await cli.AddEntryAsync("Acme", "1h30m", "catch-up", new DateOnly(2026, 3, 5));
        Assert.Contains("add", r.Output);
        Assert.Contains("Acme", r.Output);
        Assert.Contains("1h30m", r.Output);
        Assert.Contains("--note", r.Output);
        Assert.Contains("catch-up", r.Output);
        Assert.Contains("--date", r.Output);
        Assert.Contains("2026-03-05", r.Output);
    }

    [Fact]
    public async Task UndoEntryAsync_passes_the_short_id_and_reason()
    {
        WriteCli("echo %*\r\n");
        var cli = new CliService(_cliPath);
        var r = await cli.UndoEntryAsync("ab12", "wrong day");
        Assert.Contains("entries", r.Output);
        Assert.Contains("--undo", r.Output);
        Assert.Contains("ab12", r.Output);
        Assert.Contains("--note", r.Output);
        Assert.Contains("wrong", r.Output);
        Assert.Contains("day", r.Output);
    }
}
