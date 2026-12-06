"""Manual time and adjustments (local ledger). Run with: python3 -m unittest discover -s tests"""

import contextlib
import importlib.machinery
import importlib.util
import io
import json
import sys
import tempfile
import unittest
from datetime import date, datetime
from pathlib import Path

HERE = Path(__file__).resolve().parent
loader = importlib.machinery.SourceFileLoader("termtime_ledger", str(HERE.parent / "bin" / "termtime"))
spec = importlib.util.spec_from_loader("termtime_ledger", loader)
tt = importlib.util.module_from_spec(spec)
sys.modules["termtime_ledger"] = tt
loader.exec_module(tt)

NOW = int(datetime(2026, 12, 6, 12, 0).timestamp())
D = date(2026, 12, 1)


def entry(**over):
    args = dict(kind="manual", project="Acme", minutes=30, work_date=D, note="workshop", now=NOW)
    args.update(over)
    return tt.new_entry(**args)


class Durations(unittest.TestCase):
    def test_parse_duration_forms(self):
        for text, minutes in [("1h30m", 90), ("45m", 45), ("2h", 120), ("-1h", -60), ("+30", 30), ("90", 90), ("1h30", 90)]:
            self.assertEqual(tt.parse_duration(text), minutes, text)

    def test_parse_duration_rejects_junk_and_zero(self):
        for text in ["", "abc", "0", "0h", "1x", "1h 30m"]:
            with self.assertRaises(ValueError, msg=text):
                tt.parse_duration(text)


class Entries(unittest.TestCase):
    def test_new_entry_requires_a_note(self):
        for note in ["", "   ", "x" * 501]:
            with self.assertRaises(ValueError):
                entry(note=note)

    def test_manual_must_be_positive_and_nothing_is_zero(self):
        with self.assertRaises(ValueError):
            entry(minutes=-5)
        with self.assertRaises(ValueError):
            entry(kind="adjustment", minutes=0)
        self.assertEqual(entry(kind="adjustment", minutes=-5)["minutes"], -5)

    def test_future_date_rejected(self):
        with self.assertRaises(ValueError):
            entry(work_date=date(2026, 12, 7))
        self.assertEqual(entry(work_date=date(2026, 12, 6))["work_date"], "2026-12-06")

    def test_new_entry_shape(self):
        e = entry()
        self.assertEqual(set(e), {"uuid", "kind", "project", "work_date", "minutes", "note", "reverses_uuid", "created_at"})
        self.assertEqual(len(e["uuid"]), 32)
        self.assertEqual(e["created_at"], tt.iso_utc(NOW))


class Ledger(unittest.TestCase):
    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.path = Path(self._tmp.name) / "ledger.jsonl"

    def tearDown(self):
        self._tmp.cleanup()

    def test_append_and_read_round_trip_skips_bad_lines(self):
        a, b = entry(), entry(minutes=15)
        tt.append_entry(self.path, a)
        with open(self.path, "a") as fh:
            fh.write("not json\n\n")
        tt.append_entry(self.path, b)
        self.assertEqual([e["uuid"] for e in tt.read_ledger(self.path)], [a["uuid"], b["uuid"]])

    def test_read_missing_file_is_empty(self):
        self.assertEqual(tt.read_ledger(self.path), [])

    def test_undo_appends_exact_negation(self):
        a = entry(minutes=45)
        tt.append_entry(self.path, a)
        r = tt.undo_entry(self.path, a["uuid"][:8], "entered twice", NOW)
        self.assertEqual((r["kind"], r["minutes"], r["reverses_uuid"], r["project"], r["work_date"]),
                         ("reversal", -45, a["uuid"], "Acme", "2026-12-01"))
        self.assertEqual(len(tt.read_ledger(self.path)), 2)

    def test_undo_twice_refused(self):
        a = entry()
        tt.append_entry(self.path, a)
        tt.undo_entry(self.path, a["uuid"][:8], "oops", NOW)
        with self.assertRaises(ValueError):
            tt.undo_entry(self.path, a["uuid"][:8], "again", NOW)

    def test_undo_of_a_reversal_refused(self):
        a = entry()
        tt.append_entry(self.path, a)
        r = tt.undo_entry(self.path, a["uuid"][:8], "oops", NOW)
        with self.assertRaises(ValueError):
            tt.undo_entry(self.path, r["uuid"][:8], "redo", NOW)

    def test_undo_unknown_or_ambiguous_prefix_refused(self):
        tt.append_entry(self.path, {**entry(), "uuid": "abc1" + "0" * 28})
        tt.append_entry(self.path, {**entry(), "uuid": "abc2" + "0" * 28})
        for prefix in ["zzz", "abc"]:
            with self.assertRaises(ValueError, msg=prefix):
                tt.undo_entry(self.path, prefix, "x", NOW)

    def test_undo_needs_a_note(self):
        a = entry()
        tt.append_entry(self.path, a)
        with self.assertRaises(ValueError):
            tt.undo_entry(self.path, a["uuid"][:8], "  ", NOW)


class Commands(unittest.TestCase):
    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        d = Path(self._tmp.name)
        self._saved = (tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR)
        tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR = d / "ledger.jsonl", d / "config.ini", d

    def tearDown(self):
        tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR = self._saved
        self._tmp.cleanup()

    def run_cli(self, *argv):
        out, err = io.StringIO(), io.StringIO()
        code = 0
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            try:
                tt.main(list(argv))
            except SystemExit as e:
                code = e.code or 0
        return code, out.getvalue(), err.getvalue()

    def test_add_command_writes_a_line(self):
        code, out, _ = self.run_cli("add", "Acme", "1h30m", "--note", "workshop", "--date", "2026-12-01")
        self.assertEqual(code, 0)
        [e] = tt.read_ledger()
        self.assertEqual((e["kind"], e["project"], e["minutes"], e["work_date"], e["note"]), ("manual", "Acme", 90, "2026-12-01", "workshop"))
        self.assertIn("1:30", out)

    def test_add_without_a_note_is_refused(self):
        code, _, err = self.run_cli("add", "Acme", "1h")
        self.assertNotEqual(code, 0)
        self.assertEqual(tt.read_ledger(), [])

    def test_add_refuses_a_negative_duration(self):
        code, _, err = self.run_cli("add", "Acme", "-1h", "--note", "x")
        self.assertNotEqual(code, 0)
        self.assertEqual(tt.read_ledger(), [])

    def test_adjust_accepts_a_negative_duration(self):
        code, _, _ = self.run_cli("adjust", "Acme", "-45m", "--note", "left it running", "--date", "2026-12-01")
        self.assertEqual(code, 0)
        [e] = tt.read_ledger()
        self.assertEqual((e["kind"], e["minutes"]), ("adjustment", -45))

    def test_entries_lists_with_status_and_json(self):
        self.run_cli("add", "Acme", "30m", "--note", "one", "--date", "2026-12-01")
        code, out, _ = self.run_cli("entries", "--from", "2026-12-01", "--to", "2026-12-02", "--json")
        [e] = json.loads(out)
        self.assertEqual((e["status"], e["reversed"], e["short_id"]), ("pending", False, e["uuid"][:8]))
        code, text, _ = self.run_cli("entries", "--from", "2026-12-01", "--to", "2026-12-02")
        self.assertIn("one", text)
        self.assertIn("pending", text)

    def test_entries_shows_status_from_the_sent_file(self):
        self.run_cli("add", "Acme", "30m", "--note", "one", "--date", "2026-12-01")
        self.run_cli("add", "Acme", "15m", "--note", "two", "--date", "2026-12-01")
        a, b = tt.read_ledger()
        (tt.DATA_DIR / tt.LEDGER_SENT_FILE).write_text(json.dumps({a["uuid"]: "accepted", b["uuid"]: "rejected: future"}))

        _, out, _ = self.run_cli("entries", "--from", "2026-12-01", "--to", "2026-12-02", "--json")

        self.assertEqual([e["status"] for e in json.loads(out)], ["synced", "rejected: future"])

    def test_entries_undo_appends_a_reversal_and_marks_reversed(self):
        self.run_cli("add", "Acme", "30m", "--note", "one", "--date", "2026-12-01")
        short = tt.read_ledger()[0]["uuid"][:8]
        code, _, _ = self.run_cli("entries", "--undo", short, "--note", "entered twice")
        self.assertEqual(code, 0)
        self.assertEqual([e["minutes"] for e in tt.read_ledger()], [30, -30])
        _, out, _ = self.run_cli("entries", "--from", "2026-12-01", "--to", "2026-12-02", "--json")
        self.assertEqual([e["reversed"] for e in json.loads(out)], [True, False])

    def test_entries_undo_needs_a_note(self):
        self.run_cli("add", "Acme", "30m", "--note", "one", "--date", "2026-12-01")
        code, _, _ = self.run_cli("entries", "--undo", tt.read_ledger()[0]["uuid"][:8])
        self.assertNotEqual(code, 0)
        self.assertEqual(len(tt.read_ledger()), 1)


def at(h, m=0, d=1):
    return int(datetime(2026, 12, d, h, m).timestamp())


def ev(t, kind, folder="/w/acme"):
    return tt.Event(t, "s1", kind, folder)


class LocalTotals(unittest.TestCase):
    def settings(self, **kw):
        return tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),), **kw)

    def totals(self, events, entries, settings=None, day=1):
        by_day, _, _ = tt.tally(events, settings or self.settings(), at(0, d=day), at(0, d=day + 1), ledger=entries)
        return {(d.isoformat(), p): v for (d, p), v in by_day.items()}

    def entries(self, *specs):
        return [entry(kind=k, minutes=m, project=p, work_date=date(2026, 12, d)) for k, m, p, d in specs]

    def test_round_billable_matches_shared_fixture(self):
        cases = json.loads((HERE / "fixtures" / "billing_rounding.json").read_text())
        self.assertTrue(cases)
        for c in cases:
            self.assertEqual(tt.round_billable(c["real_seconds"], c["block_minutes"]), c["billable_seconds"], c)

    def test_tally_adds_ledger_before_rounding(self):
        recorded = [ev(at(9), "prompt"), ev(at(9, 2), "exit")]  # 2 min
        got = self.totals(recorded, self.entries(("manual", 10, "Acme", 1)), self.settings(round_minutes=30))
        self.assertEqual(got, {("2026-12-01", "Acme"): 1800})

    def test_rounds_up_by_each_block(self):
        got = self.totals([], self.entries(("manual", 31, "Acme", 1)), self.settings(round_minutes=30))
        self.assertEqual(got, {("2026-12-01", "Acme"): 3600})

    def test_negative_adjustment_reduces_the_day(self):
        got = self.totals([], self.entries(("manual", 60, "Acme", 1), ("adjustment", -20, "Acme", 1)))
        self.assertEqual(got, {("2026-12-01", "Acme"): 2400})

    def test_reversal_nets_out(self):
        a = entry(minutes=30, work_date=date(2026, 12, 1))
        r = tt.new_entry("reversal", "Acme", -30, date(2026, 12, 1), "oops", NOW, reverses=a["uuid"])
        self.assertEqual(self.totals([], [a, r]), {})

    def test_day_never_goes_below_zero_locally(self):
        got = self.totals([], self.entries(("manual", 10, "Acme", 1), ("adjustment", -30, "Acme", 1)))
        self.assertEqual(got, {})

    def test_unassigned_is_not_rounded(self):
        recorded = [ev(at(9), "prompt", "/w/other"), ev(at(9, 2), "exit", "/w/other")]
        got = self.totals(recorded, [], self.settings(round_minutes=30))
        self.assertEqual(got, {("2026-12-01", "(unassigned)"): 120})

    def test_ledger_outside_range_is_ignored(self):
        got = self.totals([], self.entries(("manual", 30, "Acme", 2)), day=1)
        self.assertEqual(got, {})

    def test_effective_ledger_drops_entries_the_server_refused(self):
        a = entry(minutes=30)
        b = entry(kind="adjustment", minutes=-10)
        c = entry(minutes=15)
        sent = {a["uuid"]: "accepted", b["uuid"]: "rejected: would_go_negative"}
        self.assertEqual([e["uuid"] for e in tt.effective_ledger([a, b, c], sent)], [a["uuid"], c["uuid"]])

    def test_effective_ledger_drops_a_reversal_of_a_refused_entry(self):
        a = entry(minutes=30)
        r = tt.new_entry("reversal", "Acme", -30, D, "oops", NOW, reverses=a["uuid"])
        self.assertEqual(tt.effective_ledger([a, r], {a["uuid"]: "rejected: future"}), [])

    def test_refused_entries_do_not_change_local_totals(self):
        a = entry(minutes=30)
        b = entry(kind="adjustment", minutes=-30)
        sent = {b["uuid"]: "rejected: would_go_negative"}
        self.assertEqual(self.totals([], tt.effective_ledger([a, b], sent)), {("2026-12-01", "Acme"): 1800})

    def test_summary_includes_ledger_time(self):
        with tempfile.TemporaryDirectory() as d:
            saved = (tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR, tt.LOG_PATH)
            tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR, tt.LOG_PATH = (Path(d) / n for n in ("ledger.jsonl", "config.ini", "", "activity.log"))
            try:
                tt.append_entry(tt.LEDGER_PATH, tt.new_entry("manual", "Acme", 30, date.today(), "workshop", int(datetime.now().timestamp())))
                out = io.StringIO()
                with contextlib.redirect_stdout(out):
                    tt.main(["summary"])
            finally:
                tt.LEDGER_PATH, tt.CONFIG_PATH, tt.DATA_DIR, tt.LOG_PATH = saved
        self.assertEqual(json.loads(out.getvalue())["today"], [{"name": "Acme", "seconds": 1800}])


if __name__ == "__main__":
    unittest.main()
