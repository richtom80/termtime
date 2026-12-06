// swift-tools-version:5.9
import PackageDescription

let package = Package(
    name: "Termtime",
    platforms: [.macOS(.v13)],
    targets: [
        .executableTarget(name: "Termtime", path: "Sources/Termtime")
    ]
)
