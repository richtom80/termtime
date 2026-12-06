import Foundation

/// What `termtime summary` prints.
struct Summary: Decodable {
    var generated: Int
    var logExists: Bool
    var logPath: String
    var configPath: String
    var active: Bool
    var currentFolder: String?
    var currentProject: String?
    var lastEvent: Int?
    var today: [ProjectTime]
    var week: [ProjectTime]
    var month: [ProjectTime]
    var folders: [FolderTime]
}

struct ProjectTime: Decodable, Identifiable, Hashable {
    var name: String
    var seconds: Int
    var id: String { name }
}

struct FolderTime: Decodable, Identifiable, Hashable {
    var folder: String
    var project: String
    var seconds: Int
    var id: String { folder }
}

/// What `termtime account` prints: the web account this Mac uploads to (never the token).
struct AccountStatus: Decodable, Equatable {
    var connected: Bool
    var server: String?
    var lastSync: Int?
    var lastStatus: String?
    var lastMessage: String?

    static let disconnected = AccountStatus(connected: false, server: nil, lastSync: nil, lastStatus: nil, lastMessage: nil)
}

/// A project on the website that this account can record time on (`termtime projects`).
struct SiteProject: Decodable, Identifiable, Hashable {
    var id: Int
    var name: String
    var client: String?

    var label: String { client.map { "\($0) · \(name)" } ?? name }
}

struct SiteProjects: Decodable {
    var status: String
    var projects: [SiteProject]
}

/// One manual-time entry, adjustment or reversal (`termtime entries --json`). The ledger is append-only.
struct LedgerEntry: Decodable, Identifiable, Equatable {
    var uuid: String
    var shortId: String
    var kind: String          // manual | adjustment | reversal
    var project: String
    var workDate: String      // yyyy-MM-dd
    var minutes: Int          // signed
    var note: String
    var status: String        // pending | synced | rejected: <reason>
    var reversed: Bool

    var id: String { uuid }
    var canUndo: Bool { kind != "reversal" && !reversed && !status.hasPrefix("rejected") }
    var timeText: String {
        "\(minutes < 0 ? "-" : "+")\(abs(minutes) / 60):" + String(format: "%02d", abs(minutes) % 60)
    }
}

/// Mirrors ~/.termtime/config.ini, as `termtime config --json` reads and writes it.
struct TrackerConfig: Codable, Equatable {
    var idleMinutes: Double = 5
    var longCommandMinutes: Double = 0
    var autoProject: String = "git"
    var roots: [String] = ["~/Development"]
    var roundMinutes: Int = 0
    var hideUnassigned: Bool = false
    var projects: [ProjectRule] = []
}

struct ProjectRule: Codable, Equatable, Identifiable {
    var id = UUID()
    var folder: String
    var name: String

    enum CodingKeys: String, CodingKey { case folder, name }

    static func == (a: ProjectRule, b: ProjectRule) -> Bool {
        a.folder == b.folder && a.name == b.name
    }
}

enum Period: String, CaseIterable, Identifiable {
    case today = "Today", week = "This week", month = "This month"
    var id: String { rawValue }
}

enum ExportRange: String, CaseIterable, Identifiable {
    case week = "This week", lastWeek = "Last week", month = "This month", lastMonth = "Last month"
    var id: String { rawValue }
    var flag: String {
        switch self {
        case .week: return "--week"
        case .lastWeek: return "--last-week"
        case .month: return "--month"
        case .lastMonth: return "--last-month"
        }
    }
    var fileStem: String { rawValue.lowercased().replacingOccurrences(of: " ", with: "-") }
}

enum MenuBarStyle: String, CaseIterable, Identifiable {
    case total = "Today's total"
    case projectAndTotal = "Project and today's total"
    case iconOnly = "Icon only"
    var id: String { rawValue }
}

func formatDuration(_ seconds: Int) -> String {
    let minutes = Int((Double(seconds) / 60).rounded())
    return String(format: "%d:%02d", minutes / 60, minutes % 60)
}

func tildePath(_ path: String) -> String {
    let home = FileManager.default.homeDirectoryForCurrentUser.path
    if path == home { return "~" }
    if path.hasPrefix(home + "/") { return "~" + path.dropFirst(home.count) }
    return path
}
