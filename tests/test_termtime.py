"""Run with: python3 -m unittest discover -s tests"""

import importlib.machinery
import importlib.util
import os
import sys
import tempfile
import unittest
from datetime import date, datetime
from pathlib import Path

HERE = Path(__file__).resolve().parent
loader = importlib.machinery.SourceFileLoader("termtime", str(HERE.parent / "bin" / "termtime"))
spec = importlib.util.spec_from_loader("termtime", loader)
tt = importlib.util.module_from_spec(spec)
sys.modules["termtime"] = tt
loader.exec_module(tt)


def ts(h, m=0, s=0, d=date(2026, 12, 7)):
    return int(datetime(d.year, d.month, d.day, h, m, s).timestamp())


def ev(t, kind, folder, session="s1"):
    return tt.Event(t, session, kind, folder)


class ActiveTime(unittest.TestCase):
    def setUp(self):
        self.s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"), ("/w/beta", "Beta")))
        self.day = (ts(0), ts(0, d=date(2026, 12, 8)))

    def total(self, events, settings=None):
        by_day, _, _ = tt.tally(events, settings or self.s, *self.day)
        return {p: v for (_, p), v in by_day.items()}

    def test_short_gaps_count_in_full(self):
        e = [ev(ts(9), "start", "/w/acme"), ev(ts(9, 2), "cmd", "/w/acme"), ev(ts(9, 3), "prompt", "/w/acme"),
             ev(ts(9, 4), "exit", "/w/acme")]
        self.assertEqual(self.total(e), {"Acme": 240})

    def test_idle_gap_is_capped(self):
        e = [ev(ts(9), "prompt", "/w/acme"), ev(ts(12), "key", "/w/acme"), ev(ts(12, 1), "exit", "/w/acme")]
        self.assertEqual(self.total(e), {"Acme": 300 + 60})

    def test_two_tabs_do_not_double_count(self):
        e = [ev(ts(9), "prompt", "/w/acme", "a"), ev(ts(9, 1), "prompt", "/w/beta", "b"),
             ev(ts(9, 2), "prompt", "/w/acme", "a"), ev(ts(9, 3), "exit", "/w/acme", "a")]
        self.assertEqual(self.total(e), {"Acme": 120, "Beta": 60})

    def test_long_command_allowance(self):
        e = [ev(ts(9), "cmd", "/w/acme"), ev(ts(9, 20), "prompt", "/w/acme"), ev(ts(9, 21), "exit", "/w/acme")]
        self.assertEqual(self.total(e), {"Acme": 300 + 60})
        s = tt.Settings(idle=300, long_cmd=1800, auto="none", projects=self.s.projects)
        self.assertEqual(self.total(e, s), {"Acme": 1200 + 60})

    def test_subfolders_and_unassigned(self):
        e = [ev(ts(9), "cd", "/w/acme/src/app"), ev(ts(9, 1), "cd", "/tmp"), ev(ts(9, 2), "exit", "/tmp")]
        self.assertEqual(self.total(e), {"Acme": 60, tt.UNASSIGNED: 60})

    def test_split_at_midnight(self):
        e = [ev(ts(23, 58), "prompt", "/w/acme"), ev(ts(0, 2, d=date(2026, 12, 8)), "exit", "/w/acme")]
        by_day, _, _ = tt.tally(e, self.s, ts(0), ts(0, d=date(2026, 12, 9)))
        self.assertEqual(by_day, {(date(2026, 12, 7), "Acme"): 120, (date(2026, 12, 8), "Acme"): 120})

    def test_rounding(self):
        s = tt.Settings(idle=300, auto="none", round_minutes=15, projects=self.s.projects)
        e = [ev(ts(9), "prompt", "/w/acme"), ev(ts(9, 1), "exit", "/w/acme")]
        self.assertEqual(self.total(e, s), {"Acme": 900})


class Mapping(unittest.TestCase):
    def test_glob_and_longest_match(self):
        s = tt.Settings(auto="none", projects=tuple(sorted(
            [("/w/acme-*", "Acme"), ("/w/acme-site", "Acme website")], key=lambda p: -len(p[0]))))
        m = tt.Mapper(s)
        self.assertEqual(m("/w/acme-site/src"), "Acme website")
        self.assertEqual(m("/w/acme-api"), "Acme")

    def test_git_root_and_roots(self):
        with tempfile.TemporaryDirectory() as d:
            (Path(d) / "client" / ".git").mkdir(parents=True)
            (Path(d) / "client" / "src").mkdir()
            (Path(d) / "other" / "x").mkdir(parents=True)
            m = tt.Mapper(tt.Settings(auto="git", roots=(d,)))
            self.assertEqual(m(os.path.join(d, "client", "src")), "client")
            self.assertEqual(m(os.path.join(d, "other", "x")), "other")

    def test_config_file(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / "config.ini"
            p.write_text("[settings]\nidle_minutes = 10\nround_minutes = 6\n[projects]\n~/Code/Acme = Acme Ltd\n")
            s = tt.load_settings(p)
            self.assertEqual((s.idle, s.round_minutes), (600, 6))
            self.assertEqual(s.projects[0][1], "Acme Ltd")
            self.assertTrue(s.projects[0][0].endswith(os.path.join("Code", "Acme")))

    def test_starter_config_parses(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / "config.ini"
            p.write_text(tt.STARTER_CONFIG)
            s = tt.load_settings(p)
            self.assertEqual((s.idle, s.auto, s.projects), (300, "git", ()))


class AppInterface(unittest.TestCase):
    def test_config_round_trip(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / "config.ini"
            want = {"idle_minutes": 7.5, "long_command_minutes": 20, "auto_project": "roots",
                    "roots": ["~/Development"], "round_minutes": 15, "hide_unassigned": True,
                    "projects": [{"folder": "~/Development/acme-*", "name": "Acme"}]}
            tt.write_config(want, p)
            got = tt.settings_to_dict(tt.load_settings(p))
            self.assertEqual(got, want)

    def test_config_rejects_bad_auto(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):
                tt.write_config({"auto_project": "bogus"}, Path(d) / "c.ini")

    def test_summary_json(self):
        import io, json, time
        from contextlib import redirect_stdout
        with tempfile.TemporaryDirectory() as d:
            log = Path(d) / "a.log"
            now = int(time.time())
            log.write_text(f"{now - 120}\ts\tprompt\t/w/acme\n{now - 60}\ts\tkey\t/w/acme\n")
            old = tt.LOG_PATH
            tt.LOG_PATH = log
            try:
                buf = io.StringIO()
                with redirect_stdout(buf):
                    tt.cmd_summary(None, tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),)))
            finally:
                tt.LOG_PATH = old
            out = json.loads(buf.getvalue())
            self.assertTrue(out["active"])
            self.assertEqual(out["current_project"], "Acme")
            self.assertEqual(out["week"], [{"name": "Acme", "seconds": 60}])


class LogParsing(unittest.TestCase):
    def test_reads_and_skips_bad_lines(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / "a.log"
            p.write_text("20\ts\tprompt\t/b\nnot a line\n10\ts\tstart\t/a b/c\td\n")
            events = tt.read_events(p)
            self.assertEqual([(e.t, e.folder) for e in events], [(10, "/a b/c\td"), (20, "/b")])


class AgentPing(unittest.TestCase):
    def test_ping_logs_an_agent_event_and_throttles(self):
        with tempfile.TemporaryDirectory() as d:
            log = Path(d) / "a.log"
            self.assertTrue(tt.log_ping("/w/acme", log, now=1000))
            self.assertFalse(tt.log_ping("/w/acme", log, now=1010))  # within the throttle window
            self.assertTrue(tt.log_ping("/w/beta", log, now=1010))   # different folder is never throttled
            self.assertTrue(tt.log_ping("/w/acme", log, now=1040))
            events = tt.read_events(log)
            self.assertEqual([(e.t, e.kind, e.folder) for e in events],
                             [(1000, "agent", "/w/acme"), (1010, "agent", "/w/beta"), (1040, "agent", "/w/acme")])

    def test_agent_pings_keep_a_long_running_command_counting(self):
        s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))
        e = [ev(ts(9), "cmd", "/w/acme")] + [ev(ts(9, m), "agent", "/w/acme", "agent") for m in range(2, 40, 2)] \
            + [ev(ts(9, 40), "prompt", "/w/acme")]
        by_day, _, _ = tt.tally(e, s, ts(0), ts(0, d=date(2026, 12, 8)))
        self.assertEqual(sum(by_day.values()), 40 * 60)


if __name__ == "__main__":
    unittest.main()
