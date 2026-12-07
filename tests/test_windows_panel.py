"""The tray app's rich panel data model (--preview-model), run against the real CLI.

Mirrors test_windows_tray.py's approach: the WinUI rendering itself can't run headless in CI,
but all of its data (bars, percentages, sync wording, hook detection) comes from plain functions
that --preview-model prints as JSON, so that logic is covered here (skipped if not built).
"""

import json
import os
import shutil
import sys
import tempfile
import time
import unittest

from shells import clean_env, find_tray_exe, run
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TRAY_EXE = find_tray_exe()


@unittest.skipUnless(TRAY_EXE, "Termtime.Tray.exe not built - see shells.find_tray_exe")
class PanelModel(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp())
        self.data = self.tmp / "data"
        self.data.mkdir()
        self.no_hook_profile = self.tmp / "no-such-profile.ps1"
        if os.name == "nt":
            self.cli = self.tmp / "tt.cmd"
            self.cli.write_text(f'@"{sys.executable}" "{ROOT / "bin" / "termtime"}" %*\r\n')
        else:
            self.cli = self.tmp / "tt"
            self.cli.write_text(f'#!/bin/sh\nexec "{sys.executable}" "{ROOT / "bin" / "termtime"}" "$@"\n')
            self.cli.chmod(0o755)

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def model(self, *extra):
        env = clean_env(TERMTIME_DIR=str(self.data), TERMTIME_CLI=str(self.cli))
        r = run([str(TRAY_EXE), "--preview-model",
                 "--profile-paths", str(self.no_hook_profile), *extra], env=env, timeout=60)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        return json.loads(r.stdout)

    def write_activity(self):
        self.data.joinpath("config.ini").write_text(
            "[settings]\nauto_project = none\n[projects]\n/w/acme = Acme\n/w/other = Other\n")
        now = int(time.time())
        rows = [
            (now - 600, "start", "/w/acme"), (now - 540, "cmd", "/w/acme"), (now - 480, "prompt", "/w/acme"),
            (now - 120, "start", "/w/other"), (now - 60, "cmd", "/w/other"), (now, "prompt", "/w/other"),
        ]
        self.data.joinpath("activity.log").write_text(
            "".join(f"{t}\tps-1\t{k}\t{f}\n" for t, k, f in rows))

    def connect(self, last_status="ok", last_sync=None):
        self.data.joinpath("server.json").write_text(json.dumps({"server": "https://x.test", "token": "t"}))
        self.data.joinpath("sync-status.json").write_text(json.dumps({
            "last_sync": last_sync if last_sync is not None else int(time.time()),
            "last_status": last_status, "last_message": "",
        }))

    def test_empty_log_has_no_rows_and_is_not_connected(self):
        m = self.model()
        self.assertFalse(m["hasRows"])
        self.assertEqual(m["totalText"], "0:00")
        self.assertEqual(m["todayText"], "0:00")
        self.assertFalse(m["connected"])
        self.assertEqual(m["syncText"], "Not connected")
        self.assertTrue(m["syncHealthy"])

    def test_rows_are_sorted_with_correct_percentages(self):
        self.write_activity()
        m = self.model()
        self.assertTrue(m["active"])
        self.assertEqual(m["currentProject"], "Other")
        names = [r["name"] for r in m["rows"]]
        self.assertEqual(names, ["Acme", "Other"])
        acme, other = m["rows"]
        self.assertEqual(acme["seconds"], 420)
        self.assertEqual(other["seconds"], 120)
        self.assertAlmostEqual(acme["pct"], 420 / 540, places=6)
        self.assertAlmostEqual(other["pct"], 120 / 540, places=6)
        self.assertEqual(m["totalText"], "0:09")

    def test_period_selects_week_or_month_totals(self):
        self.write_activity()
        week = self.model("--period", "week")
        month = self.model("--period", "month")
        self.assertEqual(week["period"], "week")
        self.assertEqual(month["period"], "month")
        self.assertEqual(week["totalText"], "0:09")
        self.assertEqual(month["totalText"], "0:09")

    def test_hook_not_installed_when_profile_has_no_marker(self):
        self.no_hook_profile.write_text("# nothing here\n")
        m = self.model()
        self.assertFalse(m["hookInstalled"])

    def test_hook_installed_when_profile_has_marker(self):
        self.no_hook_profile.write_text(". 'C:/x/termtime.ps1'  # termtime\n")
        m = self.model()
        self.assertTrue(m["hookInstalled"])

    def test_connected_and_synced_is_healthy(self):
        self.connect(last_status="ok")
        m = self.model()
        self.assertTrue(m["connected"])
        self.assertTrue(m["syncHealthy"])
        self.assertTrue(m["syncText"].startswith("Synced"))

    def test_rejected_token_is_unhealthy(self):
        self.connect(last_status="auth")
        m = self.model()
        self.assertTrue(m["connected"])
        self.assertFalse(m["syncHealthy"])
        self.assertIn("Token rejected", m["syncText"])

    def test_offline_is_unhealthy_but_mentions_retry(self):
        self.connect(last_status="offline")
        m = self.model()
        self.assertFalse(m["syncHealthy"])
        self.assertIn("will retry", m["syncText"])


if __name__ == "__main__":
    unittest.main()
