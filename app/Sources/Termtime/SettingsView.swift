import AppKit
import SwiftUI

struct SettingsView: View {
    @EnvironmentObject var engine: Engine
    @State private var draft = TrackerConfig()
    @State private var baseline = TrackerConfig()  // the settings as last loaded or saved
    @State private var saving = false

    private var dirty: Bool { draft != baseline }

    var body: some View {
        VStack(spacing: 0) {
            TabView {
                GeneralTab(draft: $draft)
                    .tabItem { Label("General", systemImage: "gearshape") }
                ProjectsTab(draft: $draft)
                    .tabItem { Label("Projects", systemImage: "folder") }
                EntriesTab()
                    .tabItem { Label("Entries", systemImage: "plus.forwardslash.minus") }
                AccountTab()
                    .tabItem { Label("Web account", systemImage: "icloud") }
                TrackingTab()
                    .tabItem { Label("Tracking", systemImage: "terminal") }
            }
            .padding()

            Divider()
            HStack {
                if let err = engine.lastError {
                    Text(err).font(.caption).foregroundStyle(.red).lineLimit(2)
                }
                Spacer()
                Button("Revert") { draft = baseline }
                    .disabled(!dirty)
                Button("Save") {
                    saving = true
                    Task {
                        if await engine.saveConfig(draft) {
                            baseline = engine.config
                            draft = engine.config
                        }
                        saving = false
                    }
                }
                .keyboardShortcut("s")
                .buttonStyle(.borderedProminent)
                .disabled(!dirty || saving)
            }
            .padding(12)
        }
        .frame(width: 560, height: 520)
        .onAppear {
            baseline = engine.config
            draft = engine.config
            engine.loadConfig()
        }
        .onChange(of: engine.config) { newValue in
            // Pick up changes made elsewhere (e.g. the file edited by hand) unless you're mid-edit.
            if !dirty { draft = newValue }
            baseline = newValue
        }
    }
}

// MARK: - General

private struct GeneralTab: View {
    @EnvironmentObject var engine: Engine
    @Binding var draft: TrackerConfig
    @State private var launchAtLogin = LaunchAtLogin.isEnabled

    var body: some View {
        Form {
            Section("Counting time") {
                Stepper(value: $draft.idleMinutes, in: 1...60, step: 1) {
                    LabeledContent("Idle after", value: "\(Int(draft.idleMinutes)) min")
                }
                Text("A gap with no Terminal activity longer than this only counts as this much.")
                    .font(.caption).foregroundStyle(.secondary)

                Stepper(value: $draft.longCommandMinutes, in: 0...480, step: 5) {
                    LabeledContent("Count running commands for up to",
                                   value: draft.longCommandMinutes == 0 ? "Off" : "\(Int(draft.longCommandMinutes)) min")
                }
                Text("Lets a long build or test run count while you wait for it.")
                    .font(.caption).foregroundStyle(.secondary)

                Picker("Round each day's total up to", selection: $draft.roundMinutes) {
                    Text("No rounding").tag(0)
                    ForEach([6, 10, 15, 30, 60], id: \.self) { Text("\($0) min").tag($0) }
                }
                Toggle("Leave unassigned time out of totals", isOn: $draft.hideUnassigned)
            }

            Section("Menu bar") {
                Picker("Show", selection: $engine.menuBarStyle) {
                    ForEach(MenuBarStyle.allCases) { Text($0.rawValue).tag($0) }
                }
                Picker("Refresh every", selection: $engine.refreshSeconds) {
                    Text("30 seconds").tag(30)
                    Text("1 minute").tag(60)
                    Text("5 minutes").tag(300)
                }
                Toggle("Open Termtime when I log in", isOn: $launchAtLogin)
                    .onChange(of: launchAtLogin) { on in
                        do { try LaunchAtLogin.set(on) } catch {
                            engine.lastError = "Couldn't change login item: \(error.localizedDescription)"
                            launchAtLogin = LaunchAtLogin.isEnabled
                        }
                    }
            }
            Text("Menu bar options apply straight away. Press Save for the rest.")
                .font(.caption).foregroundStyle(.secondary)
        }
        .formStyle(.grouped)
    }
}

// MARK: - Projects

private struct ProjectsTab: View {
    @EnvironmentObject var engine: Engine
    @Binding var draft: TrackerConfig

    var body: some View {
        Form {
            Section("Named projects") {
                if engine.account.connected {
                    Text("Use the link button to pick a project from the website. After you press Save, past time is sent to it again.")
                        .font(.caption).foregroundStyle(.secondary)
                }
                if draft.projects.isEmpty {
                    Text("None yet. Add a folder to give it a project name, or group folders with a pattern like ~/Development/acme-*.")
                        .font(.caption).foregroundStyle(.secondary)
                }
                ForEach($draft.projects) { $rule in
                    HStack {
                        TextField("Folder", text: $rule.folder)
                            .font(.system(.body, design: .monospaced))
                        Image(systemName: "arrow.right").foregroundStyle(.secondary)
                        TextField("Project name", text: $rule.name)
                            .frame(width: 150)
                        linkMenu { rule.name = $0.name }
                        linkBadge(for: rule.name)
                        Button(role: .destructive) {
                            draft.projects.removeAll { $0.id == rule.id }
                        } label: { Image(systemName: "minus.circle") }
                            .buttonStyle(.borderless)
                    }
                }
                Button("Add folder…") {
                    if let path = chooseFolder() {
                        draft.projects.append(ProjectRule(folder: path, name: (path as NSString).lastPathComponent))
                    }
                }
            }

            Section("Folders that aren't named above") {
                Picker("Name them after", selection: $draft.autoProject) {
                    Text("Their git repository, else their top folder").tag("git")
                    Text("Their top folder under a root below").tag("roots")
                    Text("Nothing (unassigned)").tag("none")
                }
                ForEach(Array(draft.roots.enumerated()), id: \.offset) { i, root in
                    HStack {
                        Text(root).font(.system(.body, design: .monospaced))
                        Spacer()
                        Button(role: .destructive) { draft.roots.remove(at: i) } label: {
                            Image(systemName: "minus.circle")
                        }
                        .buttonStyle(.borderless)
                    }
                }
                Button("Add root folder…") {
                    if let path = chooseFolder(), !draft.roots.contains(path) { draft.roots.append(path) }
                }
            }

            Section("Folders seen this month") {
                let folders = engine.summary?.folders ?? []
                if folders.isEmpty {
                    Text("Nothing yet.").foregroundStyle(.secondary)
                }
                ForEach(folders.prefix(25)) { f in
                    HStack {
                        VStack(alignment: .leading) {
                            Text(tildePath(f.folder)).lineLimit(1).truncationMode(.middle)
                            Text("\(f.project) · \(formatDuration(f.seconds))")
                                .font(.caption).foregroundStyle(.secondary)
                        }
                        Spacer()
                        if engine.account.connected {
                            linkMenu(title: "Link…") { link(folder: tildePath(f.folder), to: $0.name) }
                        }
                        Button("Rename…") {
                            let folder = tildePath(f.folder)
                            if !draft.projects.contains(where: { $0.folder == folder }) {
                                draft.projects.append(ProjectRule(folder: folder, name: f.project))
                            }
                        }
                        .help("Add this folder to Named projects so you can set its name")
                    }
                }
            }
        }
        .formStyle(.grouped)
        .onAppear { engine.loadSiteProjects() }
    }

    /// Sets (or adds) the rule for a folder so its time goes to the given website project.
    private func link(folder: String, to name: String) {
        if let i = draft.projects.firstIndex(where: { $0.folder == folder }) {
            draft.projects[i].name = name
        } else {
            draft.projects.append(ProjectRule(folder: folder, name: name))
        }
    }

    /// A menu of the website's projects. Only shown once this Mac is connected to the web account.
    @ViewBuilder
    private func linkMenu(title: String? = nil, pick: @escaping (SiteProject) -> Void) -> some View {
        if engine.account.connected {
            Menu {
                if engine.siteProjects.isEmpty {
                    Text("No projects assigned to you on the website")
                }
                ForEach(engine.siteProjects) { p in
                    Button(p.label) { pick(p) }
                }
            } label: {
                if let title { Text(title) } else { Image(systemName: "link") }
            }
            .menuStyle(.borderlessButton)
            .fixedSize()
            .help("Link to a project on the website")
        }
    }

    /// Green when the name matches a website project, orange when it would upload as unassigned.
    @ViewBuilder
    private func linkBadge(for name: String) -> some View {
        if engine.account.connected, !engine.siteProjects.isEmpty {
            if let p = engine.siteProject(named: name) {
                Image(systemName: "checkmark.circle.fill").foregroundStyle(.green)
                    .help("Linked to \(p.label) on the website")
            } else {
                Image(systemName: "exclamationmark.triangle.fill").foregroundStyle(.orange)
                    .help("No project with this name on the website. This time uploads as unassigned.")
            }
        }
    }

    private func chooseFolder() -> String? {
        let panel = NSOpenPanel()
        panel.canChooseDirectories = true
        panel.canChooseFiles = false
        panel.allowsMultipleSelection = false
        panel.directoryURL = FileManager.default.homeDirectoryForCurrentUser.appendingPathComponent("Development")
        guard panel.runModal() == .OK, let url = panel.url else { return nil }
        return tildePath(url.path)
    }
}

// MARK: - Web account

private struct AccountTab: View {
    @EnvironmentObject var engine: Engine
    @State private var server = Engine.defaultServer
    @State private var token = ""
    @State private var connecting = false

    var body: some View {
        Form {
            if engine.account.connected { connectedSection } else { connectSection }
            Section("What is shared") {
                Text("Only the start, end and project of each stretch of active time, plus your idle and rounding settings, and any manual time or adjustments you add (with their notes). Folder paths, commands and tab names never leave this Mac.")
                    .font(.caption).foregroundStyle(.secondary)
            }
        }
        .formStyle(.grouped)
    }

    private var connectSection: some View {
        Section("Connect to Termtime on the web") {
            TextField("Server", text: $server)
            SecureField("Device token", text: $token)
            HStack {
                Button("Connect") {
                    connecting = true
                    Task {
                        if await engine.connect(server: server, token: token) { token = "" }
                        connecting = false
                    }
                }
                .buttonStyle(.borderedProminent)
                .disabled(token.trimmingCharacters(in: .whitespaces).isEmpty || connecting)
                if connecting { ProgressView().controlSize(.small) }
                Spacer()
                if let url = URL(string: server) { Link("Open the website", destination: url).font(.caption) }
            }
            Text("On the website open Devices, choose Add device, and paste the token it shows (only shown once).")
                .font(.caption).foregroundStyle(.secondary)
        }
    }

    private var connectedSection: some View {
        Section("Connected") {
            LabeledContent("Server", value: engine.account.server ?? "")
            let state = engine.syncDescription
            Label(state.text, systemImage: state.healthy ? "checkmark.circle.fill" : "exclamationmark.triangle.fill")
                .foregroundStyle(state.healthy ? Color.green : Color.orange)
            Toggle("Sync automatically (about every 5 minutes)", isOn: $engine.autoSync)
            HStack {
                Button("Sync now") { engine.syncNow() }
                    .disabled(engine.syncing)
                if engine.syncing { ProgressView().controlSize(.small) }
                Spacer()
                Button("Disconnect", role: .destructive) { engine.disconnect() }
            }
            Text("Disconnecting stops uploads from this Mac. Your local data and anything already on the website are untouched.")
                .font(.caption).foregroundStyle(.secondary)
        }
    }
}

// MARK: - Tracking

private struct TrackingTab: View {
    @EnvironmentObject var engine: Engine

    var body: some View {
        Form {
            hookSection
            filesSection
            pythonSection
        }
        .formStyle(.grouped)
    }

    private var hookSection: some View {
        Section("Shell hook") {
            if engine.hookInstalled {
                Label("Added to ~/.zshrc on first launch. New Terminal tabs are tracked.", systemImage: "checkmark.circle.fill")
                    .foregroundStyle(.green)
                Button("Remove from ~/.zshrc") { engine.uninstallHook() }
                Text("Removes only the lines Termtime added. A backup of your original is at ~/.zshrc.termtime-backup.")
                    .font(.caption).foregroundStyle(.secondary)
            } else {
                Label("Not in ~/.zshrc. Nothing is being tracked.", systemImage: "xmark.circle")
                    .foregroundStyle(.orange)
                Button("Add again") { engine.installHook() }
                Text("Adds two lines at the end of ~/.zshrc. Tabs opened afterwards are tracked.")
                    .font(.caption).foregroundStyle(.secondary)
            }
            Text(ShellHook.line).font(.system(.caption, design: .monospaced)).textSelection(.enabled)
        }
    }

    private var filesSection: some View {
        Section("Files") {
            LabeledContent("Activity log", value: tildePath(engine.summary?.logPath ?? "~/.termtime/activity.log"))
            LabeledContent("Settings", value: tildePath(engine.summary?.configPath ?? "~/.termtime/config.ini"))
            HStack {
                Button("Show in Finder") {
                    let dir = FileManager.default.homeDirectoryForCurrentUser.appendingPathComponent(".termtime")
                    NSWorkspace.shared.activateFileViewerSelecting([dir])
                }
                Button("Edit settings file") {
                    let path = (engine.summary?.configPath ?? "~/.termtime/config.ini") as NSString
                    let file = URL(fileURLWithPath: path.expandingTildeInPath)
                    if let editor = NSWorkspace.shared.urlForApplication(withBundleIdentifier: "com.apple.TextEdit") {
                        NSWorkspace.shared.open([file], withApplicationAt: editor, configuration: NSWorkspace.OpenConfiguration())
                    } else {
                        NSWorkspace.shared.open(file)
                    }
                }
            }
        }
    }

    private var pythonSection: some View {
        Section("Python") {
            LabeledContent("Using", value: engine.pythonURL?.path ?? "not found")
            TextField("Custom python3 path (optional)", text: $engine.pythonOverride)
        }
    }
}
