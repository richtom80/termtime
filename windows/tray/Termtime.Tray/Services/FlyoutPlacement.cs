using System.Runtime.InteropServices;
using Microsoft.UI.Windowing;
using Windows.Graphics;

namespace Termtime_Tray.Services;

/// <summary>An X anchored once at open time, and a Y edge that stays fixed while the flyout's
/// height changes across re-renders (period switches, sync, etc.) during the same open session -
/// growing from the bottom edge if anchored there, from the top edge otherwise.</summary>
internal readonly record struct FlyoutAnchor(int X, int EdgeY, bool AnchoredAtBottom)
{
    public PointInt32 PositionFor(int heightPx) => new(X, AnchoredAtBottom ? EdgeY - heightPx : EdgeY);
}

/// <summary>
/// Positions the flyout near the cursor, clamped to the screen's work area - ports the PS1
/// tray's Get-FlyoutLocation. All values here are physical pixels (screen coordinates), the
/// same space AppWindow.Move/Resize use, so no DPI conversion is needed for positioning itself.
/// Computed once per open (from the cursor at that moment) rather than on every re-render -
/// recomputing it from the current cursor on every content change made the flyout jump to
/// wherever you'd just clicked inside it.
/// </summary>
internal static class FlyoutPlacement
{
    [DllImport("user32.dll")]
    private static extern bool GetCursorPos(out PointInt32 point);

    /// <param name="widthPx">The flyout's width, in physical pixels (fixed for its whole open session).</param>
    /// <param name="heightPx">The flyout's height at the moment of opening, in physical pixels.</param>
    public static FlyoutAnchor GetAnchor(int widthPx, int heightPx)
    {
        GetCursorPos(out var cursor);
        var workArea = DisplayArea.GetFromPoint(cursor, DisplayAreaFallback.Nearest).WorkArea;

        var x = Math.Min(cursor.X, workArea.X + workArea.Width - widthPx);
        x = Math.Max(x, workArea.X);

        var anchoredAtBottom = cursor.Y >= workArea.Y + workArea.Height / 2;
        var edgeY = anchoredAtBottom
            ? workArea.Y + workArea.Height // bottom edge stays fixed as height changes
            : cursor.Y;                    // taskbar at the top: drop down from the cursor, top edge stays fixed

        return new FlyoutAnchor(x, edgeY, anchoredAtBottom);
    }
}
