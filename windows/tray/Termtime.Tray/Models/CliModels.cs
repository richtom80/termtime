using System.Text.Json.Serialization;

namespace Termtime_Tray.Models;

/// <summary>A project/time pair, as returned in summary's today/week/month arrays.</summary>
public sealed class ProjectTotal
{
    [JsonPropertyName("name")]
    public string Name { get; set; } = "";

    [JsonPropertyName("seconds")]
    public double Seconds { get; set; }
}

/// <summary>`termtime summary --json` (bin/termtime cmd_summary).</summary>
public sealed class Summary
{
    [JsonPropertyName("log_exists")]
    public bool LogExists { get; set; }

    [JsonPropertyName("log_path")]
    public string? LogPath { get; set; }

    [JsonPropertyName("config_path")]
    public string? ConfigPath { get; set; }

    [JsonPropertyName("active")]
    public bool Active { get; set; }

    [JsonPropertyName("current_folder")]
    public string? CurrentFolder { get; set; }

    [JsonPropertyName("current_project")]
    public string? CurrentProject { get; set; }

    [JsonPropertyName("today")]
    public List<ProjectTotal> Today { get; set; } = [];

    [JsonPropertyName("week")]
    public List<ProjectTotal> Week { get; set; } = [];

    [JsonPropertyName("month")]
    public List<ProjectTotal> Month { get; set; } = [];
}

/// <summary>`termtime account --json` (bin/termtime cmd_account).</summary>
public sealed class Account
{
    [JsonPropertyName("connected")]
    public bool Connected { get; set; }

    [JsonPropertyName("server")]
    public string? Server { get; set; }

    [JsonPropertyName("last_sync")]
    public long? LastSync { get; set; }

    [JsonPropertyName("last_status")]
    public string? LastStatus { get; set; }

    [JsonPropertyName("last_message")]
    public string? LastMessage { get; set; }
}

/// <summary>A named project mapping, as stored in config's "projects" list.</summary>
public sealed class ProjectMapping
{
    [JsonPropertyName("folder")]
    public string Folder { get; set; } = "";

    [JsonPropertyName("name")]
    public string Name { get; set; } = "";
}

/// <summary>`termtime config --json` (bin/termtime settings_to_dict). Also the draft written back via --set-json.</summary>
public sealed class ConfigDraft
{
    [JsonPropertyName("idle_minutes")]
    public double IdleMinutes { get; set; } = 5;

    [JsonPropertyName("long_command_minutes")]
    public double LongCommandMinutes { get; set; }

    [JsonPropertyName("auto_project")]
    public string AutoProject { get; set; } = "git";

    [JsonPropertyName("roots")]
    public List<string> Roots { get; set; } = [];

    [JsonPropertyName("round_minutes")]
    public double RoundMinutes { get; set; }

    [JsonPropertyName("hide_unassigned")]
    public bool HideUnassigned { get; set; }

    [JsonPropertyName("projects")]
    public List<ProjectMapping> Projects { get; set; } = [];
}

/// <summary>One row from `termtime entries --json` (bin/termtime cmd_entries).</summary>
public sealed class Entry
{
    [JsonPropertyName("work_date")]
    public string WorkDate { get; set; } = "";

    [JsonPropertyName("project")]
    public string Project { get; set; } = "";

    [JsonPropertyName("minutes")]
    public int Minutes { get; set; }

    [JsonPropertyName("kind")]
    public string Kind { get; set; } = "";

    [JsonPropertyName("status")]
    public string Status { get; set; } = "";

    [JsonPropertyName("note")]
    public string? Note { get; set; }

    [JsonPropertyName("reversed")]
    public bool Reversed { get; set; }

    [JsonPropertyName("short_id")]
    public string ShortId { get; set; } = "";
}

[JsonSerializable(typeof(Summary))]
[JsonSerializable(typeof(Account))]
[JsonSerializable(typeof(ConfigDraft))]
[JsonSerializable(typeof(List<Entry>))]
[JsonSerializable(typeof(PanelModel))]
[JsonSerializable(typeof(TrayPrefs))]
internal partial class CliJsonContext : JsonSerializerContext
{
}
