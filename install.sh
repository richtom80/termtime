#!/bin/bash
# Copies termtime into ~/.termtime/app and links the command into ~/.local/bin.
# It does NOT edit ~/.zshrc: it prints the one line to add yourself.
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
DEST="$HOME/.termtime/app"
BIN="$HOME/.local/bin"

mkdir -p "$DEST" "$BIN"
cp -R "$SRC/bin" "$SRC/shell" "$SRC/extras" "$DEST/"
chmod +x "$DEST/bin/termtime" "$DEST/extras/termtime.1m.sh"
ln -sf "$DEST/bin/termtime" "$BIN/termtime"
"$DEST/bin/termtime" config >/dev/null

cat <<EOF
Installed to $DEST
Settings: $HOME/.termtime/config.ini

To start tracking, add this line to the end of ~/.zshrc and open a new Terminal tab:

    source "$DEST/shell/termtime.zsh"

If 'termtime' isn't found, also add:  export PATH="\$HOME/.local/bin:\$PATH"
EOF
