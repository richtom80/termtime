using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Controls;
using Microsoft.UI.Xaml.Data;
using Microsoft.UI.Xaml.Input;
using Microsoft.UI.Xaml.Media;
using Microsoft.UI.Xaml.Navigation;
using Termtime_Tray.Services;
using Termtime_Tray.ViewModels;

// To learn more about WinUI, the WinUI project structure,
// and more about our project templates, see: http://aka.ms/winui-project-info.

namespace Termtime_Tray;

/// <summary>
/// Provides application-specific behavior to supplement the default Application class.
/// </summary>
public partial class App : Application
{
    /// <summary>
    /// The main application window. Use <c>App.Window</c> from any class that needs
    /// the window reference (for dialogs, pickers, interop, etc.).
    /// </summary>
    public static Window Window { get; private set; } = null!;

    /// <summary>
    /// The UI thread dispatcher. Use <c>App.DispatcherQueue</c> to marshal calls
    /// to the UI thread. Fully qualified to avoid CS0104 ambiguity with
    /// <see cref="Windows.System.DispatcherQueue"/>.
    /// </summary>
    public static Microsoft.UI.Dispatching.DispatcherQueue DispatcherQueue { get; private set; } = null!;

    /// <summary>
    /// The native window handle (HWND). Use for file pickers,
    /// <c>DataTransferManager</c>, and any WinRT interop that requires
    /// <c>InitializeWithWindow</c>.
    /// </summary>
    public static nint WindowHandle =>
        WinRT.Interop.WindowNative.GetWindowHandle(Window);

    /// <summary>
    /// Initializes the singleton application object.
    /// </summary>
    public App()
    {
        InitializeComponent();
        UnhandledException += (_, e) =>
        {
            try { File.AppendAllText(Path.Combine(Path.GetTempPath(), "termtime-debug.log"), $"[{DateTime.Now:O}] UNHANDLED: {e.Exception}\n"); } catch { }
        };
    }

    private static TrayService? _tray;
    private static CliService _cli = null!;
    private static TrayPrefsService _prefsService = null!;
    private static ShellHookService _shellHook = null!;
    private static LaunchAtLoginService _launchAtLogin = null!;
    private static SettingsWindow? _settingsWindow;

    /// <summary>
    /// Invoked when the application is launched.
    /// </summary>
    /// <param name="args">Details about the launch request and process.</param>
    protected override void OnLaunched(Microsoft.UI.Xaml.LaunchActivatedEventArgs args)
    {
        DispatcherQueue = Microsoft.UI.Dispatching.DispatcherQueue.GetForCurrentThread();

        _cli = new CliService();
        var hookScriptPath = PathResolver.FindNearExe(Path.Combine("shell", "termtime.ps1")) ?? "";
        _shellHook = new ShellHookService(hookScriptPath);
        _prefsService = new TrayPrefsService();
        _launchAtLogin = new LaunchAtLoginService();

        var panelViewModel = new PanelViewModel(_cli, _shellHook);
        var flyout = new FlyoutWindow(panelViewModel);
        Window = flyout;

        _tray = new TrayService(_cli, _prefsService);
        _tray.OpenRequested += (_, _) => flyout.ShowAt();
        _tray.QuitRequested += (_, _) => ExitApp();
        flyout.SettingsRequested += async (_, tab) => await OpenSettingsAsync(tab);
        flyout.QuitRequested += (_, _) => ExitApp();
    }

    /// <summary>Show-SettingsForm's singleton-window guard: Activate the existing window
    /// (switched to the requested tab) instead of opening a second one.</summary>
    private static async Task OpenSettingsAsync(string? selectTab)
    {
        var debugLog = Path.Combine(Path.GetTempPath(), "termtime-debug.log");
        try
        {
            File.AppendAllText(debugLog, $"[{DateTime.Now:O}] OpenSettingsAsync start, thread={Environment.CurrentManagedThreadId}\n");
            if (_settingsWindow is not null)
            {
                if (selectTab is not null) _settingsWindow.ViewModel.SelectedIndex = SettingsViewModel.IndexForTab(selectTab);
                _settingsWindow.Activate();
                return;
            }

            var vm = await SettingsViewModel.CreateAsync(_cli, _prefsService, _tray!, _shellHook, _launchAtLogin, selectTab);
            File.AppendAllText(debugLog, $"[{DateTime.Now:O}] vm created, thread={Environment.CurrentManagedThreadId}\n");
            _settingsWindow = new SettingsWindow(vm);
            File.AppendAllText(debugLog, $"[{DateTime.Now:O}] window created\n");
            _settingsWindow.Closed += (_, _) => _settingsWindow = null;
            _settingsWindow.Activate();
            File.AppendAllText(debugLog, $"[{DateTime.Now:O}] window activated\n");
        }
        catch (Exception ex)
        {
            File.AppendAllText(debugLog, $"[{DateTime.Now:O}] EXCEPTION: {ex}\n");
        }
    }

    /// <summary>Quit Termtime: ports the tray context menu's/flyout's quit - hide+dispose the
    /// tray icon before exiting, same as the PS1's `$ni.Visible = $false; $ni.Dispose()`.</summary>
    private static void ExitApp()
    {
        _tray?.Dispose();
        Microsoft.UI.Xaml.Application.Current.Exit();
    }
}
