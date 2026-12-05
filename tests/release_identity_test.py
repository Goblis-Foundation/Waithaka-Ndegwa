#!/usr/bin/env python3
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("identity", ROOT / "deploy/aws/verify_release_identity.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)
EXPECTED = "a" * 40

def good(path):
    return 200, [EXPECTED], b'{"ok":true}' if path == "/healthz" else b"<html><main><h1>Page</h1></main></html>"

class IdentityTests(unittest.TestCase):
    def test_exact_and_mixed_revision(self):
        self.assertTrue(m.verify(EXPECTED, fetch=good, pause=lambda _: None))
        for path in m.ROUTES:
            def mixed(p):
                return (200, ["b" * 40], good(p)[2]) if p == path else good(p)
            self.assertFalse(m.verify(EXPECTED, fetch=mixed, pause=lambda _: None))
        for identities in ([], [EXPECTED, EXPECTED], [EXPECTED+", "+EXPECTED]):
            self.assertIsNotNone(m.verdict(EXPECTED, "/", (200, identities, good("/")[2])))
        self.assertIsNotNone(m.verdict(EXPECTED, "/healthz", (200, [EXPECTED], b'{"ok":false}')))
        self.assertIsNotNone(m.verdict(EXPECTED, "/", (200, [EXPECTED], b"<html>blank</html>")))
    def test_revision_source_private_and_strict(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/"identity.json"
            def read():
                return subprocess.check_output(["php","-r",'require $argv[1]; echo wn_release_identity($argv[2])??"";',str(ROOT/"app/release_identity.php"),str(path)], text=True)
            self.assertEqual(read(),"")
            path.write_text(json.dumps({"schema":1,"revision":EXPECTED}))
            self.assertEqual(read(),EXPECTED)
            for value in [{"schema":1,"revision":"bad"}, {"schema":2,"revision":EXPECTED}, {"schema":1,"revision":EXPECTED,"secret":"not public"}]:
                path.write_text(json.dumps(value)); self.assertEqual(read(),"")
            path.write_text("x"*300);self.assertEqual(read(),"")
        self.assertIn('app/release-identity.json', (ROOT/"bin/build-release.py").read_text())
        self.assertIn('X-Waithaka-Release', (ROOT/"app/bootstrap.php").read_text())
        self.assertIn('app|storage|bin|tests|deploy|docs', (ROOT/".htaccess").read_text())
if __name__=="__main__":unittest.main(verbosity=2)
