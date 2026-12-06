# termtime.zsh: log Terminal activity per folder so `termtime` can build timesheets.
#
# Source this from ~/.zshrc:
#   source /path/to/termtime/shell/termtime.zsh
#
# Each line in the log is: <epoch>\t<session>\t<event>\t<pwd>
#   events: start, cd, cmd (command run), prompt (command finished), key (typing), exit
# Nothing leaves your Mac. Command text is never logged, only the folder.

[[ -o interactive ]] || return 0

: ${TERMTIME_DIR:="$HOME/.termtime"}
: ${TERMTIME_LOG:="$TERMTIME_DIR/activity.log"}
: ${TERMTIME_KEY_THROTTLE:=30}   # seconds between "key" events while typing

[[ -d "$TERMTIME_DIR" ]] || mkdir -p "$TERMTIME_DIR"

zmodload zsh/datetime 2>/dev/null   # provides $EPOCHSECONDS without forking

typeset -g _termtime_session="${TTY##*/}-$$"
typeset -g _termtime_last_key=0

_termtime_log() {
  # $1 = event. Tabs/newlines in the path are replaced so the log stays one line per event.
  local p="${PWD//$'\t'/ }"
  p="${p//$'\n'/ }"
  print -r -- "${EPOCHSECONDS}"$'\t'"${_termtime_session}"$'\t'"$1"$'\t'"$p" >>| "$TERMTIME_LOG"
}

_termtime_preexec() { _termtime_log cmd }
_termtime_precmd()  { _termtime_log prompt }
_termtime_chpwd()   { _termtime_log cd }
_termtime_exit()    { _termtime_log exit }

# Typing at the prompt counts as activity, throttled so we write at most one line per 30s.
_termtime_keypress() {
  if (( EPOCHSECONDS - _termtime_last_key >= TERMTIME_KEY_THROTTLE )); then
    _termtime_last_key=$EPOCHSECONDS
    _termtime_log key
  fi
}

autoload -Uz add-zsh-hook add-zle-hook-widget
add-zsh-hook preexec _termtime_preexec
add-zsh-hook precmd  _termtime_precmd
add-zsh-hook chpwd   _termtime_chpwd
add-zsh-hook zshexit _termtime_exit
add-zle-hook-widget line-pre-redraw _termtime_keypress 2>/dev/null

_termtime_log start
