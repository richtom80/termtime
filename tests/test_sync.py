"""Sync client tests. Run with: python3 -m unittest discover -s tests"""

import importlib.machinery
import importlib.util
import json
import os
import sys
import tempfile
import threading
import io
import types
import unittest
from unittest import mock
from datetime import date, datetime
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

HERE = Path(__file__).resolve().parent
loader = importlib.machinery.SourceFileLoader("termtime_sync", str(HERE.parent / "bin" / "termtime"))
spec = importlib.util.spec_from_loader("termtime_sync", loader)
tt = importlib.util.module_from_spec(spec)
sys.modules["termtime_sync"] = tt
loader.exec_module(tt)


def ts(h, m=0, s=0, d=date(2026, 12, 7)):
    return int(datetime(d.year, d.month, d.day, h, m, s).timestamp())


def ev(t, kind, folder, session="s1"):
    return tt.Event(t, session, kind, folder)


def acme_events():
    return [ev(ts(9), "start", "/w/acme"), ev(ts(9, 2), "cmd", "/w/acme"),
            ev(ts(9, 3), "prompt", "/w/acme"), ev(ts(9, 4), "exit", "/w/acme")]


class FakeClient:
    def __init__(self, projects=None, results=None, error=None):
        self.projects_list = projects if projects is not None else [{"id": 7, "name": "Acme", "client": None}]
        self.posted = []
        self.settings_pushed = []
        self.error = error
        self.reject = results or {}

    def projects(self):
        if self.error:
            raise self.error
        return self.projects_list

    def post_segments(self, segments):
        if self.error:
            raise self.error
        self.posted.append(list(segments))
        return [{"uuid": s["uuid"], "status": self.reject.get(s["uuid"], "accepted")} for s in segments]

    def put_settings(self, snapshot):
        if self.error:
            raise self.error
        self.settings_pushed.append(snapshot)

    ledger_reject = {}
    ledger_posted = None

    def post_ledger(self, entries):
        if self.error:
            raise self.error
        if self.ledger_posted is None:
            self.ledger_posted = []
        self.ledger_posted.append(list(entries))
        return [{"uuid": e["uuid"], **({"status": "rejected", "reason": self.ledger_reject[e["uuid"]]}
                                         if e["uuid"] in self.ledger_reject else {"status": "accepted"})} for e in entries]


class Segments(unittest.TestCase):
    def setUp(self):
        self.s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"), ("/w/beta", "Beta")))

    def test_contiguous_spans_of_one_project_merge_into_one_segment(self):
        segs = tt.build_segments(acme_events(), self.s, {"Acme": 7})

        self.assertEqual(len(segs), 1)
        self.assertEqual((segs[0]["project_id"], segs[0]["started_at"], segs[0]["ended_at"]),
                         (7, datetime.utcfromtimestamp(ts(9)).strftime("%Y-%m-%dT%H:%M:%SZ"),
                          datetime.utcfromtimestamp(ts(9, 4)).strftime("%Y-%m-%dT%H:%M:%SZ")))

    def test_projects_without_a_server_match_upload_as_unassigned(self):
        e = [ev(ts(9), "start", "/w/beta"), ev(ts(9, 2), "exit", "/w/beta")]

        segs = tt.build_segments(e, self.s, {"Acme": 7})

        self.assertEqual([s["project_id"] for s in segs], [None])

    def test_payload_has_exactly_four_keys_and_no_folder_paths(self):
        segs = tt.build_segments(acme_events(), self.s, {"Acme": 7})

        self.assertEqual(set(segs[0]), {"uuid", "project_id", "started_at", "ended_at"})
        self.assertNotIn("/w/acme", json.dumps(segs))

    def test_uuid_is_stable_and_depends_on_the_span(self):
        a = tt.build_segments(acme_events(), self.s, {"Acme": 7})[0]["uuid"]
        b = tt.build_segments(acme_events(), self.s, {"Acme": 7})[0]["uuid"]
        c = tt.build_segments(acme_events(), self.s, {"Acme": 8})[0]["uuid"]

        self.assertEqual(a, b)
        self.assertNotEqual(a, c)
        self.assertLessEqual(len(a), 64)

    def test_a_gap_starts_a_new_segment(self):
        e = acme_events() + [ev(ts(11), "start", "/w/acme"), ev(ts(11, 2), "exit", "/w/acme")]

        self.assertEqual(len(tt.build_segments(e, self.s, {"Acme": 7})), 2)

    def test_hide_unassigned_skips_unmatched_unassigned_time(self):
        s = tt.Settings(idle=300, auto="none", hide_unassigned=True, projects=())
        e = [ev(ts(9), "start", "/x"), ev(ts(9, 2), "exit", "/x")]

        self.assertEqual(tt.build_segments(e, s, {}), [])

    def test_settings_snapshot_has_no_paths(self):
        s = tt.Settings(idle=300, auto="git", roots=("/Users/me/Code",), projects=(("/Users/me/Code/acme", "Acme"),))

        snap = tt.settings_snapshot(s)

        self.assertEqual(snap["idle_minutes"], 5)
        self.assertNotIn("/Users/me", json.dumps(snap))


class LedgerUpload(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.dir = Path(self.tmp.name)
        self.state = self.dir / "sync.json"
        self.ledger = self.dir / "ledger.jsonl"
        self.s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))
        self._saved = tt.DATA_DIR
        tt.DATA_DIR = self.dir

    def tearDown(self):
        tt.DATA_DIR = self._saved
        self.tmp.cleanup()

    def add(self, project="Acme", minutes=30, kind="manual"):
        e = tt.new_entry(kind, project, minutes, date(2026, 12, 1), "workshop", int(datetime(2026, 12, 6, 12).timestamp()))
        tt.append_entry(self.ledger, e)
        return e

    def sync(self, c, **kw):
        return tt.run_sync([], self.s, c, self.state, ledger_path=self.ledger, **kw)

    def test_pending_entries_upload_with_resolved_project_id(self):
        e = self.add()
        c = FakeClient()

        r = self.sync(c)

        [[sent]] = c.ledger_posted
        self.assertEqual(sent, {"uuid": e["uuid"], "kind": "manual", "project_id": 7, "work_date": "2026-12-01",
                                "minutes": 30, "note": "workshop", "reverses_uuid": None, "created_at": e["created_at"]})
        self.assertEqual((r["ledger_uploaded"], r["ledger_rejected"]), (1, 0))
        self.assertEqual(tt.read_sent(self.dir)[e["uuid"]], "accepted")

    def test_uploaded_entries_are_not_sent_twice(self):
        self.add()
        c = FakeClient()
        self.sync(c)
        self.sync(c)

        self.assertEqual(len(c.ledger_posted), 1)

    def test_unknown_project_stays_pending(self):
        e = self.add(project="Nowhere")
        c = FakeClient()

        r = self.sync(c)

        self.assertIsNone(c.ledger_posted)
        self.assertEqual(r["ledger_unmatched"], 1)
        self.assertNotIn(e["uuid"], tt.read_sent(self.dir))

    def test_server_rejection_is_recorded_with_its_reason(self):
        e = self.add()
        c = FakeClient()
        c.ledger_reject = {e["uuid"]: "project_not_allowed"}

        r = self.sync(c)
        self.sync(c)

        self.assertEqual(r["ledger_rejected"], 1)
        self.assertEqual(tt.read_sent(self.dir)[e["uuid"]], "rejected: project_not_allowed")
        self.assertEqual(len(c.ledger_posted), 1)  # never retried

    def test_offline_leaves_entries_pending(self):
        e = self.add()

        r = self.sync(FakeClient(error=tt.Offline("down")))

        self.assertEqual(r["status"], "offline")
        self.assertNotIn(e["uuid"], tt.read_sent(self.dir))

    def test_resync_does_not_resend_sent_entries(self):
        self.add()
        c = FakeClient()
        self.sync(c)
        self.sync(c, resync=True)

        self.assertEqual(len(c.ledger_posted), 1)

    def test_reversal_uploads_after_its_original_without_a_project_id(self):
        a = self.add()
        r = tt.undo_entry(self.ledger, a["uuid"][:8], "oops", int(datetime(2026, 12, 6, 12).timestamp()))
        c = FakeClient()

        self.sync(c)

        [batch] = c.ledger_posted
        self.assertEqual([x["uuid"] for x in batch], [a["uuid"], r["uuid"]])
        self.assertIsNone(batch[1]["project_id"])
        self.assertEqual(batch[1]["reverses_uuid"], a["uuid"])

    def test_reversal_of_an_entry_that_cannot_upload_yet_waits(self):
        a = self.add(project="Nowhere")
        r = tt.undo_entry(self.ledger, a["uuid"][:8], "oops", int(datetime(2026, 12, 6, 12).timestamp()))
        c = FakeClient()

        res = self.sync(c)

        self.assertIsNone(c.ledger_posted)
        self.assertEqual(res["ledger_unmatched"], 2)
        self.assertNotIn(r["uuid"], tt.read_sent(self.dir))


class RunSync(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.state = Path(self.tmp.name) / "sync.json"
        self.s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))

    def tearDown(self):
        self.tmp.cleanup()

    def test_uploads_then_second_run_sends_nothing_new(self):
        c = FakeClient()

        first = tt.run_sync(acme_events(), self.s, c, self.state)
        second = tt.run_sync(acme_events(), self.s, c, self.state)

        self.assertEqual((first["status"], first["uploaded"]), ("ok", 1))
        self.assertEqual((second["status"], second["uploaded"]), ("ok", 0))
        self.assertEqual(len(c.posted), 1)

    def test_only_new_activity_is_sent_later(self):
        c = FakeClient()
        tt.run_sync(acme_events(), self.s, c, self.state)

        more = acme_events() + [ev(ts(10), "start", "/w/acme"), ev(ts(10, 3), "exit", "/w/acme")]
        r = tt.run_sync(more, self.s, c, self.state)

        self.assertEqual(r["uploaded"], 1)
        self.assertEqual(len(c.posted[1]), 1)
        self.assertEqual(c.posted[1][0]["started_at"][11:16], datetime.utcfromtimestamp(ts(10)).strftime("%H:%M"))

    def test_offline_keeps_progress_and_retries_the_same_segments(self):
        r = tt.run_sync(acme_events(), self.s, FakeClient(error=tt.Offline("down")), self.state)
        self.assertEqual(r["status"], "offline")
        self.assertFalse(self.state.exists())

        c = FakeClient()
        r = tt.run_sync(acme_events(), self.s, c, self.state)

        self.assertEqual((r["status"], r["uploaded"]), ("ok", 1))

    def test_rejected_segments_do_not_block_progress(self):
        seg = tt.build_segments(acme_events(), self.s, {"Acme": 7})[0]
        c = FakeClient(results={seg["uuid"]: "rejected"})

        r = tt.run_sync(acme_events(), self.s, c, self.state)
        r2 = tt.run_sync(acme_events(), self.s, c, self.state)

        self.assertEqual((r["rejected"], r["uploaded"]), (1, 0))
        self.assertEqual(r2["rejected"], 0)
        self.assertEqual(len(c.posted), 1)

    def test_auth_failure_is_reported_and_nothing_is_saved(self):
        r = tt.run_sync(acme_events(), self.s, FakeClient(error=tt.AuthError("401")), self.state)

        self.assertEqual(r["status"], "auth")
        self.assertFalse(self.state.exists())

    def test_batches_are_capped_at_500(self):
        e = []
        for i in range(0, 700):
            e += [ev(ts(0) + i * 1000, "start", "/w/acme"), ev(ts(0) + i * 1000 + 60, "exit", "/w/acme")]
        c = FakeClient()

        r = tt.run_sync(e, self.s, c, self.state)

        self.assertEqual([len(b) for b in c.posted], [500, 200])
        self.assertEqual(r["uploaded"], 700)

    def test_resync_uploads_history_again_using_the_current_project_links(self):
        c = FakeClient(projects=[])  # nothing linked yet: everything goes up unassigned
        tt.run_sync(acme_events(), self.s, c, self.state)
        self.assertIsNone(c.posted[0][0]["project_id"])

        c2 = FakeClient()  # the folder is now linked to server project 7
        plain = tt.run_sync(acme_events(), self.s, c2, self.state)
        again = tt.run_sync(acme_events(), self.s, c2, self.state, resync=True)

        self.assertEqual(plain["uploaded"], 0)
        self.assertEqual((again["status"], again["uploaded"]), ("ok", 1))
        self.assertEqual(c2.posted[0][0]["project_id"], 7)

    def test_settings_snapshot_is_pushed(self):
        c = FakeClient()
        tt.run_sync(acme_events(), self.s, c, self.state)

        self.assertEqual(len(c.settings_pushed), 1)


class ProjectList(unittest.TestCase):
    def test_lists_the_projects_the_account_can_use(self):
        r = tt.project_list(FakeClient(projects=[{"id": 7, "name": "Acme", "client": {"id": 1, "name": "Acme Ltd"}}]))

        self.assertEqual(r, {"status": "ok", "projects": [{"id": 7, "name": "Acme", "client": "Acme Ltd"}]})

    def test_reports_offline_and_auth_problems_instead_of_crashing(self):
        self.assertEqual(tt.project_list(FakeClient(error=tt.Offline("down")))["status"], "offline")
        self.assertEqual(tt.project_list(FakeClient(error=tt.AuthError("no")))["status"], "auth")

    def test_not_connected_is_its_own_status(self):
        with tempfile.TemporaryDirectory() as d:
            old, tt.DATA_DIR = tt.DATA_DIR, Path(d)
            try:
                with mock.patch("sys.stdout", new=io.StringIO()) as out:
                    code = tt.cmd_projects(None, None)
            finally:
                tt.DATA_DIR = old

        self.assertEqual(code, 0)
        self.assertEqual(json.loads(out.getvalue()), {"status": "disconnected", "projects": []})


class Stub(BaseHTTPRequestHandler):
    seen = []
    token = "1|goodtoken"

    def log_message(self, *a):
        pass

    def _auth(self):
        Stub.seen.append((self.command, self.path, self.headers.get("Authorization")))
        if self.headers.get("Authorization") != f"Bearer {Stub.token}":
            self.send_response(401); self.end_headers(); self.wfile.write(b"{}")
            return False
        return True

    def _json(self, code, body):
        data = json.dumps(body).encode()
        self.send_response(code); self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data))); self.end_headers(); self.wfile.write(data)

    def do_GET(self):
        if self._auth():
            self._json(200, [{"id": 7, "name": "Acme", "client": None}])

    def do_POST(self):
        if self._auth():
            body = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
            self._json(200, {"results": [{"uuid": s["uuid"], "status": "accepted"} for s in body["segments"]]})

    def do_PUT(self):
        if self._auth():
            self.send_response(204); self.end_headers()


class HttpClient(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.srv = HTTPServer(("127.0.0.1", 0), Stub)
        cls.url = f"http://127.0.0.1:{cls.srv.server_port}"
        threading.Thread(target=cls.srv.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.srv.shutdown()

    def setUp(self):
        Stub.seen.clear()
        self.tmp = tempfile.TemporaryDirectory()
        self.dir = Path(self.tmp.name)
        os.environ["TERMTIME_NO_KEYCHAIN"] = "1"

    def tearDown(self):
        self.tmp.cleanup()

    def test_real_http_round_trip_sends_bearer_token(self):
        c = tt.ServerClient(self.url, Stub.token)
        s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))

        r = tt.run_sync(acme_events(), s, c, self.dir / "sync.json")

        self.assertEqual((r["status"], r["uploaded"]), ("ok", 1))
        self.assertTrue(all(a == f"Bearer {Stub.token}" for _, _, a in Stub.seen))
        self.assertEqual({m for m, _, _ in Stub.seen}, {"GET", "POST", "PUT"})

    def test_wrong_token_is_an_auth_error(self):
        with self.assertRaises(tt.AuthError):
            tt.ServerClient(self.url, "nope").projects()

    def test_unreachable_server_is_offline_not_a_crash(self):
        with self.assertRaises(tt.Offline):
            tt.ServerClient("http://127.0.0.1:9", Stub.token, timeout=1).projects()

    def test_plain_http_is_refused_except_for_localhost(self):
        with self.assertRaises(ValueError):
            tt.ServerClient("http://example.com", "t")
        tt.ServerClient("https://example.com", "t")
        tt.ServerClient("http://localhost:8000", "t")

    @unittest.skipIf(os.name == "nt", "Windows has no POSIX modes; the file sits in the user's own profile folder")
    def test_credentials_are_stored_with_mode_600_and_round_trip(self):
        tt.save_credentials(self.url, "1|secret", self.dir)

        self.assertEqual(tt.load_credentials(self.dir), (self.url, "1|secret"))
        self.assertEqual(oct((self.dir / "server.json").stat().st_mode & 0o777), "0o600")

    def test_logout_removes_credentials(self):
        tt.save_credentials(self.url, "1|secret", self.dir)
        tt.clear_credentials(self.dir)

        self.assertIsNone(tt.load_credentials(self.dir))


class Account(HttpClient):
    """What the menu bar app reads: `termtime account --json`, and login with the token on stdin."""

    def setUp(self):
        super().setUp()
        self.old_dir = tt.DATA_DIR
        tt.DATA_DIR = self.dir

    def tearDown(self):
        tt.DATA_DIR = self.old_dir
        super().tearDown()

    def test_disconnected_account_info(self):
        self.assertEqual(tt.account_info(self.dir), {
            "connected": False, "server": None, "last_sync": None, "last_status": None, "last_message": ""})

    def test_connected_account_info_never_contains_the_token(self):
        tt.save_credentials(self.url, "1|supersecret", self.dir)

        info = tt.account_info(self.dir)

        self.assertTrue(info["connected"])
        self.assertEqual(info["server"], self.url)
        self.assertNotIn("supersecret", json.dumps(info))

    def test_status_keeps_the_last_good_sync_time_through_an_offline_attempt(self):
        tt.save_credentials(self.url, "1|t", self.dir)
        tt.write_sync_status(self.dir, {"status": "ok", "uploaded": 3, "rejected": 0, "message": ""}, now=1000)
        tt.write_sync_status(self.dir, {"status": "offline", "uploaded": 0, "rejected": 0, "message": "down"}, now=2000)

        info = tt.account_info(self.dir)

        self.assertEqual((info["last_sync"], info["last_status"], info["last_message"]), (1000, "offline", "down"))

    def test_login_reads_the_token_from_stdin(self):
        args = types.SimpleNamespace(server=self.url, token=None, token_stdin=True)

        with mock.patch.object(sys, "stdin", io.StringIO(Stub.token + "\n")):
            code = tt.cmd_login(args, None)

        self.assertEqual(code, 0)
        self.assertEqual(tt.load_credentials(self.dir), (self.url, Stub.token))

    def test_login_with_an_empty_stdin_token_fails_and_saves_nothing(self):
        args = types.SimpleNamespace(server=self.url, token=None, token_stdin=True)

        with mock.patch.object(sys, "stdin", io.StringIO("\n")):
            code = tt.cmd_login(args, None)

        self.assertEqual(code, 2)
        self.assertIsNone(tt.load_credentials(self.dir))

    def test_login_with_a_bad_token_fails_and_saves_nothing(self):
        args = types.SimpleNamespace(server=self.url, token="nope", token_stdin=False)

        self.assertEqual(tt.cmd_login(args, None), 2)
        self.assertIsNone(tt.load_credentials(self.dir))

    def test_sync_records_its_outcome_for_the_app(self):
        tt.save_credentials(self.url, Stub.token, self.dir)
        s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))

        with mock.patch.object(tt, "read_events", lambda *a, **k: acme_events()):
            code = tt.cmd_sync(None, s)

        info = tt.account_info(self.dir)
        self.assertEqual((code, info["last_status"]), (0, "ok"))
        self.assertIsNotNone(info["last_sync"])

    def test_sync_with_a_rejected_token_exits_2_and_the_app_can_see_why(self):
        tt.save_credentials(self.url, "revoked", self.dir)

        with mock.patch.object(tt, "read_events", lambda *a, **k: acme_events()):
            code = tt.cmd_sync(None, tt.Settings(idle=300, auto="none"))

        self.assertEqual(code, 2)
        self.assertEqual(tt.account_info(self.dir)["last_status"], "auth")

    def test_sync_resync_flag_reuploads_everything(self):
        tt.save_credentials(self.url, Stub.token, self.dir)
        s = tt.Settings(idle=300, auto="none", projects=(("/w/acme", "Acme"),))
        posts = lambda: sum(1 for m, _, _ in Stub.seen if m == "POST")

        with mock.patch.object(tt, "read_events", lambda *a, **k: acme_events()):
            tt.cmd_sync(types.SimpleNamespace(resync=False), s)
            tt.cmd_sync(types.SimpleNamespace(resync=False), s)
            self.assertEqual(posts(), 1)
            tt.cmd_sync(types.SimpleNamespace(resync=True), s)

        self.assertEqual(posts(), 2)

    def test_logout_clears_the_status_too(self):
        tt.save_credentials(self.url, Stub.token, self.dir)
        tt.write_sync_status(self.dir, {"status": "ok", "uploaded": 1, "rejected": 0, "message": ""}, now=5)

        tt.cmd_logout(None, None)

        self.assertFalse(tt.account_info(self.dir)["connected"])
        self.assertIsNone(tt.account_info(self.dir)["last_sync"])


if __name__ == "__main__":
    unittest.main()
