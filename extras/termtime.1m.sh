#!/bin/bash
# SwiftBar / xbar menu bar plugin: shows today's tracked time, refreshed every minute.
# Install SwiftBar (brew install --cask swiftbar), then copy or link this file into
# its plugin folder. Set TERMTIME below if termtime isn't on SwiftBar's PATH.

TERMTIME="${TERMTIME:-$HOME/.termtime/app/bin/termtime}"
export PATH="/usr/local/bin:/opt/homebrew/bin:/usr/bin:$PATH"

out="$(python3 "$TERMTIME" status 2>/dev/null)"
today="$(printf '%s\n' "$out" | awk '/^Today/ {print $2}')"

echo "⏱ ${today:-0:00}"
echo "---"
printf '%s\n' "$out" | awk '/^    / {sub(/^ +/, ""); print $0 " | font=Menlo"}'
echo "---"
echo "This week… | bash=/bin/bash param1=-c param2='python3 \"$TERMTIME\" report; read -n1' terminal=true"
echo "Export this week to Desktop | bash=/bin/bash param1=-c param2='python3 \"$TERMTIME\" csv -o \"$HOME/Desktop/timesheet-$(date +%Y-%m-%d).csv\"' terminal=false refresh=true"
echo "Edit settings | bash=/usr/bin/open param1=-t param2=$HOME/.termtime/config.ini terminal=false"
