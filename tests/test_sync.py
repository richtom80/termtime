"""Sync client tests. Run with: python3 -m unittest discover -s tests"""

import importlib.machinery
import importlib.util
import json
import os
import sys
import tempfile
import threading
import unittest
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

    def test_settings_snapshot_is_pushed(self):
        c = FakeClient()
        tt.run_sync(acme_events(), self.s, c, self.state)

        self.assertEqual(len(c.settings_pushed), 1)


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

    def test_credentials_are_stored_with_mode_600_and_round_trip(self):
        tt.save_credentials(self.url, "1|secret", self.dir)

        self.assertEqual(tt.load_credentials(self.dir), (self.url, "1|secret"))
        self.assertEqual(oct((self.dir / "server.json").stat().st_mode & 0o777), "0o600")

    def test_logout_removes_credentials(self):
        tt.save_credentials(self.url, "1|secret", self.dir)
        tt.clear_credentials(self.dir)

        self.assertIsNone(tt.load_credentials(self.dir))


if __name__ == "__main__":
    unittest.main()
