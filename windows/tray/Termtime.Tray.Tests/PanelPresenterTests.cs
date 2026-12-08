using Termtime_Tray.Models;
using Termtime_Tray.Services;
using Xunit;

namespace Termtime_Tray.Tests;

public class PanelPresenterTests
{
    [Fact]
    public void GetTooltip_null_summary_is_just_the_name()
    {
        Assert.Equal("Termtime", PanelPresenter.GetTooltip(null));
    }

    [Fact]
    public void GetTooltip_shows_todays_total_and_tracking_state()
    {
        var summary = new Summary { Active = true, Today = [new ProjectTotal { Name = "Acme", Seconds = 120 }] };
        Assert.Equal("Termtime 0:02 today (tracking)", PanelPresenter.GetTooltip(summary));
    }

    [Fact]
    public void GetMenuLines_null_summary_explains_the_failure()
    {
        var lines = PanelPresenter.GetMenuLines(null);
        Assert.Single(lines);
        Assert.Contains("could not read your time", lines[0]);
    }

    [Fact]
    public void GetMenuLines_empty_today_says_nothing_recorded_yet()
    {
        var summary = new Summary { LogExists = true };
        var lines = PanelPresenter.GetMenuLines(summary);
        Assert.Contains(lines, l => l.Contains("nothing recorded yet"));
    }

    [Fact]
    public void GetMenuLines_no_log_mentions_opening_a_new_window()
    {
        var summary = new Summary { LogExists = false };
        var lines = PanelPresenter.GetMenuLines(summary);
        Assert.Contains(lines, l => l.Contains("No activity yet"));
    }

    [Fact]
    public void GetMenuLines_shows_rows_totals_and_current_project()
    {
        var summary = new Summary
        {
            LogExists = true,
            CurrentProject = "Acme",
            Today = [new ProjectTotal { Name = "Acme", Seconds = 120 }],
            Week = [new ProjectTotal { Name = "Acme", Seconds = 3600 }],
            Month = [new ProjectTotal { Name = "Acme", Seconds = 7200 }],
        };
        var lines = PanelPresenter.GetMenuLines(summary);
        Assert.Contains("Today   0:02", lines);
        Assert.Contains("   Acme   0:02", lines);
        Assert.Contains("This week   1:00", lines);
        Assert.Contains("This month   2:00", lines);
        Assert.Contains("Now: Acme", lines);
    }

    [Fact]
    public void BuildPanelModel_selects_rows_for_the_requested_period()
    {
        var summary = new Summary
        {
            Today = [new ProjectTotal { Name = "A", Seconds = 60 }],
            Week = [new ProjectTotal { Name = "B", Seconds = 120 }],
            Month = [new ProjectTotal { Name = "C", Seconds = 180 }],
        };
        var model = PanelPresenter.BuildPanelModel(summary, null, "week", hookInstalled: true);
        Assert.Equal("week", model.Period);
        Assert.Single(model.Rows);
        Assert.Equal("B", model.Rows[0].Name);
        Assert.Equal("0:02", model.TotalText);
        Assert.True(model.HookInstalled);
    }

    [Fact]
    public void BuildPanelModel_computes_percentages_against_the_periods_total()
    {
        var summary = new Summary
        {
            Today =
            [
                new ProjectTotal { Name = "A", Seconds = 75 },
                new ProjectTotal { Name = "B", Seconds = 25 },
            ],
        };
        var model = PanelPresenter.BuildPanelModel(summary, null, "today", hookInstalled: false);
        Assert.Equal(0.75, model.Rows[0].Pct);
        Assert.Equal(0.25, model.Rows[1].Pct);
        Assert.True(model.HasRows);
    }

    [Fact]
    public void BuildPanelModel_caps_rows_at_twelve()
    {
        var rows = Enumerable.Range(0, 20).Select(i => new ProjectTotal { Name = $"P{i}", Seconds = 60 }).ToList();
        var summary = new Summary { Today = rows };
        var model = PanelPresenter.BuildPanelModel(summary, null, "today", hookInstalled: false);
        Assert.Equal(12, model.Rows.Count);
    }

    [Fact]
    public void BuildPanelModel_null_summary_has_no_rows_and_is_not_connected()
    {
        var model = PanelPresenter.BuildPanelModel(null, null, "today", hookInstalled: false);
        Assert.False(model.HasRows);
        Assert.Empty(model.Rows);
        Assert.False(model.Connected);
        Assert.Equal("0:00", model.TotalText);
    }

    [Fact]
    public void BuildPanelModel_reflects_the_accounts_connection_state()
    {
        var account = new Account { Connected = true, LastStatus = "ok" };
        var model = PanelPresenter.BuildPanelModel(new Summary(), account, "today", hookInstalled: false);
        Assert.True(model.Connected);
        Assert.True(model.SyncHealthy);
    }
}
