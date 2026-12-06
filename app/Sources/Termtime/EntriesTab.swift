import SwiftUI

/// Add time Termtime did not record, adjust a day, and see the audit trail. Entries are never edited or
/// deleted: undoing one adds a reversing row. Everything is uploaded to the website by the normal sync.
struct EntriesTab: View {
    @EnvironmentObject var engine: Engine
    @State private var adjust = false
    @State private var project = ""
    @State private var date = Date()
    @State private var duration = ""
    @State private var note = ""
    @State private var saving = false
    @State private var undoing: LedgerEntry?
    @State private var undoNote = ""

    private var canSave: Bool {
        !project.trimmingCharacters(in: .whitespaces).isEmpty
            && !duration.trimmingCharacters(in: .whitespaces).isEmpty
            && !note.trimmingCharacters(in: .whitespaces).isEmpty && !saving
    }

    var body: some View {
        Form {
            Section("Add time or adjust a day") {
                Picker("Type", selection: $adjust) {
                    Text("Add time").tag(false)
                    Text("Adjust (+/-)").tag(true)
                }
                .pickerStyle(.segmented)

                if engine.siteProjects.isEmpty {
                    TextField("Project (as named on the website)", text: $project)
                } else {
                    Picker("Project", selection: $project) {
                        Text("Choose…").tag("")
                        ForEach(engine.siteProjects) { Text($0.label).tag($0.name) }
                    }
                }
                DatePicker("Day", selection: $date, in: ...Date(), displayedComponents: .date)
                TextField(adjust ? "Time, e.g. -45m or +1h" : "Time, e.g. 1h30m", text: $duration)
                TextField("Note (required, kept in the audit trail)", text: $note)
                HStack {
                    Spacer()
                    Button(adjust ? "Save adjustment" : "Add time") {
                        saving = true
                        Task {
                            if await engine.addEntry(adjust: adjust, project: project, date: date, duration: duration, note: note) {
                                duration = ""
                                note = ""
                            }
                            saving = false
                        }
                    }
                    .buttonStyle(.borderedProminent)
                    .disabled(!canSave)
                }
            }

            Section("History") {
                if engine.entries.isEmpty {
                    Text("No manual time or adjustments yet.").foregroundStyle(.secondary)
                }
                ForEach(engine.entries) { e in
                    VStack(alignment: .leading, spacing: 2) {
                        HStack {
                            Text("\(e.workDate)  \(e.project)").fontWeight(.medium)
                            Spacer()
                            Text(e.timeText).monospacedDigit()
                        }
                        Text(e.note).font(.callout)
                        HStack(spacing: 8) {
                            Text(e.kind + (e.reversed ? " · undone" : ""))
                            Text(e.status).foregroundStyle(e.status.hasPrefix("rejected") ? .red : .secondary)
                            Spacer()
                            if e.canUndo {
                                Button("Undo") { undoing = e; undoNote = "" }.buttonStyle(.link)
                            }
                        }
                        .font(.caption).foregroundStyle(.secondary)
                    }
                    .padding(.vertical, 2)
                }
                Text("Entries are never edited or deleted. Undoing one adds a reversing row, so the website's project and accounting views see what changed and why.")
                    .font(.caption).foregroundStyle(.secondary)
            }
        }
        .formStyle(.grouped)
        .onAppear { engine.loadEntries(); engine.loadSiteProjects() }
        .sheet(item: $undoing) { e in
            VStack(alignment: .leading, spacing: 12) {
                Text("Undo \(e.timeText) on \(e.project) for \(e.workDate)?").font(.headline)
                TextField("Why? (required)", text: $undoNote)
                HStack {
                    Spacer()
                    Button("Cancel") { undoing = nil }
                    Button("Undo entry") {
                        Task {
                            if await engine.undoEntry(e, note: undoNote) { undoing = nil }
                        }
                    }
                    .buttonStyle(.borderedProminent)
                    .disabled(undoNote.trimmingCharacters(in: .whitespaces).isEmpty)
                }
            }
            .padding(20)
            .frame(width: 380)
        }
    }
}
