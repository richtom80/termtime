"""Run a PowerShell test class once per installed shell (Windows PowerShell 5.1 = "powershell", PowerShell 7 = "pwsh").

    @per_shell
    class Something(unittest.TestCase): ...   # uses self.shell

The decorated name ends up None; unittest finds the generated Something_pwsh, Something_powershell.
"""

import os
import shutil
import sys
import unittest

SHELLS = [s for s in ("pwsh", "powershell") if shutil.which(s)]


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
    return env
