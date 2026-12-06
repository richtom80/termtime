#!/bin/bash
# Builds Termtime.app from source. Needs Xcode or the command line tools (swift 5.9+).
#   ./build-app.sh            -> app/build/Termtime.app
#   ./build-app.sh --install  -> also copies it to ~/Applications and opens it
set -euo pipefail
cd "$(dirname "$0")"
ROOT="$(cd .. && pwd)"

# The Command Line Tools SDK declares SwiftUI's @State as a macro but doesn't ship its plugin,
# so prefer a full Xcode toolchain when xcode-select points at the CLT and Xcode is installed.
if [[ -z "${DEVELOPER_DIR:-}" && "$(xcode-select -p 2>/dev/null)" == *CommandLineTools* ]]; then
  XCODE_DEV="$(mdfind 'kMDItemCFBundleIdentifier == com.apple.dt.Xcode' 2>/dev/null | head -1)/Contents/Developer"
  [[ -d "$XCODE_DEV" ]] || XCODE_DEV="/Applications/Xcode.app/Contents/Developer"
  [[ -d "$XCODE_DEV" ]] && export DEVELOPER_DIR="$XCODE_DEV"
fi

swift build -c release
BIN="$(swift build -c release --show-bin-path)"

APP="build/Termtime.app"
rm -rf "$APP"
mkdir -p "$APP/Contents/MacOS" "$APP/Contents/Resources"
cp "$BIN/Termtime" "$APP/Contents/MacOS/Termtime"
cp Info.plist "$APP/Contents/Info.plist"
cp icon/Termtime.icns "$APP/Contents/Resources/Termtime.icns"
cp "$ROOT/bin/termtime" "$APP/Contents/Resources/termtime"
cp "$ROOT/shell/termtime.zsh" "$APP/Contents/Resources/termtime.zsh"
codesign --force --sign - "$APP" >/dev/null 2>&1 || echo "note: ad-hoc signing skipped"
echo "Built $(pwd)/$APP"

if [[ "${1:-}" == "--install" ]]; then
  mkdir -p "$HOME/Applications"
  pkill -x Termtime 2>/dev/null || true
  rm -rf "$HOME/Applications/Termtime.app"
  cp -R "$APP" "$HOME/Applications/"
  open "$HOME/Applications/Termtime.app"
  echo "Installed to ~/Applications/Termtime.app and opened it"
fi
