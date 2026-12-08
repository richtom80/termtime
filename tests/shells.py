"""Run a PowerShell test class once per installed shell (Windows PowerShell 5.1 = "powershell", PowerShell 7 = "pwsh").

    @per_shell
    class Something(unittest.TestCase): ...   # uses self.shell

The decorated name ends up None; unittest finds the generated Something_pwsh, Something_powershell.
"""

import os
import shutil
import sys
import unittest
from pathlib import Path

SHELLS = [s for s in ("pwsh", "powershell") if shutil.which(s)]


def find_tray_exe():
    """The built Termtime.Tray.exe under windows/tray, preferring the most recently built one
    (Debug or Release, any platform/RID). Build it first:
        dotnet build windows/tray/Termtime.Tray -p:Platform=x64
    Returns None if it hasn't been built yet. Skips bin/**/native/Termtime.Tray.exe: that is
    `dotnet publish`'s raw AOT-linker intermediate output, sitting bare (no sibling WinAppSDK
    DLLs) with a mtime that can be newer than the real publish folder's copy."""
    root = Path(__file__).resolve().parent.parent
    candidates = [p for p in (root / "windows" / "tray" / "Termtime.Tray" / "bin").glob("**/Termtime.Tray.exe")
                  if p.parent.name != "native"]
    return max(candidates, key=lambda p: p.stat().st_mtime) if candidates else None


def per_shell(cls):
    mod = sys.modules[cls.__module__]
    for sh in SHELLS:
        name = f"{cls.__name__}_{sh}"
        setattr(mod, name, type(name, (cls,), {"shell": shutil.which(sh), "__module__": cls.__module__}))
    if not SHELLS:
        setattr(mod, f"{cls.__name__}_noshell", unittest.skip("no PowerShell installed")(type(f"{cls.__name__}_noshell", (cls,), {"shell": None, "__module__": cls.__module__})))
    return None


def clean_env(**extra):
    """The environment for a PowerShell child. PowerShell 7 exports a PSModulePath that Windows
    PowerShell 5.1 can't load its own modules from, so children get the default one."""
    env = {k: v for k, v in os.environ.items() if k.lower() != "psmodulepath"}
    env.update(extra)
    # A CI runner has no one to answer a first-run prompt or reach the update server.
    env.update(POWERSHELL_UPDATECHECK="Off", POWERSHELL_TELEMETRY_OPTOUT="1", DOTNET_CLI_TELEMETRY_OPTOUT="1")
    return env


def run(cmd, **kw):
    """subprocess.run for a shell child: closed stdin, captured text output, a timeout."""
    kw.setdefault("timeout", 60)
    return __import__("subprocess").run(cmd, capture_output=True, text=True, stdin=__import__("subprocess").DEVNULL, **kw)
