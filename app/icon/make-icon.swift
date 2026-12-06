// Draws Termtime's app icon (a terminal window with a clock badge) and writes Termtime.icns.
//   swift icon/make-icon.swift   (run from app/; needs iconutil, which ships with macOS)
import AppKit

func draw(_ s: CGFloat) -> NSImage {
    NSImage(size: NSSize(width: s, height: s), flipped: false) { _ in
        let k = s / 1024
        func R(_ x: CGFloat, _ y: CGFloat, _ w: CGFloat, _ h: CGFloat) -> NSRect { NSRect(x: x*k, y: y*k, width: w*k, height: h*k) }

        // Window body with a soft drop shadow
        let body = R(100, 120, 824, 784)
        let bodyPath = NSBezierPath(roundedRect: body, xRadius: 180*k, yRadius: 180*k)
        NSGraphicsContext.saveGraphicsState()
        let sh = NSShadow(); sh.shadowColor = .black.withAlphaComponent(0.35); sh.shadowBlurRadius = 28*k; sh.shadowOffset = NSSize(width: 0, height: -12*k)
        sh.set()
        NSColor(calibratedRed: 0.10, green: 0.11, blue: 0.14, alpha: 1).setFill(); bodyPath.fill()
        NSGraphicsContext.restoreGraphicsState()
        NSGradient(starting: NSColor(calibratedRed: 0.20, green: 0.22, blue: 0.28, alpha: 1),
                   ending: NSColor(calibratedRed: 0.07, green: 0.08, blue: 0.10, alpha: 1))!.draw(in: bodyPath, angle: -90)

        // Title bar
        NSGraphicsContext.saveGraphicsState()
        bodyPath.addClip()
        NSColor.white.withAlphaComponent(0.07).setFill(); R(100, 760, 824, 144).fill()
        NSColor.white.withAlphaComponent(0.10).setFill(); R(100, 758, 824, 3).fill()
        NSGraphicsContext.restoreGraphicsState()
        let dots: [NSColor] = [.init(calibratedRed: 1, green: 0.37, blue: 0.34, alpha: 1),
                               .init(calibratedRed: 1, green: 0.74, blue: 0.18, alpha: 1),
                               .init(calibratedRed: 0.16, green: 0.79, blue: 0.25, alpha: 1)]
        let small = s <= 64  // drop fine detail so 16/32px stay legible
        if !small { for (i, c) in dots.enumerated() { c.setFill(); NSBezierPath(ovalIn: R(190 + CGFloat(i)*70, 810, 44, 44)).fill() } }

        // Prompt  >_
        let green = NSColor(calibratedRed: 0.36, green: 0.92, blue: 0.55, alpha: 1)
        let chevron = NSBezierPath()
        chevron.move(to: NSPoint(x: 220*k, y: 640*k)); chevron.line(to: NSPoint(x: 340*k, y: 545*k)); chevron.line(to: NSPoint(x: 220*k, y: 450*k))
        chevron.lineWidth = 54*k; chevron.lineCapStyle = .round; chevron.lineJoinStyle = .round
        green.setStroke(); chevron.stroke()
        green.setFill(); NSBezierPath(roundedRect: R(385, 420, 120, 54), xRadius: 27*k, yRadius: 27*k).fill()
        // faint "output" lines
        if !small {
            NSColor.white.withAlphaComponent(0.16).setFill()
            NSBezierPath(roundedRect: R(220, 300, 260, 34), xRadius: 17*k, yRadius: 17*k).fill()
            NSBezierPath(roundedRect: R(220, 220, 180, 34), xRadius: 17*k, yRadius: 17*k).fill()
        }

        // Clock badge, bottom right, with a ring cut out of the window behind it
        let c = NSPoint(x: 735*k, y: 300*k), r: CGFloat = 215*k
        NSGraphicsContext.saveGraphicsState()
        let sh2 = NSShadow(); sh2.shadowColor = .black.withAlphaComponent(0.45); sh2.shadowBlurRadius = 24*k; sh2.shadowOffset = NSSize(width: 0, height: -8*k); sh2.set()
        let face = NSBezierPath(ovalIn: NSRect(x: c.x - r, y: c.y - r, width: 2*r, height: 2*r))
        NSColor(calibratedRed: 1, green: 0.72, blue: 0.20, alpha: 1).setFill(); face.fill()
        NSGraphicsContext.restoreGraphicsState()
        NSGradient(starting: NSColor(calibratedRed: 1, green: 0.80, blue: 0.32, alpha: 1),
                   ending: NSColor(calibratedRed: 0.98, green: 0.55, blue: 0.10, alpha: 1))!.draw(in: face, angle: -90)
        let inner = r * 0.78
        NSColor(calibratedWhite: 0.99, alpha: 1).setFill()
        NSBezierPath(ovalIn: NSRect(x: c.x - inner, y: c.y - inner, width: 2*inner, height: 2*inner)).fill()
        // ticks
        let dark = NSColor(calibratedRed: 0.13, green: 0.14, blue: 0.18, alpha: 1)
        dark.setStroke()
        for i in 0..<12 where !small || i % 3 == 0 {
            let a = CGFloat(i) * .pi / 6
            let r1 = inner * (i % 3 == 0 ? 0.74 : 0.82), r2 = inner * 0.92
            let t = NSBezierPath(); t.lineWidth = (i % 3 == 0 ? 16 : 9)*k; t.lineCapStyle = .round
            t.move(to: NSPoint(x: c.x + sin(a)*r1, y: c.y + cos(a)*r1)); t.line(to: NSPoint(x: c.x + sin(a)*r2, y: c.y + cos(a)*r2)); t.stroke()
        }
        // hands at about 10:10
        func hand(_ angle: CGFloat, _ len: CGFloat, _ w: CGFloat, _ col: NSColor) {
            let p = NSBezierPath(); p.lineWidth = w*k; p.lineCapStyle = .round
            p.move(to: c); p.line(to: NSPoint(x: c.x + sin(angle)*len, y: c.y + cos(angle)*len)); col.setStroke(); p.stroke()
        }
        hand(-.pi/3.0, inner*0.48, 26, dark)
        hand(.pi/3.0, inner*0.66, 20, dark)
        dark.setFill(); NSBezierPath(ovalIn: NSRect(x: c.x - 22*k, y: c.y - 22*k, width: 44*k, height: 44*k)).fill()
        return true
    }
}

func png(_ img: NSImage, _ px: Int) -> Data {
    let rep = NSBitmapImageRep(bitmapDataPlanes: nil, pixelsWide: px, pixelsHigh: px, bitsPerSample: 8, samplesPerPixel: 4,
                               hasAlpha: true, isPlanar: false, colorSpaceName: .deviceRGB, bytesPerRow: 0, bitsPerPixel: 0)!
    rep.size = NSSize(width: px, height: px)
    NSGraphicsContext.saveGraphicsState()
    NSGraphicsContext.current = NSGraphicsContext(bitmapImageRep: rep)
    draw(CGFloat(px)).draw(in: NSRect(x: 0, y: 0, width: px, height: px))
    NSGraphicsContext.restoreGraphicsState()
    return rep.representation(using: .png, properties: [:])!
}

let fm = FileManager.default
let dir = URL(fileURLWithPath: CommandLine.arguments.count > 1 ? CommandLine.arguments[1] : "icon")
let set = dir.appendingPathComponent("Termtime.iconset")
try? fm.removeItem(at: set)
try fm.createDirectory(at: set, withIntermediateDirectories: true)
for base in [16, 32, 128, 256, 512] {
    try png(draw(CGFloat(base)), base).write(to: set.appendingPathComponent("icon_\(base)x\(base).png"))
    try png(draw(CGFloat(base*2)), base*2).write(to: set.appendingPathComponent("icon_\(base)x\(base)@2x.png"))
}
try png(draw(0), 512).write(to: dir.appendingPathComponent("preview.png"))
let p = Process()
p.executableURL = URL(fileURLWithPath: "/usr/bin/iconutil")
p.arguments = ["-c", "icns", set.path, "-o", dir.appendingPathComponent("Termtime.icns").path]
try p.run(); p.waitUntilExit()
try? fm.removeItem(at: set)
print(p.terminationStatus == 0 ? "Wrote \(dir.path)/Termtime.icns" : "iconutil failed")
