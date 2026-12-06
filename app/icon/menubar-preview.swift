// Renders the menu bar glyph (idle + active) on light and dark bars to menubar-preview.png.
//   cp menubar-preview.swift /tmp/main.swift && swiftc ../Sources/Termtime/MenuBarIcon.swift /tmp/main.swift -o /tmp/mbp && /tmp/mbp
import AppKit
let scale: CGFloat = 8, cell = NSSize(width: 44, height: 26)
let W = Int(cell.width * 2 * scale), H = Int(cell.height * 2 * scale)
let rep = NSBitmapImageRep(bitmapDataPlanes: nil, pixelsWide: W, pixelsHigh: H, bitsPerSample: 8, samplesPerPixel: 4,
                           hasAlpha: true, isPlanar: false, colorSpaceName: .deviceRGB, bytesPerRow: 0, bitsPerPixel: 0)!
NSGraphicsContext.saveGraphicsState()
NSGraphicsContext.current = NSGraphicsContext(bitmapImageRep: rep)
NSGraphicsContext.current!.cgContext.scaleBy(x: scale, y: scale)
for (row, dark) in [false, true].enumerated() {
    let bg: NSColor = dark ? NSColor(white: 0.16, alpha: 1) : NSColor(white: 0.93, alpha: 1)
    let fg: NSColor = dark ? .white : .black
    for (col, active) in [false, true].enumerated() {
        let r = NSRect(x: CGFloat(col) * cell.width, y: CGFloat(1 - row) * cell.height, width: cell.width, height: cell.height)
        bg.setFill(); r.fill()
        let img = MenuBarIcon.make(active: active)
        let tinted = NSImage(size: img.size, flipped: false) { b in
            img.draw(in: b); fg.set(); b.fill(using: .sourceAtop); return true
        }
        tinted.draw(in: NSRect(x: r.midX - img.size.width / 2, y: r.midY - img.size.height / 2, width: img.size.width, height: img.size.height))
    }
}
NSGraphicsContext.restoreGraphicsState()
try! rep.representation(using: .png, properties: [:])!.write(to: URL(fileURLWithPath: CommandLine.arguments.count > 1 ? CommandLine.arguments[1] : "menubar-preview.png"))
