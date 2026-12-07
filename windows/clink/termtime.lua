-- termtime.lua: log Command Prompt (cmd.exe) activity per folder, via Clink (https://chrisant996.github.io/clink/).
--
-- cmd.exe has no hooks of its own, so plain cmd can't be tracked; with Clink installed this runs
-- in every cmd window, including cmd tabs in Windows Terminal. windows\install.ps1 registers it.
--
-- It writes the same log as the zsh and PowerShell hooks, one line per event:
--   <epoch>\t<session>\t<event>\t<folder>
-- Command text is never logged, only the folder. Nothing leaves your PC.

local home = os.getenv("USERPROFILE") or os.getenv("HOME") or "."
local dir = os.getenv("TERMTIME_DIR") or (home .. "\\.termtime")
local logpath = os.getenv("TERMTIME_LOG") or (dir .. "\\activity.log")
local pid = (os.getpid and os.getpid()) or math.floor(os.clock() * 1000)
local session = "cmd-" .. tostring(pid)
local last_cwd = nil

local function log(kind, folder)
    folder = (folder or os.getcwd() or ""):gsub("[\t\r\n]", " ")
    -- "ab": append, binary, so lines end in a plain \n like the other hooks.
    local f = io.open(logpath, "ab")
    if not f then
        os.mkdir(dir)
        f = io.open(logpath, "ab")
    end
    if f then
        f:write(os.time(), "\t", session, "\t", kind, "\t", folder, "\n")
        f:close()
    end
end

-- A prompt is about to appear: the last command finished (or this is a new window).
clink.onbeginedit(function()
    local cwd = os.getcwd()
    if cwd and cwd ~= last_cwd then
        last_cwd = cwd
        log("cd", cwd)
    end
    log("prompt", cwd)
end)

-- Enter was pressed on a line. We see its text and ignore it.
clink.onendedit(function(line)
    if line and line:match("%S") then
        log("cmd")
    end
end)

log("start")
last_cwd = os.getcwd()
