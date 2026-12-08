using System.Diagnostics;
using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Controls;
using Termtime_Tray.Helpers;
using Termtime_Tray.ViewModels;
using Windows.Graphics;
using Windows.Storage.Pickers;

namespace Termtime_Tray;

/// <summary>Ports Show-SettingsForm's window shell. The 5 tabs' own logic lives in their view
/// models; this just wires NavigationView selection, the controls that need a Window (pickers,
/// the undo ContentDialog) and the two plain process launches.</summary>
public sealed partial class SettingsWindow : Window
{
    public SettingsViewModel ViewModel { get; }

    private static readonly SizeInt32 WindowSize = new(1180, 820);

    public SettingsWindow(SettingsViewModel viewModel)
    {
        ViewModel = viewModel;

        AppWindow.Resize(WindowSize);
        InitializeComponent();

        Title = "Termtime Settings";
        AppWindow.SetIcon("Assets/AppIcon.ico");

        NavView.SelectedItem = NavView.MenuItems[ViewModel.SelectedIndex];
        (AddTimeRadio.IsChecked, AdjustRadio.IsChecked) = ViewModel.Entries.IsAdjust ? (false, true) : (true, false);
        EntryDatePicker.MaxDate = DateTimeOffset.Now;

        // NavigationView's content area can be laid out against the window's pre-resize size if
        // the first layout pass races the AppWindow resize above; forcing a second resize once the
        // window is actually live clears that up.
        Activated += OnFirstActivated;
    }

    private void OnFirstActivated(object sender, WindowActivatedEventArgs e)
    {
        Activated -= OnFirstActivated;
        AppWindow.Resize(WindowSize);
    }

    private void NavView_SelectionChanged(NavigationView sender, NavigationViewSelectionChangedEventArgs args)
    {
        if (args.SelectedItem is NavigationViewItem { Tag: string tag } && int.TryParse(tag, out var index))
            ViewModel.SelectedIndex = index;
    }

    private async Task<string?> PickFolderTildePathAsync()
    {
        var picker = new FolderPicker();
        WinRT.Interop.InitializeWithWindow.Initialize(picker, WinRT.Interop.WindowNative.GetWindowHandle(this));
        var folder = await picker.PickSingleFolderAsync();
        return folder is null ? null : TimeFormat.ConvertToTildePath(folder.Path) ?? folder.Path;
    }

    private async void BrowseProjectFolder_Click(object sender, RoutedEventArgs e)
    {
        var tildePath = await PickFolderTildePathAsync();
        if (tildePath is null) return;
        var suggestedName = System.IO.Path.GetFileName(tildePath.TrimEnd('\\', '/'));
        ViewModel.Projects.SetFolderFromPicker(tildePath, suggestedName);
    }

    private async void AddRoot_Click(object sender, RoutedEventArgs e)
    {
        var tildePath = await PickFolderTildePathAsync();
        if (tildePath is not null) ViewModel.Projects.AddRoot(tildePath);
    }

    private void AddTimeRadio_Checked(object sender, RoutedEventArgs e) => ViewModel.Entries.IsAdjust = false;

    private void AdjustRadio_Checked(object sender, RoutedEventArgs e) => ViewModel.Entries.IsAdjust = true;

    private async void UndoSelected_Click(object sender, RoutedEventArgs e)
    {
        if (!ViewModel.Entries.CanUndoSelected()) return;
        var shortId = ViewModel.Entries.SelectedShortId;
        if (shortId is null) return;

        var reasonBox = new TextBox { PlaceholderText = "Reason for undoing this entry" };
        var dialog = new ContentDialog
        {
            XamlRoot = Content.XamlRoot,
            Title = "Undo entry",
            Content = reasonBox,
            PrimaryButtonText = "Undo",
            CloseButtonText = "Cancel",
            IsPrimaryButtonEnabled = false,
        };
        reasonBox.TextChanged += (_, _) => dialog.IsPrimaryButtonEnabled = reasonBox.Text.Trim().Length > 0;

        if (await dialog.ShowAsync() != ContentDialogResult.Primary) return;

        var result = await ViewModel.Entries.UndoAsync(shortId, reasonBox.Text.Trim());
        if (!result.Ok)
        {
            await new ContentDialog
            {
                XamlRoot = Content.XamlRoot,
                Title = "Couldn't undo that entry",
                Content = result.Output,
                CloseButtonText = "OK",
            }.ShowAsync();
        }
        await ViewModel.Entries.RefreshAsync();
    }

    private void OpenDataFolder_Click(object sender, RoutedEventArgs e)
    {
        var home = Environment.GetFolderPath(Environment.SpecialFolder.UserProfile);
        Process.Start(new ProcessStartInfo("explorer.exe", System.IO.Path.Combine(home, ".termtime")) { UseShellExecute = true });
    }

    private void EditSettingsFile_Click(object sender, RoutedEventArgs e)
    {
        var home = Environment.GetFolderPath(Environment.SpecialFolder.UserProfile);
        var configPath = System.IO.Path.Combine(home, ".termtime", "config.ini");
        Process.Start(new ProcessStartInfo("notepad.exe", $"\"{configPath}\"") { UseShellExecute = true });
    }
}
