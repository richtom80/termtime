using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Media;

namespace Termtime_Tray.Helpers;

/// <summary>x:Bind static functions for the Settings window.</summary>
public static class SettingsConverters
{
    public static string ProjectMappingText(string folder, string name) => $"{folder}  =>  {name}";

    public static Brush StatusBrush(bool healthy) => (Brush)Application.Current.Resources[
        healthy ? "SystemFillColorSuccessBrush" : "SystemFillColorCautionBrush"];

    public static Visibility VisibleIfSelected(int selected, int thisIndex) =>
        selected == thisIndex ? Visibility.Visible : Visibility.Collapsed;
}
