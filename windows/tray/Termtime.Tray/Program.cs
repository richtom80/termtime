using System.Text.Json;
using Termtime_Tray.Models;
using Termtime_Tray.Services;

namespace Termtime_Tray;

/// <summary>
/// Custom entry point (DISABLE_XAML_GENERATED_MAIN is set in the csproj) so --preview and
/// --preview-model can run - and the single-instance mutex check can happen - before any
/// window or TaskbarIcon is created. Mirrors the PS1 tray's early `-Preview`/`-PreviewModel`
/// returns and its "already running" mutex check, which both happen before any WinForms call.
/// </summary>
public static class Program
{
    [STAThread]
    private static void Main(string[] args)
    {
        if (TryRunCliMode(args)) return;

        using var mutex = new Mutex(initiallyOwned: true, name: "Local\\TermtimeTray", out var created);
        if (!created) return; // already running

        try
        {
            WinRT.ComWrappersSupport.InitializeComWrappers();
            Microsoft.UI.Xaml.Application.Start(_ =>
            {
                var context = new Microsoft.UI.Dispatching.DispatcherQueueSynchronizationContext(
                    Microsoft.UI.Dispatching.DispatcherQueue.GetForCurrentThread());
                SynchronizationContext.SetSynchronizationContext(context);
                new App();
            });
        }
        finally
        {
            mutex.ReleaseMutex();
        }
    }

    private static bool TryRunCliMode(string[] args)
    {
        if (args.Length == 0) return false;

        switch (args[0])
        {
            case "--preview":
                RunPreview();
                return true;
            case "--preview-model":
                RunPreviewModel(args);
                return true;
            default:
                return false;
        }
    }

    /// <summary>-Preview: prints the tooltip, then the menu's text lines, then exits.</summary>
    private static void RunPreview()
    {
        var cli = new CliService();
        var summary = cli.GetSummaryAsync().GetAwaiter().GetResult();
        Console.WriteLine(PanelPresenter.GetTooltip(summary));
        foreach (var line in PanelPresenter.GetMenuLines(summary)) Console.WriteLine(line);
    }

    /// <summary>-PreviewModel: prints the panel's full data model as JSON, then exits.</summary>
    private static void RunPreviewModel(string[] args)
    {
        var period = "today";
        List<string>? profilePaths = null;
        for (var i = 1; i < args.Length; i++)
        {
            if (args[i] == "--period" && i + 1 < args.Length) period = args[++i];
            else if (args[i] == "--profile-paths" && i + 1 < args.Length)
                profilePaths = args[++i].Split(',', StringSplitOptions.RemoveEmptyEntries).ToList();
        }

        var cli = new CliService();
        var summary = cli.GetSummaryAsync().GetAwaiter().GetResult();
        var account = cli.GetAccountAsync().GetAwaiter().GetResult();

        var hookScriptPath = PathResolver.FindNearExe(Path.Combine("shell", "termtime.ps1")) ?? "";
        var hook = new ShellHookService(hookScriptPath, profilePaths);

        var model = PanelPresenter.BuildPanelModel(summary, account, period, hook.IsHooked());
        Console.WriteLine(JsonSerializer.Serialize(model, CliJsonContext.Default.PanelModel));
    }
}
