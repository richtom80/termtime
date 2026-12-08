using Termtime_Tray.Helpers;
using Termtime_Tray.Models;
using Xunit;

namespace Termtime_Tray.Tests;

public class TimeFormatTests
{
    [Theory]
    [InlineData(0, "0:00")]
    [InlineData(59, "0:01")]
    [InlineData(60, "0:01")]
    [InlineData(3600, "1:00")]
    [InlineData(3661, "1:01")]
    [InlineData(7200, "2:00")]
    public void FormatHm_formats_seconds_as_hm(double seconds, string expected) =>
        Assert.Equal(expected, TimeFormat.FormatHm(seconds));

    [Fact]
    public void FormatRelativeTime_null_epoch_is_null()
    {
        Assert.Null(TimeFormat.FormatRelativeTime(null));
    }

    [Theory]
    [InlineData(0, "just now")]
    [InlineData(44, "just now")]
    [InlineData(89, "1 minute ago")]
    [InlineData(5 * 60, "5 minutes ago")]
    [InlineData(60 * 60, "1 hour ago")]
    [InlineData(3 * 3600, "3 hours ago")]
    [InlineData(30 * 3600, "yesterday")]
    [InlineData(3 * 24 * 3600, "3 days ago")]
    [InlineData(60 * 24 * 3600, "2 months ago")]
    public void FormatRelativeTime_buckets_by_delta(long deltaSeconds, string expected)
    {
        var now = DateTimeOffset.FromUnixTimeSeconds(1_000_000_000);
        var epoch = now.ToUnixTimeSeconds() - deltaSeconds;
        Assert.Equal(expected, TimeFormat.FormatRelativeTime(epoch, now));
    }

    [Fact]
    public void GetSyncDescription_not_connected_is_healthy_and_says_so()
    {
        var (text, healthy) = TimeFormat.GetSyncDescription(null);
        Assert.Equal("Not connected", text);
        Assert.True(healthy);
    }

    [Fact]
    public void GetSyncDescription_auth_is_unhealthy()
    {
        var account = new Account { Connected = true, LastStatus = "auth" };
        var (text, healthy) = TimeFormat.GetSyncDescription(account);
        Assert.Contains("Token rejected", text);
        Assert.False(healthy);
    }

    [Fact]
    public void GetSyncDescription_offline_mentions_retry_and_last_sync()
    {
        var now = DateTimeOffset.FromUnixTimeSeconds(1_000_000_000);
        var account = new Account { Connected = true, LastStatus = "offline", LastSync = now.ToUnixTimeSeconds() - 60 };
        var (text, healthy) = TimeFormat.GetSyncDescription(account, now);
        Assert.Contains("will retry", text);
        Assert.Contains("1 minute ago", text);
        Assert.False(healthy);
    }

    [Fact]
    public void GetSyncDescription_ok_is_healthy()
    {
        var now = DateTimeOffset.FromUnixTimeSeconds(1_000_000_000);
        var account = new Account { Connected = true, LastStatus = "ok", LastSync = now.ToUnixTimeSeconds() };
        var (text, healthy) = TimeFormat.GetSyncDescription(account, now);
        Assert.Contains("Synced", text);
        Assert.True(healthy);
    }

    [Fact]
    public void ConvertToTildePath_null_and_empty_pass_through()
    {
        Assert.Null(TimeFormat.ConvertToTildePath(null));
        Assert.Equal("", TimeFormat.ConvertToTildePath(""));
    }

    [Fact]
    public void ConvertToTildePath_shortens_paths_under_home()
    {
        var home = Environment.GetFolderPath(Environment.SpecialFolder.UserProfile);
        Assert.Equal("~", TimeFormat.ConvertToTildePath(home));
        var nested = Path.Combine(home, "Development", "acme");
        Assert.Equal(Path.Combine("~", "Development", "acme"), TimeFormat.ConvertToTildePath(nested));
    }

    [Fact]
    public void ConvertToTildePath_paths_outside_home_are_unchanged()
    {
        Assert.Equal(@"C:\other\place", TimeFormat.ConvertToTildePath(@"C:\other\place"));
    }
}
