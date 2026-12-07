using System.Diagnostics;
using System.Runtime.InteropServices;
using Microsoft.UI.Windowing;
using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Controls;
using Termtime_Tray.Services;
using Termtime_Tray.ViewModels;
using Windows.Graphics;
using Windows.Storage.Pickers;

namespace Termtime_Tray;

/// <summary>
/// The tray popup - borderless, no taskbar entry, closes itself when it loses focus. Ports the
/// PS1 tray's $form (Show-Flyout/Render-Flyout): reused across opens (Hide/Show, not
/// re-created), sized to its content and anchored near the cursor once per open.
/// </summary>
public sealed partial class FlyoutWindow : Window
{
    private const int WidthDip = 380;
    private const int MinHeightDip = 120;
    private const int MaxHeightDip = 640;

    private static readonly Dictionary<string, (string Flag, string Stem)> ExportRanges = new()
    {
        ["this-week"] = ("--week", "this-week"),
        ["last-week"] = ("--last-week", "last-week"),
        ["this-month"] = ("--month", "this-month"),
        ["last-month"] = ("--last-month", "last-month"),
    };

    public PanelViewModel ViewModel { get; }

    /// <summary>Carries the tab name to pre-select ("Tracking" from the setup InfoBar's link),
    /// or null for the default tab (the footer's own Settings button).</summary>
    public event EventHandler<string?>? SettingsRequested;

    public event EventHandler? QuitRequested;

    private FlyoutAnchor _anchor;

    public FlyoutWindow(PanelViewModel viewModel)
    {
        ViewModel = viewModel;
        InitializeComponent();

        AppWindow.SetIcon("Assets/AppIcon.ico");
        AppWindow.IsShownInSwitchers = false;
        AppWindow.SetPresenter(OverlappedPresenter.CreateForContextMenu());

        Activated += OnActivated;
        ViewModel.SettingsRequested += (_, _) => SettingsRequested?.Invoke(this, null);
        ViewModel.QuitRequested += (_, _) => QuitRequested?.Invoke(this, EventArgs.Empty);
        ViewModel.ModelUpdated += (_, _) => ResizeToContent();
    }

    /// <summary>Show-Flyout: refresh from the CLI, anchor near the cursor (once, for this open
    /// session), then size/position/show.</summary>
    public async void ShowAt()
    {
        await ViewModel.RefreshAsync(); // fires ModelUpdated, but we're not visible yet - sized explicitly below
        SyncSelectorToPeriod();

        var scale = GetScale();
        var widthPx = (int)Math.Round(WidthDip * scale);
        var heightPx = MeasureHeightPx(scale);
        _anchor = FlyoutPlacement.GetAnchor(widthPx, heightPx);

        var pos = _anchor.PositionFor(heightPx);
        AppWindow.MoveAndResize(new RectInt32(pos.X, pos.Y, widthPx, heightPx));
        AppWindow.Show();
    }

    private void OnActivated(object sender, WindowActivatedEventArgs e)
    {
        if (e.WindowActivationState == WindowActivationState.Deactivated)
        {
            AppWindow.Hide();
        }
    }

    /// <summary>
    /// Re-measures the content (period switch, sync, etc. while already open) and resizes to
    /// match, keeping this open session's anchor fixed - only ShowAt's initial call consults the
    /// cursor. Recomputing the anchor from the cursor on every content change instead made the
    /// flyout jump to wherever you'd just clicked inside it.
    /// </summary>
    private void ResizeToContent()
    {
        if (!AppWindow.IsVisible) return; // ShowAt handles the initial sizing itself
        var scale = GetScale();
        var widthPx = (int)Math.Round(WidthDip * scale);
        var heightPx = MeasureHeightPx(scale);
        var pos = _anchor.PositionFor(heightPx);
        AppWindow.MoveAndResize(new RectInt32(pos.X, pos.Y, widthPx, heightPx));
    }

    /// <summary>Measures the content at an unconstrained height to find its natural size. A plain
    /// SizeChanged handler can't do this: once the window is already its current size, the
    /// content is stretched/clipped to fit it, so ActualHeight just reports that same size back
    /// instead of what the content actually wants.</summary>
    private int MeasureHeightPx(double scale)
    {
        RootBorder.Measure(new Windows.Foundation.Size(WidthDip, double.PositiveInfinity));
        var heightDip = Math.Clamp(RootBorder.DesiredSize.Height, MinHeightDip, MaxHeightDip);
        return (int)Math.Round(heightDip * scale);
    }

    private double GetScale() => GetDpiForWindow(WinRT.Interop.WindowNative.GetWindowHandle(this)) / 96.0;

    [DllImport("user32.dll")]
    private static extern uint GetDpiForWindow(nint hwnd);

    private void SyncSelectorToPeriod()
    {
        var index = ViewModel.Period switch { "week" => 1, "month" => 2, _ => 0 };
        if (PeriodSelector.Items.Count > index) PeriodSelector.SelectedItem = PeriodSelector.Items[index];
    }

    private void PeriodSelector_SelectionChanged(SelectorBar sender, SelectorBarSelectionChangedEventArgs args)
    {
        var period = sender.Items.IndexOf(sender.SelectedItem) switch { 1 => "week", 2 => "month", _ => "today" };
        ViewModel.SetPeriodCommand.Execute(period);
    }

    private void SetupButton_Click(object sender, RoutedEventArgs e) =>
        SettingsRequested?.Invoke(this, "Tracking");

    private async void ExportMenuItem_Click(object sender, RoutedEventArgs e)
    {
        var (flag, stem) = ExportRanges[(string)((MenuFlyoutItem)sender).Tag];

        var picker = new FileSavePicker { SuggestedFileName = $"termtime-{stem}" };
        picker.FileTypeChoices.Add("CSV", new List<string> { ".csv" });
        WinRT.Interop.InitializeWithWindow.Initialize(picker, WinRT.Interop.WindowNative.GetWindowHandle(this));

        var file = await picker.PickSaveFileAsync();
        if (file is null) return;

        var r = await ViewModel.ExportCsvAsync(flag, file.Path);
        ViewModel.LastError = r.Ok ? null : r.Output;
        if (r.Ok) Process.Start(new ProcessStartInfo("explorer.exe", $"/select,\"{file.Path}\"") { UseShellExecute = true });
    }
}
