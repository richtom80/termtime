import AppKit
import Foundation
import ServiceManagement
import UniformTypeIdentifiers

/// Runs the bundled `termtime` script and keeps the latest numbers for the UI.
@MainActor
final class Engine: ObservableObject {
    @Published var summary: Summary?
    @Published var config = TrackerConfig()
    @Published var lastError: String?
    @Published var hookInstalled = ShellHook.isInstalled
    @Published var account = AccountStatus.disconnected
    @Published var syncing = false
    @Published var siteProjects: [SiteProject] = []
    @Published var entries: [LedgerEntry] = []

    @Published var menuBarStyle: MenuBarStyle {
        didSet { UserDefaults.standard.set(menuBarStyle.rawValue, forKey: "menuBarStyle") }
    }
    @Published var refreshSeconds: Int {
        didSet {
            UserDefaults.standard.set(refreshSeconds, forKey: "refreshSeconds")
            startTimer()
        }
    }
    @Published var autoSync: Bool {
        didSet { UserDefaults.standard.set(autoSync, forKey: "autoSync") }
    }
    @Published var pythonOverride: String {
        didSet { UserDefaults.standard.set(pythonOverride, forKey: "pythonPath") }
    }

    private var timer: Timer?
    private var lastAutoSync = Date.distantPast
    nonisolated static let defaultServer = "https://termtime.itdesk.io"

    nonisolated static let supportDir = FileManager.default.homeDirectoryForCurrentUser
        .appendingPathComponent(".termtime/app")
    nonisolated static var scriptURL: URL { supportDir.appendingPathComponent("bin/termtime") }
    nonisolated static var hookURL: URL { supportDir.appendingPathComponent("shell/termtime.zsh") }

    init() {
        let d = UserDefaults.standard
        menuBarStyle = MenuBarStyle(rawValue: d.string(forKey: "menuBarStyle") ?? "") ?? .total
        refreshSeconds = d.object(forKey: "refreshSeconds") as? Int ?? 60
        pythonOverride = d.string(forKey: "pythonPath") ?? ""
        autoSync = d.object(forKey: "autoSync") as? Bool ?? true
        Engine.installSupportFiles()
        firstRunSetup()
        startTimer()
        refresh()
        loadConfig()
    }

    // MARK: Menu bar title

    var todayTotal: Int { summary?.today.reduce(0) { $0 + $1.seconds } ?? 0 }

    var menuTitle: String {
        switch menuBarStyle {
        case .iconOnly: return ""
        case .total: return formatDuration(todayTotal)
        case .projectAndTotal:
            if let p = summary?.currentProject, summary?.active == true {
                return "\(p) · \(formatDuration(todayTotal))"
            }
            return formatDuration(todayTotal)
        }
    }

    // MARK: Python

    var pythonURL: URL? {
        let home = FileManager.default.homeDirectoryForCurrentUser.path
        let candidates = [pythonOverride,
                          "\(home)/.homebrew/bin/python3",
                          "/opt/homebrew/bin/python3",
                          "/usr/local/bin/python3",
                          "/usr/bin/python3"]
        return candidates
            .map { ($0 as NSString).expandingTildeInPath }
            .first { !$0.isEmpty && FileManager.default.isExecutableFile(atPath: $0) }
            .map { URL(fileURLWithPath: $0) }
    }

    /// Runs `termtime <args>` off the main thread.
    nonisolated static func run(python: URL, _ args: [String], input: Data? = nil) async throws -> Data {
        try await withCheckedThrowingContinuation { cont in
            DispatchQueue.global(qos: .utility).async {
                let p = Process()
                p.executableURL = python
                p.arguments = [Engine.scriptURL.path] + args
                let out = Pipe(), err = Pipe(), inp = Pipe()
                p.standardOutput = out
                p.standardError = err
                p.standardInput = inp
                do {
                    try p.run()
                    if let input { inp.fileHandleForWriting.write(input) }
                    try? inp.fileHandleForWriting.close()
                    let data = out.fileHandleForReading.readDataToEndOfFile()
                    let errData = err.fileHandleForReading.readDataToEndOfFile()
                    p.waitUntilExit()
                    if p.terminationStatus == 0 {
                        cont.resume(returning: data)
                    } else {
                        let msg = String(data: errData, encoding: .utf8) ?? "exit \(p.terminationStatus)"
                        cont.resume(throwing: TermtimeError(message: msg.trimmingCharacters(in: .whitespacesAndNewlines)))
                    }
                } catch {
                    cont.resume(throwing: error)
                }
            }
        }
    }

    private func call(_ args: [String], input: Data? = nil) async throws -> Data {
        guard let python = pythonURL else {
            throw TermtimeError(message: "python3 not found. Install the Xcode command line tools or set a path in Settings.")
        }
        return try await Engine.run(python: python, args, input: input)
    }

    private var decoder: JSONDecoder {
        let d = JSONDecoder()
        d.keyDecodingStrategy = .convertFromSnakeCase
        return d
    }

    // MARK: Actions

    func refresh() {
        hookInstalled = ShellHook.isInstalled
        Task {
            do {
                let data = try await call(["summary"])
                summary = try decoder.decode(Summary.self, from: data)
                lastError = nil
            } catch {
                lastError = error.localizedDescription
            }
            await reloadAccount()
            // Upload new time in the background, at most every 5 minutes.
            if autoSync, account.connected, Date().timeIntervalSince(lastAutoSync) > 300 {
                lastAutoSync = Date()
                syncNow()
            }
        }
    }

    // MARK: Web account

    private func reloadAccount() async {
        guard let data = try? await call(["account"]),
              let status = try? decoder.decode(AccountStatus.self, from: data) else { return }
        account = status
    }

    /// Connects this Mac to the website. The token goes in on stdin so it never shows in `ps`.
    func connect(server: String, token: String) async -> Bool {
        do {
            _ = try await call(["login", "--server", server.trimmingCharacters(in: .whitespaces), "--token-stdin"],
                               input: Data((token.trimmingCharacters(in: .whitespacesAndNewlines) + "\n").utf8))
            lastError = nil
            await reloadAccount()
            loadSiteProjects()
            syncNow()
            return true
        } catch {
            lastError = error.localizedDescription
            return false
        }
    }

    func loadSiteProjects() {
        guard account.connected else { siteProjects = []; return }
        Task {
            if let data = try? await call(["projects"]),
               let r = try? decoder.decode(SiteProjects.self, from: data), r.status == "ok" {
                siteProjects = r.projects.sorted { $0.label.localizedCaseInsensitiveCompare($1.label) == .orderedAscending }
            }
        }
    }

    /// The website project a local project name is linked to (names match ignoring case), if any.
    func siteProject(named name: String) -> SiteProject? {
        siteProjects.first { $0.name.compare(name.trimmingCharacters(in: .whitespaces), options: .caseInsensitive) == .orderedSame }
    }

    func disconnect() {
        Task {
            do { _ = try await call(["logout"]) } catch { lastError = error.localizedDescription }
            await reloadAccount()
        }
    }

    /// `resync` uploads all history again, so time recorded before a folder was linked moves to its project.
    func syncNow(resync: Bool = false) {
        guard account.connected, !syncing else { return }
        syncing = true
        Task {
            do {
                _ = try await call(resync ? ["sync", "--resync"] : ["sync"])
                lastError = nil
            } catch {
                lastError = error.localizedDescription
            }
            await reloadAccount()
            syncing = false
        }
    }

    /// One line describing the state of the web account, and whether it is healthy.
    var syncDescription: (text: String, healthy: Bool) {
        guard account.connected else { return ("Not connected", true) }
        let when = account.lastSync.map {
            RelativeDateTimeFormatter().localizedString(for: Date(timeIntervalSince1970: TimeInterval($0)), relativeTo: Date())
        }
        switch account.lastStatus {
        case "auth":
            return ("Token rejected. Add this Mac again from Devices on the website.", false)
        case "offline":
            return ("Offline, will retry." + (when.map { " Last synced \($0)." } ?? ""), false)
        case "ok":
            return ("Synced " + (when ?? "just now"), true)
        default:
            return ("Not synced yet", true)
        }
    }

    // MARK: Manual time and adjustments

    func loadEntries() {
        Task {
            do {
                let data = try await call(["entries", "--from", "2020-01-01", "--json"])
                entries = try decoder.decode([LedgerEntry].self, from: data).reversed()
            } catch {
                lastError = error.localizedDescription
            }
        }
    }

    /// Adds time (`adjust` false) or adjusts a day up or down (`adjust` true). The note is required.
    func addEntry(adjust: Bool, project: String, date: Date, duration: String, note: String) async -> Bool {
        let f = DateFormatter()
        f.calendar = Calendar(identifier: .gregorian)
        f.locale = Locale(identifier: "en_US_POSIX")
        f.dateFormat = "yyyy-MM-dd"
        do {
            _ = try await call([adjust ? "adjust" : "add", project, duration.trimmingCharacters(in: .whitespaces),
                                "--note", note, "--date", f.string(from: date)])
            lastError = nil
            afterEntryChange()
            return true
        } catch {
            lastError = error.localizedDescription
            return false
        }
    }

    func undoEntry(_ entry: LedgerEntry, note: String) async -> Bool {
        do {
            _ = try await call(["entries", "--undo", entry.shortId, "--note", note])
            lastError = nil
            afterEntryChange()
            return true
        } catch {
            lastError = error.localizedDescription
            return false
        }
    }

    private func afterEntryChange() {
        loadEntries()
        refresh()
        syncNow()
    }

    func loadConfig() {
        Task {
            do {
                _ = try await call(["config"])  // creates a starter file the first time
                let data = try await call(["config", "--json"])
                config = try decoder.decode(TrackerConfig.self, from: data)
            } catch {
                lastError = error.localizedDescription
            }
        }
    }

    func saveConfig(_ new: TrackerConfig) async -> Bool {
        do {
            let enc = JSONEncoder()
            enc.keyEncodingStrategy = .convertToSnakeCase
            let before = config.projects
            let data = try await call(["config", "--set-json"], input: try enc.encode(new))
            config = try decoder.decode(TrackerConfig.self, from: data)
            lastError = nil
            refresh()
            // Changed project names or links: send history again so past time lands on the right project.
            if before != config.projects { syncNow(resync: true) }
            return true
        } catch {
            lastError = error.localizedDescription
            return false
        }
    }

    func exportCSV(_ range: ExportRange) {
        let panel = NSSavePanel()
        panel.allowedContentTypes = [.commaSeparatedText]
        let day = ISO8601DateFormatter.string(from: Date(), timeZone: .current, formatOptions: [.withFullDate])
        panel.nameFieldStringValue = "timesheet-\(range.fileStem)-\(day).csv"
        panel.directoryURL = FileManager.default.urls(for: .desktopDirectory, in: .userDomainMask).first
        NSApp.activate(ignoringOtherApps: true)
        guard panel.runModal() == .OK, let url = panel.url else { return }
        Task {
            do {
                _ = try await call(["csv", range.flag, "-o", url.path])
                NSWorkspace.shared.activateFileViewerSelecting([url])
            } catch {
                lastError = error.localizedDescription
            }
        }
    }

    /// First launch: add the hook to ~/.zshrc automatically. Only tried once, so if the
    /// line is removed later (by hand or from Settings) it isn't re-added.
    private func firstRunSetup() {
        let d = UserDefaults.standard
        guard !d.bool(forKey: "didAutoInstallHook") else { return }
        d.set(true, forKey: "didAutoInstallHook")
        installHook()
    }

    func uninstallHook() {
        do {
            try ShellHook.uninstall()
            hookInstalled = ShellHook.isInstalled
            lastError = nil
        } catch {
            lastError = "Couldn't update ~/.zshrc: \(error.localizedDescription)"
        }
    }

    func installHook() {
        do {
            try ShellHook.install()
            hookInstalled = true
            lastError = nil
        } catch {
            lastError = "Couldn't update ~/.zshrc: \(error.localizedDescription)"
        }
    }

    private func startTimer() {
        timer?.invalidate()
        timer = Timer.scheduledTimer(withTimeInterval: TimeInterval(max(refreshSeconds, 10)), repeats: true) { [weak self] _ in
            Task { @MainActor in self?.refresh() }
        }
    }

    /// Copies the script and shell hook out of the app so the shell can use them,
    /// keeping them in step with the app's version.
    static func installSupportFiles() {
        let fm = FileManager.default
        let pairs: [(String, URL)] = [("termtime", scriptURL), ("termtime.zsh", hookURL)]
        for (name, dest) in pairs {
            guard let src = Bundle.main.url(forResource: name, withExtension: nil),
                  let data = try? Data(contentsOf: src) else { continue }
            if (try? Data(contentsOf: dest)) == data { continue }
            try? fm.createDirectory(at: dest.deletingLastPathComponent(), withIntermediateDirectories: true)
            try? data.write(to: dest, options: .atomic)
            try? fm.setAttributes([.posixPermissions: 0o755], ofItemAtPath: dest.path)
        }
    }
}

struct TermtimeError: LocalizedError {
    var message: String
    var errorDescription: String? { message }
}

enum ShellHook {
    static var zshrc: URL { FileManager.default.homeDirectoryForCurrentUser.appendingPathComponent(".zshrc") }
    static var backup: URL { FileManager.default.homeDirectoryForCurrentUser.appendingPathComponent(".zshrc.termtime-backup") }
    static let comment = "# Terminal time tracking (Termtime.app)"
    static let line = #"source "$HOME/.termtime/app/shell/termtime.zsh"  # termtime"#

    /// The real file behind ~/.zshrc, so a symlink (e.g. into a dotfiles repo) is kept as a link.
    static var target: URL { zshrc.resolvingSymlinksInPath() }

    static var isInstalled: Bool {
        guard let text = try? String(contentsOf: target, encoding: .utf8) else { return false }
        return text.contains("termtime.zsh")
    }

    /// Appends the hook to ~/.zshrc (never rewrites it). Keeps a one-time backup first.
    static func install() throws {
        guard !isInstalled else { return }
        let fm = FileManager.default
        let file = target
        let block = "\n\(comment)\n\(line)\n"
        if fm.fileExists(atPath: file.path) {
            makeBackup(of: file)
            let h = try FileHandle(forWritingTo: file)
            defer { try? h.close() }
            try h.seekToEnd()
            try h.write(contentsOf: Data(block.utf8))
        } else {
            try Data(block.utf8).write(to: file)
        }
    }

    /// Removes only the lines Termtime added: its comment line and the line ending "# termtime".
    static func uninstall() throws {
        let file = target
        guard let text = try? String(contentsOf: file, encoding: .utf8) else { return }
        var lines = text.components(separatedBy: "\n")
        var out: [String] = []
        var i = 0
        while i < lines.count {
            let l = lines[i]
            let trimmed = l.trimmingCharacters(in: .whitespaces)
            if trimmed == comment || trimmed.hasSuffix("# termtime") {
                // Also drop the blank line install() put before the block.
                if trimmed == comment, let last = out.last, last.trimmingCharacters(in: .whitespaces).isEmpty { out.removeLast() }
                i += 1; continue
            }
            out.append(l); i += 1
        }
        lines = out
        let newText = lines.joined(separator: "\n")
        guard newText != text else { return }
        makeBackup(of: file)
        try Data(newText.utf8).write(to: file)  // writes through to the target, keeping any symlink
    }

    private static func makeBackup(of file: URL) {
        let fm = FileManager.default
        guard !fm.fileExists(atPath: backup.path), let data = try? Data(contentsOf: file) else { return }
        try? data.write(to: backup)
    }
}

enum LaunchAtLogin {
    static var isEnabled: Bool { SMAppService.mainApp.status == .enabled }

    static func set(_ on: Bool) throws {
        if on { try SMAppService.mainApp.register() } else { try SMAppService.mainApp.unregister() }
    }
}
