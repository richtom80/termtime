"""Windows behaviour, exercised on any OS by swapping in ntpath. Run: python3 -m unittest discover -s tests"""

import importlib.machinery
import importlib.util
import ntpath
import sys
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
loader = importlib.machinery.SourceFileLoader("termtime_win", str(HERE.parent / "bin" / "termtime"))
spec = importlib.util.spec_from_loader("termtime_win", loader)
tt = importlib.util.module_from_spec(spec)
sys.modules["termtime_win"] = tt
loader.exec_module(tt)


class WinMapper(tt.Mapper):
    P = ntpath


def mapper(**kw):
    return WinMapper(tt.Settings(**kw))


class WindowsPaths(unittest.TestCase):
    def test_project_folder_matches_with_backslashes_and_any_case(self):
        m = mapper(auto="none", projects=((r"C:\Code\acme", "Acme"),))
        self.assertEqual(m(r"C:\Code\acme"), "Acme")
        self.assertEqual(m(r"c:\code\ACME\src\lib"), "Acme")        # NTFS is case-insensitive
        self.assertEqual(m("C:/Code/acme/web"), "Acme")             # forward slashes from PowerShell
        self.assertEqual(m(r"C:\Code\acme-other"), tt.UNASSIGNED)   # a sibling, not a child

    def test_longest_project_wins(self):
        m = mapper(auto="none", projects=((r"C:\Code\acme\web", "Acme web"), (r"C:\Code\acme", "Acme")))
        self.assertEqual(m(r"C:\Code\acme\web\x"), "Acme web")

    def test_globs_match_the_folder_or_a_parent(self):
        m = mapper(auto="none", projects=((r"C:\Code\acme-*", "Acme"),))
        self.assertEqual(m(r"C:\Code\Acme-site\src"), "Acme")
        self.assertEqual(m(r"C:\Code\other"), tt.UNASSIGNED)

    def test_roots_name_the_first_folder_under_the_root(self):
        m = mapper(auto="roots", roots=(r"C:\Users\me\Projects",))
        self.assertEqual(m(r"C:\Users\me\Projects\Billing\api"), "Billing")
        self.assertEqual(m(r"C:\Users\me\Projects"), tt.UNASSIGNED)  # the root itself is not a project
        self.assertEqual(m(r"D:\elsewhere"), tt.UNASSIGNED)

    def test_other_drives_do_not_match(self):
        m = mapper(auto="none", projects=((r"C:\Code\acme", "Acme"),))
        self.assertEqual(m(r"D:\Code\acme"), tt.UNASSIGNED)


class MacStillWorks(unittest.TestCase):
    def test_posix_matching_is_unchanged(self):
        m = tt.Mapper(tt.Settings(auto="none", projects=(("/w/acme", "Acme"), ("/w/b-*", "B"))))
        self.assertEqual(m("/w/acme/x"), "Acme")
        self.assertEqual(m("/w/B-site/src"), "B")
        self.assertEqual(m("/w/acmex"), tt.UNASSIGNED)


if __name__ == "__main__":
    unittest.main()


class TildePaths(unittest.TestCase):
    def test_home_is_shortened_with_forward_slashes_on_windows(self):
        t = lambda p: tt.tilde_path(p, r"C:\Users\Me", ntpath)
        self.assertEqual(t(r"C:\Users\Me"), "~")
        self.assertEqual(t(r"C:\Users\Me\Development\acme-*"), "~/Development/acme-*")
        self.assertEqual(t(r"c:\users\me\Code"), "~/Code")           # drive and folder case don't matter
        self.assertEqual(t(r"C:\Users\Meg\Code"), r"C:\Users\Meg\Code")  # a different user, not a child of Me
        self.assertEqual(t(r"D:\Work"), r"D:\Work")

    def test_posix_unchanged(self):
        import posixpath
        self.assertEqual(tt.tilde_path("/Users/me/Code/x", "/Users/me", posixpath), "~/Code/x")
        self.assertEqual(tt.tilde_path("/Users/mel/Code", "/Users/me", posixpath), "/Users/mel/Code")
