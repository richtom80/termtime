import SwiftUI

/// The panel that drops down from the menu bar icon.
struct MenuPanel: View {
    @EnvironmentObject var engine: Engine
    @Environment(\.openWindow) private var openWindow
    @State private var period: Period = .today

    private var rows: [ProjectTime] {
        guard let s = engine.summary else { return [] }
        switch period {
        case .today: return s.today
        case .week: return s.week
        case .month: return s.month
        }
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            header
            if !engine.hookInstalled {
                setupBanner
            } else if engine.summary?.logExists == false {
                HStack {
                    Image(systemName: "terminal").foregroundStyle(.secondary)
                    Text("Open a new Terminal tab to start tracking").font(.callout)
                }
                .padding(8)
            }
            Picker("", selection: $period) {
                ForEach(Period.allCases) { Text($0.rawValue).tag($0) }
            }
            .pickerStyle(.segmented)
            .labelsHidden()

            projectList

            if let err = engine.lastError {
                Text(err).font(.caption).foregroundStyle(.red).lineLimit(3)
            }
            if engine.account.connected { syncRow }
            Divider()
            footer
        }
        .padding(12)
        .frame(width: 320)
        .onAppear { engine.refresh() }
    }

    private var header: some View {
        HStack {
            Circle()
                .fill(engine.summary?.active == true ? Color.green : Color.secondary.opacity(0.4))
                .frame(width: 8, height: 8)
            VStack(alignment: .leading, spacing: 1) {
                if engine.summary?.active == true, let p = engine.summary?.currentProject {
                    Text("Working on \(p)").font(.headline)
                } else {
                    Text("Idle").font(.headline)
                }
                if let f = engine.summary?.currentFolder {
                    Text(tildePath(f)).font(.caption).foregroundStyle(.secondary)
                        .lineLimit(1).truncationMode(.middle)
                }
            }
            Spacer()
            Text(formatDuration(engine.todayTotal)).font(.title3.monospacedDigit())
        }
    }

    private var setupBanner: some View {
        HStack {
            Image(systemName: "exclamationmark.triangle.fill").foregroundStyle(.yellow)
            Text("Tracking isn't set up in your shell yet.").font(.callout)
            Spacer()
            Button("Set up…") { openSettings() }
        }
        .padding(8)
        .background(RoundedRectangle(cornerRadius: 6).fill(Color.yellow.opacity(0.12)))
    }

    private var projectList: some View {
        let total = max(rows.reduce(0) { $0 + $1.seconds }, 1)
        return VStack(alignment: .leading, spacing: 6) {
            if rows.isEmpty {
                Text("No activity recorded yet.").foregroundStyle(.secondary).padding(.vertical, 8)
            }
            ForEach(rows.prefix(12)) { row in
                VStack(alignment: .leading, spacing: 2) {
                    HStack {
                        Text(row.name).lineLimit(1)
                        Spacer()
                        Text(formatDuration(row.seconds)).monospacedDigit()
                    }
                    GeometryReader { geo in
                        Capsule().fill(Color.accentColor.opacity(0.7))
                            .frame(width: geo.size.width * CGFloat(row.seconds) / CGFloat(total))
                    }
                    .frame(height: 4)
                }
            }
            if !rows.isEmpty {
                HStack {
                    Text("Total").bold()
                    Spacer()
                    Text(formatDuration(rows.reduce(0) { $0 + $1.seconds })).bold().monospacedDigit()
                }
                .padding(.top, 2)
            }
        }
    }

    private var syncRow: some View {
        let state = engine.syncDescription
        return HStack(spacing: 6) {
            Image(systemName: engine.syncing ? "arrow.triangle.2.circlepath.icloud"
                  : (state.healthy ? "icloud" : "exclamationmark.icloud"))
                .foregroundStyle(state.healthy ? Color.secondary : Color.orange)
            Text(engine.syncing ? "Syncing…" : state.text)
                .font(.caption).foregroundStyle(.secondary).lineLimit(2)
            Spacer()
            Button("Sync now") { engine.syncNow() }
                .font(.caption).buttonStyle(.borderless).disabled(engine.syncing)
        }
    }

    private var footer: some View {
        HStack {
            Menu("Export CSV") {
                ForEach(ExportRange.allCases) { r in
                    Button(r.rawValue) { engine.exportCSV(r) }
                }
            }
            .menuStyle(.borderlessButton)
            .fixedSize()
            Spacer()
            Button { engine.refresh() } label: { Image(systemName: "arrow.clockwise") }
                .help("Refresh now")
            Button { openSettings() } label: { Image(systemName: "gearshape") }
                .help("Settings")
            Button { NSApp.terminate(nil) } label: { Image(systemName: "power") }
                .help("Quit Termtime")
        }
        .buttonStyle(.borderless)
    }

    private func openSettings() {
        openWindow(id: "settings")
        NSApp.activate(ignoringOtherApps: true)
    }
}
