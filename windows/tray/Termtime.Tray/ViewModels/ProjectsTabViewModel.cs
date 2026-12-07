using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Termtime_Tray.Models;

namespace Termtime_Tray.ViewModels;

/// <summary>Ports Build-ProjectsTab: named folder=>project mappings, the auto-naming choice,
/// and the root-folders list, all writing straight into the shared config draft.</summary>
public sealed partial class ProjectsTabViewModel : ObservableObject
{
    public static readonly string[] AutoProjectLabels =
    [
        "Name after their git repository, else their top folder",
        "Name after their top folder under a root below",
        "Leave unassigned",
    ];
    private static readonly string[] AutoProjectValues = ["git", "roots", "none"];

    private readonly ConfigDraft _draft;

    public ObservableCollection<ProjectMapping> Projects { get; } = [];
    public ObservableCollection<string> Roots { get; } = [];

    [ObservableProperty]
    public partial ProjectMapping? SelectedProject { get; set; }

    [ObservableProperty]
    public partial string FolderText { get; set; } = "";

    [ObservableProperty]
    public partial string NameText { get; set; } = "";

    [ObservableProperty]
    public partial int AutoProjectIndex { get; set; }

    [ObservableProperty]
    public partial string? SelectedRoot { get; set; }

    public ProjectsTabViewModel(ConfigDraft draft)
    {
        _draft = draft;
        RebuildProjects();
        foreach (var r in draft.Roots) Roots.Add(r);
        AutoProjectIndex = Math.Max(0, Array.IndexOf(AutoProjectValues, draft.AutoProject));
    }

    partial void OnAutoProjectIndexChanged(int value) =>
        _draft.AutoProject = AutoProjectValues[Math.Clamp(value, 0, AutoProjectValues.Length - 1)];

    partial void OnSelectedProjectChanged(ProjectMapping? value)
    {
        if (value is null) return;
        FolderText = value.Folder;
        NameText = value.Name;
    }

    /// <summary>Add / Update.</summary>
    [RelayCommand]
    private void AddOrUpdateProject()
    {
        var folder = FolderText.Trim();
        var name = NameText.Trim();
        if (folder.Length == 0 || name.Length == 0) return;

        var existing = _draft.Projects.FirstOrDefault(p => p.Folder == folder);
        if (existing is not null) existing.Name = name;
        else _draft.Projects.Add(new ProjectMapping { Folder = folder, Name = name });
        RebuildProjects();
    }

    [RelayCommand]
    private void RemoveSelectedProject()
    {
        if (SelectedProject is null) return;
        _draft.Projects.Remove(SelectedProject);
        RebuildProjects();
    }

    private void RebuildProjects()
    {
        Projects.Clear();
        foreach (var p in _draft.Projects) Projects.Add(p);
    }

    /// <summary>Called by the view after FolderPicker returns (it owns the HWND interop).</summary>
    public void SetFolderFromPicker(string tildePath, string suggestedName)
    {
        FolderText = tildePath;
        NameText = suggestedName;
    }

    /// <summary>Called by the view after FolderPicker returns, for "Add root...".</summary>
    public void AddRoot(string tildePath)
    {
        if (_draft.Roots.Contains(tildePath)) return;
        _draft.Roots.Add(tildePath);
        Roots.Add(tildePath);
    }

    [RelayCommand]
    private void RemoveSelectedRoot()
    {
        if (SelectedRoot is null) return;
        _draft.Roots.Remove(SelectedRoot);
        Roots.Remove(SelectedRoot);
    }
}
