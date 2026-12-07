"""The PowerShell hook, run under real pwsh (skipped if pwsh isn't installed).
Run: python3 -m unittest discover -s tests"""

import importlib.machinery
import importlib.util
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

from shells import per_shell
from pathlib import Path

HERE = Path(__file__).resolve().parent
HOOK = HERE.parent / "shell" / "termtime.ps1"
loader = importlib.machinery.SourceFileLoader("termtime_ps", str(HERE.parent / "bin" / "termtime"))
spec = importlib.util.spec_from_loader("termtime_ps", loader)
tt = importlib.util.module_from_spec(spec)
sys.modules["termtime_ps"] = tt
loader.exec_module(tt)



@per_shell
class PowerShellHook(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.dir = Path(self.tmp, "data")
        self.work = Path(self.tmp, "work dir")  # a space, to catch quoting mistakes
        self.work.mkdir()

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def run_ps(self, body: str, env_extra=None, pre: str = "") -> subprocess.CompletedProcess:
        script = f"{pre}\n. '{HOOK}' -Force\n{body}"
        env = dict(os.environ, TERMTIME_DIR=str(self.dir), HOME=self.tmp, USERPROFILE=self.tmp)
        env.update(env_extra or {})
        return subprocess.run([self.shell, "-NoProfile", "-NonInteractive", "-Command", script],
                              capture_output=True, text=True, env=env, timeout=60)

    def events(self, with_exit=False):
        ev = tt.read_events(self.dir / "activity.log")
        return ev if with_exit else [e for e in ev if e.kind != "exit"]

    def test_start_then_cd_and_prompt_with_the_folder(self):
        r = self.run_ps(f"Set-Location -LiteralPath '{self.work}'\n$null = prompt")
        self.assertEqual(r.returncode, 0, r.stderr)
        ev = self.events()
        self.assertEqual([e.kind for e in ev], ["start", "cd", "prompt"])
        self.assertEqual(Path(ev[1].folder).resolve(), self.work.resolve())
        self.assertTrue(ev[0].session.startswith("ps-"))

    def test_closing_the_session_logs_exit_so_the_last_span_ends_there(self):
        r = self.run_ps("$null = prompt")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual([e.kind for e in self.events(with_exit=True)][-1], "exit")

    def test_prompt_without_a_folder_change_logs_only_prompt(self):
        r = self.run_ps("$null = prompt\n$null = prompt")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual([e.kind for e in self.events()], ["start", "prompt", "prompt"])

    def test_command_is_logged_but_never_its_text(self):
        r = self.run_ps("$keep = __termtime_history 'deploy --secret-token abc123'\nWrite-Output \"keep=$keep\"")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("keep=True", r.stdout)
        log = (self.dir / "activity.log").read_text()
        self.assertEqual([e.kind for e in self.events()], ["start", "cmd"])
        self.assertNotIn("secret", log)

    def test_the_users_own_prompt_and_exit_code_survive(self):
        r = self.run_ps("$global:LASTEXITCODE = 7\n$p = prompt\nWrite-Output \"p=$p code=$global:LASTEXITCODE\"", pre="function global:prompt { 'MY> ' }")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("p=MY> ", r.stdout)
        self.assertIn("code=7", r.stdout)
        self.assertIn("prompt", [e.kind for e in self.events()])   # ...and we still logged around it

    def test_non_folder_locations_are_not_logged(self):
        r = self.run_ps("Set-Location Env:\n$null = prompt")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertFalse(any("Env:" in e.folder for e in self.events()))

    def test_loading_twice_does_not_double_log(self):
        r = self.run_ps(". '" + str(HOOK) + "' -Force\n$null = prompt")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual([e.kind for e in self.events()].count("prompt"), 1)

    def test_a_broken_log_location_never_breaks_the_prompt(self):
        blocker = Path(self.tmp, "blocker")
        blocker.write_text("a file, not a folder")
        r = self.run_ps("$p = prompt\nWrite-Output \"ok=$($p.Length -gt 0)\"", {"TERMTIME_DIR": str(blocker / "sub")})
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("ok=True", r.stdout)

    def test_not_interactive_means_not_tracking(self):
        script = f". '{HOOK}'\n$null = prompt"  # no -Force: a script run, not a person at a prompt
        env = dict(os.environ, TERMTIME_DIR=str(self.dir), HOME=self.tmp, USERPROFILE=self.tmp)
        r = subprocess.run([self.shell, "-NoProfile", "-NonInteractive", "-Command", script],
                           capture_output=True, text=True, env=env, timeout=60, stdin=subprocess.DEVNULL)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertFalse((self.dir / "activity.log").exists())


if __name__ == "__main__":
    unittest.main()
