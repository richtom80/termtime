import AppKit

/// Menu bar glyph: a terminal window outline with a small clock in the bottom-right corner.
/// Template image, so macOS tints it for light and dark menu bars. `active` fills the window.
enum MenuBarIcon {
    static let idle = make(active: false)
    static let active = make(active: true)

    static func make(active: Bool) -> NSImage {
        let size = NSSize(width: 20, height: 18)
        let img = NSImage(size: size, flipped: false) { _ in
            let win = NSRect(x: 1, y: 2.5, width: 16, height: 13)
            let clockC = NSPoint(x: 14.5, y: 4.5), clockR: CGFloat = 4.5

            // Everything except a gap ring around the clock
            NSGraphicsContext.saveGraphicsState()
            let clip = NSBezierPath(rect: NSRect(origin: .zero, size: size))
            clip.appendOval(in: NSRect(x: clockC.x - clockR - 1.3, y: clockC.y - clockR - 1.3,
                                       width: 2 * (clockR + 1.3), height: 2 * (clockR + 1.3)))
            clip.windingRule = .evenOdd
            clip.addClip()

            let frame = NSBezierPath(roundedRect: win.insetBy(dx: 0.75, dy: 0.75), xRadius: 2.5, yRadius: 2.5)
            frame.lineWidth = 1.5
            NSColor.black.setStroke(); NSColor.black.setFill()
            if active { frame.fill() } else { frame.stroke() }

            // Prompt  >_  (knocked out of the fill when active)
            let ctx = NSGraphicsContext.current!
            if active { ctx.compositingOperation = .destinationOut }
            let chev = NSBezierPath()
            chev.move(to: NSPoint(x: 3.75, y: 12.5)); chev.line(to: NSPoint(x: 6.5, y: 10.25)); chev.line(to: NSPoint(x: 3.75, y: 8))
            chev.lineWidth = 1.5; chev.lineCapStyle = .round; chev.lineJoinStyle = .round
            chev.stroke()
            let cursor = NSBezierPath(); cursor.move(to: NSPoint(x: 7.25, y: 8)); cursor.line(to: NSPoint(x: 9, y: 8))
            cursor.lineWidth = 1.5; cursor.lineCapStyle = .round; cursor.stroke()
            ctx.compositingOperation = .sourceOver
            NSGraphicsContext.restoreGraphicsState()

            // Clock
            let face = NSBezierPath(ovalIn: NSRect(x: clockC.x - clockR + 0.6, y: clockC.y - clockR + 0.6,
                                                   width: 2 * clockR - 1.2, height: 2 * clockR - 1.2))
            face.lineWidth = 1.2
            NSColor.black.setStroke(); face.stroke()
            let hands = NSBezierPath()
            hands.move(to: NSPoint(x: clockC.x, y: clockC.y + 2.4)); hands.line(to: clockC); hands.line(to: NSPoint(x: clockC.x + 1.8, y: clockC.y))
            hands.lineWidth = 1.1; hands.lineCapStyle = .round; hands.lineJoinStyle = .round; hands.stroke()
            return true
        }
        img.isTemplate = true
        img.accessibilityDescription = active ? "Termtime, tracking" : "Termtime"
        return img
    }
}
