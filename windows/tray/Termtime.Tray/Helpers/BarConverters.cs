using Microsoft.UI.Xaml;
using Microsoft.UI.Xaml.Controls;
using Microsoft.UI.Xaml.Media;

namespace Termtime_Tray.Helpers;

/// <summary>
/// x:Bind static functions (preferred over IValueConverter) for the project-row percentage bar:
/// a two-column Grid whose column widths are the project's share of the period's total and the
/// remainder, replacing the PS1's custom-painted rounded-rect bar.
/// </summary>
public static class BarConverters
{
    public static GridLength Star(double pct) => new(Clamp(pct), GridUnitType.Star);

    public static GridLength Rest(double pct) => new(1 - Clamp(pct), GridUnitType.Star);

    private static double Clamp(double pct) => pct switch
    {
        < 0 => 0,
        > 1 => 1,
        _ => pct,
    };

    public static Visibility VisibleIf(bool value) => value ? Visibility.Visible : Visibility.Collapsed;

    public static Visibility CollapsedIf(bool value) => value ? Visibility.Collapsed : Visibility.Visible;

    public static Visibility VisibleIfNotEmpty(string? value) => string.IsNullOrEmpty(value) ? Visibility.Collapsed : Visibility.Visible;

    public static Visibility VisibleIfHookedButNoLog(bool hooked, bool logExists) =>
        hooked && !logExists ? Visibility.Visible : Visibility.Collapsed;

    public static bool Not(bool value) => !value;

    public static Brush SyncTextBrush(bool healthy) => (Brush)Application.Current.Resources[
        healthy ? "TextFillColorSecondaryBrush" : "SystemFillColorCautionBrush"];

    public static InfoBarSeverity SyncSeverity(bool healthy) => healthy ? InfoBarSeverity.Informational : InfoBarSeverity.Warning;
}
