import SwiftUI

@main
struct TermtimeApp: App {
    @StateObject private var engine = Engine()

    var body: some Scene {
        MenuBarExtra {
            MenuPanel()
                .environmentObject(engine)
        } label: {
            HStack(spacing: 4) {
                Image(nsImage: engine.summary?.active == true ? MenuBarIcon.active : MenuBarIcon.idle)
                if !engine.menuTitle.isEmpty {
                    Text(engine.menuTitle).monospacedDigit()
                }
            }
        }
        .menuBarExtraStyle(.window)

        Window("Termtime Settings", id: "settings") {
            SettingsView()
                .environmentObject(engine)
        }
        .windowResizability(.contentSize)
    }
}
