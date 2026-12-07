"""The tray app's menu content (-Preview), run under pwsh against the real CLI (skipped without pwsh)."""

import os
import shutil
import subprocess
import sys
import tempfile
import time
import unittest

from shells import clean_env, per_shell
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TRAY = ROOT / "windows" / "Termtime-Tray.ps1"


@per_shell
class TrayPreview(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp())
        self.data = self.tmp / "data"
        self.data.mkdir()
        if os.name == "nt":
            self.cli = self.tmp / "tt.cmd"
            self.cli.write_text(f'@"{sys.executable}" "{ROOT / "bin" / "termtime"}" %*\r\n')
        else:
            self.cli = self.tmp / "tt"
            self.cli.write_text(f'#!/bin/sh\nexec "{sys.executable}" "{ROOT / "bin" / "termtime"}" "$@"\n')
            self.cli.chmod(0o755)

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def preview(self):
        env = clean_env(TERMTIME_DIR=str(self.data), TERMTIME_CLI=str(self.cli))
        r = subprocess.run([self.shell, "-NoProfile", "-NonInteractive", "-File", str(TRAY), "-Preview"],
                           capture_output=True, text=True, env=env, timeout=60)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        return r.stdout.splitlines()

    def test_empty_log_says_so_instead_of_failing(self):
        lines = self.preview()
        self.assertEqual(lines[0], "Termtime 0:00 today")
        self.assertTrue(any("nothing recorded yet" in l for l in lines))
        self.assertTrue(any("No activity yet" in l for l in lines))

    def test_shows_today_per_project_and_totals(self):
        (self.data / "config.ini").write_text("[settings]\nauto_project = none\n[projects]\n/w/acme = Acme\n")
        now = int(time.time())
        rows = [(now - 120, "start"), (now - 60, "cmd"), (now, "prompt")]
        (self.data / "activity.log").write_text("".join(f"{t}\tps-1\t{k}\t/w/acme\n" for t, k in rows))
        lines = self.preview()
        self.assertEqual(lines[0], "Termtime 0:02 today (tracking)")
        self.assertIn("Today   0:02", lines)
        self.assertIn("   Acme   0:02", lines)
        self.assertTrue(any(l.startswith("This week") for l in lines))
        self.assertIn("Now: Acme", lines)

    def test_a_missing_python_is_explained(self):
        self.cli.write_text("#!/bin/sh\nexit 1\n") if os.name != "nt" else self.cli.write_text("@exit /b 1\r\n")
        self.assertIn("could not read your time", self.preview()[1])


if __name__ == "__main__":
    unittest.main()
