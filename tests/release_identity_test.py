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

    def test_checks_run_before_deployment_and_aws_access_is_scoped(self):
        workflow = (ROOT / ".github/workflows/deploy-production.yml").read_text()
        validation, delivery = workflow.split("\n  deploy:\n", 1)
        deploy, browser = delivery.split("\n  live-outline-acceptance:\n", 1)
        self.assertNotIn("id-token: write", validation + browser)
        self.assertIn("id-token: write", deploy)
        for section in (validation, deploy):
            self.assertIn("if: github.ref == 'refs/heads/main'", section)
        self.assertIn("python3 -B tests/live_editorial_catalogue_test.py", validation)
        self.assertIn("python3 -B tests/release_continuity_test.py", validation)
        self.assertIn("needs: validate", deploy)
        self.assertIn("verify_opportunity_pages()", deploy)

    def test_evidence_transport_cannot_preempt_or_waive_live_checks(self):
        workflow = (ROOT / ".github/workflows/deploy-production.yml").read_text()
        deployment, outline = workflow.split("\n  live-outline-acceptance:\n", 1)
        def step(section, marker):
            matches = [part for part in section.split("\n      - ") if marker in part]
            self.assertEqual(len(matches), 1, marker)
            return matches[0]

        # Every live acceptance check must remain required and run before
        # the first evidence upload in its own job.
        for marker in (
            "name: Continue production deployment with live availability guard",
            "name: Apply confirmed Workspace mail relay without a blind restart",
            "name: Verify exact public application revision after AWS rollout",
            "name: Reconcile only stale approved brand image cache entries",
            "name: Reconcile retired schooling image cache and verify HTTP 410",
            "name: Production smoke test",
            "name: Verify public search and Kenya-first journeys",
            "name: Audit site-wide public navigation and entry-point journeys",
            "name: Verify Goal 2030 section navigation",
            "name: Verify protected impact and posting workspaces",
            "name: Verify publishing, approved branding and automatic visitor refresh",
            "name: Verify website and Writer favicon/PWA identity",
        ):
            self.assertLess(deployment.index(marker), deployment.index("id: continuity_evidence\n"))
            self.assertNotIn("continue-on-error:", step(deployment, marker))
        for marker in (
            "name: Verify centered Home, Start Here, and every checked public selector",
            "name: Confirm the same immutable revision after browser acceptance",
        ):
            self.assertLess(outline.index(marker), outline.index("id: outline_evidence\n"))
            self.assertNotIn("continue-on-error:", step(outline, marker))

        for section, ident, prefix, directory, retention in (
            (deployment, "continuity_evidence", "waithaka-release-public-continuity", "live-continuity/", 14),
            (deployment, "brand_evidence", "approved-brand-cache-reconciliation", "brand-cache", 14),
            (outline, "outline_evidence", "centered-live-page-sections", "outline-evidence", 3),
        ):
            initial = step(section, f"id: {ident}\n")
            retry = step(section, f"id: {ident}_retry\n")
            self.assertIn("if: always()\n", initial)
            self.assertIn("continue-on-error: true", initial)
            self.assertIn(f"if: always() && steps.{ident}.outcome == 'failure'", retry)
            self.assertNotIn("continue-on-error:", retry)
            # Distinct names preserve earlier attempts and allow a retry even
            # if the first upload was partially finalized by GitHub.
            name = prefix + "-attempt-" + "${{ github.run_attempt }}"
            self.assertIn(f"name: {name}\n", initial)
            self.assertIn(f"name: {name}-retry\n", retry)
            for block in (initial, retry):
                self.assertIn("uses: actions/upload-artifact@v4", block)
                self.assertIn("path: ${{ runner.temp }}/" + directory, block)
                self.assertIn(f"retention-days: {retention}", block)
                self.assertIn("if-no-files-found: ignore", block)
if __name__=="__main__":unittest.main(verbosity=2)
