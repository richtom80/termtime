"""windows/install.ps1, run under pwsh against a temp folder (skipped if pwsh isn't installed)."""

import os
import shutil
import subprocess
import tempfile
import unittest

from shells import per_shell
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
INSTALL = ROOT / "windows" / "install.ps1"


@per_shell
class Installer(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp())
        self.prefix = self.tmp / "app"
        self.p1 = self.tmp / "docs" / "WindowsPowerShell" / "profile.ps1"
        self.p2 = self.tmp / "docs" / "PowerShell" / "profile.ps1"

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def run_install(self, *extra):
        cmd = [self.shell, "-NoProfile", "-NonInteractive", "-File", str(INSTALL), "-Prefix", str(self.prefix),
               "-ProfilePaths", f"{self.p1},{self.p2}", "-SkipPath", "-SkipTray", "-SkipClink", *extra]
        return subprocess.run(cmd, capture_output=True, text=True, timeout=120, env=dict(os.environ))

    def test_copies_the_files_and_hooks_the_profiles(self):
        r = self.run_install()
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        for f in ("bin/termtime", "bin/termtime.cmd", "shell/termtime.ps1", "windows/Termtime-Tray.ps1", "windows/clink/termtime.lua", "windows/icon.png"):
            self.assertTrue((self.prefix / f).exists(), f)
        for p in (self.p1, self.p2):
            text = p.read_text()
            self.assertEqual(text.count("# termtime"), 1)
            self.assertIn("termtime.ps1", text)

    def test_running_it_twice_adds_the_profile_line_once(self):
        self.run_install()
        self.run_install()
        self.assertEqual(self.p1.read_text().count("# termtime"), 1)

    def test_an_existing_profile_is_kept_and_backed_up(self):
        self.p1.parent.mkdir(parents=True)
        self.p1.write_text("Set-Alias ll Get-ChildItem\n")
        self.run_install()
        text = self.p1.read_text()
        self.assertIn("Set-Alias ll Get-ChildItem", text)
        self.assertLess(text.index("Set-Alias"), text.index("# termtime"))   # ours goes last, after prompt themes
        self.assertEqual((self.p1.parent / "profile.ps1.termtime-backup").read_text(), "Set-Alias ll Get-ChildItem\n")

    def test_remove_takes_out_only_our_line_and_the_install(self):
        self.p1.parent.mkdir(parents=True)
        self.p1.write_text("Set-Alias ll Get-ChildItem\n")
        self.run_install()
        r = self.run_install("-Remove")
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertEqual(self.p1.read_text(), "Set-Alias ll Get-ChildItem\n")
        self.assertFalse(self.prefix.exists())

    def test_the_installed_hook_tracks_a_session(self):
        self.run_install()
        data = self.tmp / "data"
        script = f". '{self.prefix / 'shell' / 'termtime.ps1'}' -Force; $null = prompt"
        env = dict(os.environ, TERMTIME_DIR=str(data))
        r = subprocess.run([self.shell, "-NoProfile", "-NonInteractive", "-Command", script], capture_output=True, text=True, env=env, timeout=60)
        self.assertEqual(r.returncode, 0, r.stderr)
        kinds = [l.split("\t")[2] for l in (data / "activity.log").read_text().splitlines()]
        self.assertIn("prompt", kinds)


if __name__ == "__main__":
    unittest.main()
