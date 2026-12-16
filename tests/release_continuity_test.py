#!/usr/bin/env python3
"""Offline no-AWS/no-network regression for deployment continuity and Start Here."""
from __future__ import annotations
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location(
    "release_continuity", ROOT / "deploy/aws/release_continuity.py")
assert SPEC and SPEC.loader
m = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(m)


def page(marker: str) -> bytes:
    return ('<!doctype html><html><main><h1>' + marker + '</h1>' +
            '<p>Genuine public content and published journey steps. </p>' * 45 +
            '</main></html>').encode()


class ContinuityTests(unittest.TestCase):
    def test_retired_public_material_cannot_enter_runtime_bundle(self):
        spec = importlib.util.spec_from_file_location('release_bundle', ROOT / 'bin/build-release.py')
        assert spec and spec.loader
        bundle = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(bundle)
        for path in ('.env.example', 'app/config.example.php', 'app/brand_assets.php',
                     'assets/images/articles/nairobi-sewage/README.md'):
            self.assertFalse(bundle.runtime_file(path), path)
        for path in ('app/bootstrap.php', 'app/release_identity.php', 'app/worker_invocation.php',
                     'index.php', 'assets/js/knowledge.js', 'views/write/layout.php', 'bin/worker.php',
                     'deploy/aws/worker-launcher.php', 'storage/.htaccess'):
            self.assertTrue(bundle.runtime_file(path), path)
        for path in ('assets/images/journey/early-learning.webp', 'assets/images/journey/early-learning-480w.webp', 'assets/images/journey/early-learning-960w.webp', 'views/editorial/resource.php', 'views/ubunifu_events.php', 'views/ubunifu_public_catalogue.php'):
            self.assertFalse(bundle.runtime_file(path), path)
        for path in ('assets/images/journey/speaking.webp', 'views/ubunifu_referral.php', 'views/editorial/collection.php', 'assets/images/social/threads.png'):
            self.assertTrue(bundle.runtime_file(path), path)

    def test_complete_start_here_and_home_accepted(self):
        for title in ("Welcome to the journey.", "Start here: learn and take your next step"):
            start = page(title + ' Explore My Thoughts. Explore Startup Journeys. '
                         'Choose a practical resource. Read Founder Stories')
            self.assertIsNone(m.verdict("/start-here", 200, start))
            self.assertEqual(m.verdict("/start-here", 200, page(title)),
                             "start_here_missing_required_content")
        self.assertIsNone(m.verdict("/", 200, page("My Thoughts")))
        self.assertIsNone(m.verdict("/healthz", 200, b'{"ok":true}'))

    def test_blank_http_and_failed_database_are_rejected(self):
        self.assertEqual(m.verdict("/start-here", 502, b""), "http_502")
        self.assertEqual(m.verdict("/start-here", 200, b""), "page_empty_or_missing_landmarks")
        self.assertEqual(m.verdict("/start-here", 200, page("My Thoughts")),
                         "start_here_missing_required_content")
        self.assertEqual(m.verdict("/healthz", 503, b""), "http_503")
        self.assertEqual(m.verdict("/healthz", 200, b'{"ok":false}'), "health_not_ready")
        self.assertEqual(m.verdict("/healthz", 200, b"<html>error</html>"), "health_invalid_json")

    def test_bounded_read_only_sample_detects_a_mid_release_502(self):
        def good(path):
            if path == "/healthz":
                return 200, b'{"ok":true}'
            return 200, page("My Thoughts" if path == "/" else
                "Welcome to the journey. Explore My Thoughts. Explore Startup Journeys. "
                "Choose a practical resource. Read Founder Stories")
        self.assertTrue(m.sample(good)["ok"])
        def fails(path):
            return (502, b"") if path == "/start-here" else good(path)
        observed = m.sample(fails)
        self.assertFalse(observed["ok"])
        self.assertEqual(observed["checks"]["/start-here"]["failure"], "http_502")
        self.assertEqual(observed["checks"]["/"]["status"], 200)

    def test_rolling_additional_batch_policy_with_unchanged_permanent_capacity(self):
        options = json.loads((ROOT / "deploy/aws/beanstalk-options.template.json").read_text())
        selected = {(x["Namespace"], x["OptionName"]): x["Value"] for x in options}
        self.assertEqual(selected[("aws:elasticbeanstalk:command", "DeploymentPolicy")],
                         "RollingWithAdditionalBatch")
        self.assertEqual(selected[("aws:elasticbeanstalk:command", "BatchSizeType")], "Fixed")
        self.assertEqual(selected[("aws:elasticbeanstalk:command", "BatchSize")], "1")
        self.assertEqual(selected[("aws:autoscaling:asg", "MinSize")], "1")
        self.assertEqual(selected[("aws:autoscaling:asg", "MaxSize")], "2")
        self.assertEqual(selected[("aws:elasticbeanstalk:environment", "EnvironmentType")],
                         "LoadBalanced")

    def test_routine_additional_batch_release_does_not_reapply_bootstrap_or_dns(self):
        application = (ROOT / "deploy/aws/fresh_application.sh").read_text()
        self.assertIn('if [[ "$ROUTINE_RELEASE" == 1 ]]; then', application)
        self.assertIn('aws elasticbeanstalk update-environment --environment-name "$ENV_NAME" --version-label "$VERSION" --region', application)
        self.assertIn('CURRENT_POLICY', application)
        self.assertIn('CURRENT_POLICY" != RollingWithAdditionalBatch', application)
        self.assertIn('MAIL_AFTER', application)
        self.assertIn('WORKER_AFTER', application)
        self.assertIn('if [[ "$ROUTINE_RELEASE" == 0 ]]; then\n# Add origin DNS alias', application)
        self.assertIn('APPROVED_MIGRATION_DEPLOYMENT', application)
        hosting = (ROOT / "deploy/aws/fresh_hosting.sh").read_text()
        self.assertIn('existing CloudFront edge preserved', hosting)
        self.assertIn('elif [[ -z "$edge_state" || "$edge_state" == None ]]', hosting)
        config = (ROOT / ".github/workflows/deploy-production.yml").read_text()
        self.assertEqual(config.count('deploy/aws/release_continuity.py'), 2)
        self.assertIn('Retain public outage evidence', config)

    def test_release_scripts_have_valid_bash_and_monitor_refuses_bad_preflight(self):
        for path in ("deploy/aws/fresh_application.sh", "deploy/aws/fresh_hosting.sh"):
            subprocess.run(["bash", "-n", str(ROOT / path)], check=True,
                           stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        with tempfile.TemporaryDirectory() as temporary:
            report = Path(temporary) / "outage.json"
            unhealthy = {"at": "synthetic", "ok": False,
                "checks": {"/start-here": {"status": 502, "ok": False, "failure": "http_502"}}}
            with patch.object(m, "sample", return_value=unhealthy), patch.object(
                m.subprocess, "Popen", side_effect=AssertionError("No deploy after bad preflight")):
                self.assertEqual(m.monitor(["bash", "deploy/aws/fresh_hosting.sh"],
                                           2.0, report), 1)
            self.assertEqual(json.loads(report.read_text())["samples"][0]["ok"], False)

    def run_existing_release_wait(self, snapshots):
        source = (ROOT / "deploy/aws/fresh_application.sh").read_text()
        function = source.split("wait_existing_release_green(){", 1)[1].split('\nsnapshot="$(environment_snapshot)"', 1)[0]
        with tempfile.TemporaryDirectory() as directory:
            fixture = Path(directory) / "health"
            fixture.write_text("\n".join(snapshots) + "\n")
            setup = r'''set -euo pipefail
HEALTH_FIXTURE="$1"
environment_snapshot(){ head -n 1 "$HEALTH_FIXTURE"; sed -i '1d' "$HEALTH_FIXTURE"; }
sleep(){ :; }
fail(){ echo "$*" >&2; exit 1; }
'''
            return subprocess.run(
                ["bash", "-c", setup + "\nwait_existing_release_green(){" + function +
                 '\nwait_existing_release_green env previous\n', "preflight-test", str(fixture)],
                capture_output=True, text=True)

    def test_preflight_waits_for_consecutive_green_on_same_version(self):
        result = self.run_existing_release_wait([
            "env Ready Green previous", "env Ready Yellow previous",
            "env Updating Green previous", "env Ready Green previous",
            "env Ready Green previous"])
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("sample 5 of 20", result.stdout)

    def test_preflight_does_not_adopt_changed_version_or_environment(self):
        for changed in ("env Ready Green unexpected", "other Ready Green previous"):
            with self.subTest(changed=changed):
                result = self.run_existing_release_wait([
                    "env Ready Green previous", changed,
                    "env Ready Green previous", "env Ready Green previous"])
                self.assertNotEqual(result.returncode, 0)
                self.assertIn("identity or application version changed", result.stderr)

    def test_preflight_rejects_unavailable_terminated_or_unknown(self):
        for snapshot in ("", "env Terminated Green previous",
                         "env Ready None previous", "None None None None"):
            with self.subTest(snapshot=snapshot):
                result = self.run_existing_release_wait([snapshot])
                self.assertNotEqual(result.returncode, 0)

    def test_preflight_never_accepts_green_while_updating_or_persistent_red(self):
        for snapshot in ("env Updating Green previous", "env Ready Red previous"):
            with self.subTest(snapshot=snapshot):
                result = self.run_existing_release_wait([snapshot] * 20)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn("did not reach two consecutive Ready/Green", result.stderr)
                self.assertIn("sample 20 of 20", result.stdout)

    def test_rolling_release_checks_pinned_green_before_and_after_policy(self):
        source = (ROOT / "deploy/aws/fresh_application.sh").read_text()
        calls = 'wait_existing_release_green "$ENV_NAME" "$existing_version"'
        self.assertEqual(source.count(calls), 2)
        before = source.index(calls)
        policy = source.index('CURRENT_POLICY=', before)
        after = source.index(calls, policy)
        deploy = source.index('echo "Deploying application version only.', after)
        self.assertLess(before, policy)
        self.assertLess(policy, after)
        self.assertLess(after, deploy)

    def run_deployment_health_wait(self, snapshots):
        source = (ROOT / "deploy/aws/fresh_application.sh").read_text()
        loop = source.split('STATUS=""; HEALTH=""; READY_UNHEALTHY=0', 1)[1].split('if [[ "$GOOGLE_MIGRATION_REQUIRED" == 1 ]]; then', 1)[0]
        with tempfile.TemporaryDirectory() as directory:
            fixture = Path(directory) / "health"
            fixture.write_text("\n".join(snapshots) + "\n")
            setup = r'''set -euo pipefail
VERSION=expected
STATUS=""; HEALTH=""; READY_UNHEALTHY=0
HEALTH_FIXTURE="$1"
environment_snapshot(){ head -n 1 "$HEALTH_FIXTURE"; sed -i '1d' "$HEALTH_FIXTURE"; }
sleep(){ :; }
fail(){ echo "$*" >&2; exit 1; }
'''
            return subprocess.run(["bash", "-c", setup + loop, "health-test", str(fixture)],
                                  capture_output=True, text=True)

    def test_deployment_allows_delayed_health_convergence(self):
        result = self.run_deployment_health_wait(
            ["env Ready Red expected"] * 20 + ["env Ready Green expected"])
        self.assertEqual(result.returncode, 0, result.stderr)

    def test_deployment_rejects_persistent_unhealthy_state(self):
        result = self.run_deployment_health_wait(["env Ready Red expected"] * 45)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("remained Ready/Red", result.stderr)

    def test_deployment_rejects_reverted_application_version(self):
        result = self.run_deployment_health_wait(["env Ready Green previous"])
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("reverted to previous", result.stderr)

    def test_deployment_requires_completion_on_exact_version(self):
        result = self.run_deployment_health_wait(
            ["env Updating Green previous"] * 3 + ["env Ready Green expected"])
        self.assertEqual(result.returncode, 0, result.stderr)

    def test_explore_requires_useful_destinations_but_rejects_global_support(self):
        spec = importlib.util.spec_from_file_location(
            "verify_sitewide_journeys", ROOT / "deploy/aws/verify_sitewide_journeys.py")
        assert spec and spec.loader
        audit = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(audit)
        source = ('<link rel="canonical" href="https://www.waithakandegwa.com/explore">'
                  '<main><h1>All sections</h1>'
                  '<a href="/opportunities">Opportunities</a>'
                  '<a href="/founders/submit">Share a story</a>'
                  '<a href="/promote">Promote</a>')
        good = audit.Page()
        good.feed(source + '</main>')
        self.assertEqual(audit.verify("/explore", good, len(source)), [])
        bad = audit.Page()
        bad.feed(source + '<a href="/contribute">Support</a></main>')
        self.assertIn("/explore: unexpected global Support link", audit.verify("/explore", bad, len(source)))
        # The contextual contribution route remains in the read-only audit.
        self.assertIn("/contribute", audit.PAGES)
        self.assertIn("contribution_acknowledgement", audit.REQUIRED_FIELDS["/contribute"])

    def test_individual_opportunities_and_official_referrals_stay_separate(self):
        spec = importlib.util.spec_from_file_location(
            "verify_experience_release", ROOT / "deploy/aws/verify_experience_release.py")
        assert spec and spec.loader
        audit = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(audit)

        def fixture(path, selected=''):
            links = []
            for key, label in audit.OPPORTUNITY_LABELS:
                target = path + ('?type=' + key if key else '')
                current = ' aria-current="page"' if selected == key else ''
                links.append(f'<a href="{audit.BASE}{target}"{current}>{label}</a>')
            return ('<nav aria-label="Opportunity categories">' + ''.join(links) + '</nav>'
                    '<nav aria-label="Employment and official referrals">'
                    '<a href="/opportunities/jobs">Jobs &amp; volunteering</a>'
                    '<a href="https://www.ubunifuinstitute.com/">Visit Ubunifu Institute</a>'
                    '<a href="https://www.goblisfoundation.org/join-jikimu/">Jikimu supported learning</a></nav>')

        root = '/opportunities'
        kenya = root + '/country/kenya'
        audit.verify_opportunity_navigation(fixture(root), root)
        audit.verify_opportunity_navigation(fixture(root, 'scholarship'), root, 'scholarship')
        html = fixture(kenya)
        audit.verify_opportunity_navigation(html, kenya)
        for changed in (
            html.replace('Research opportunities', 'Research'),
            html.replace('?type=research', '?type=grant'),
            html.replace(kenya, root, 1),
            html.replace('aria-current="page"', ''),
            html.replace(audit.BASE, 'https://other.example', 1),
            html.replace('/opportunities/jobs', '/jobs'),
            html.replace('https://www.ubunifuinstitute.com/', '/ubunifu'),
            html.replace('https://www.goblisfoundation.org/join-jikimu/', '/ubunifu#jikimu-access'),
            html.replace('</nav>', '<a href="/resources">Resources</a></nav>', 1),
            html + html,
        ):
            with self.assertRaises(RuntimeError):
                audit.verify_opportunity_navigation(changed, kenya)

    def test_experience_release_validates_current_explore_and_preserves_seo(self):
        spec = importlib.util.spec_from_file_location(
            "verify_experience_release", ROOT / "deploy/aws/verify_experience_release.py")
        assert spec and spec.loader
        audit = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(audit)
        destinations = ('/opportunities', '/my-thoughts', '/founders/submit',
                        '/startup-journeys', '/promote', '/contact')
        html = ('<link rel="canonical" href="' + audit.BASE + '/explore">'
                '<meta name="robots" content="index,follow">'
                '<link rel="stylesheet" href="/assets/css/unified-experience.css">'
                '<script src="/assets/js/unified-experience.js"></script>'
                '<script type="application/ld+json">{"@type":"BreadcrumbList"}</script>'
                '<nav aria-label="Breadcrumb"></nav><main><h1>All sections</h1>' +
                ''.join('<a href="' + path + '">Destination</a>' for path in destinations) +
                '</main>')
        audit.verify_public_page('/explore', html, 'All sections')
        for changed, reason in (
            (html.replace('<h1>All sections</h1>', '<h1>What would you like to do?</h1>'), 'content marker'),
            (html.replace('<h1>All sections</h1>', '<h1>All sections</h1><h1>Duplicate</h1>'), 'one main heading'),
            (html.replace(audit.BASE + '/explore', audit.BASE + '/other'), 'canonical'),
            (html.replace('index,follow', 'noindex,follow'), 'excluded from indexing'),
            (html.replace('aria-label="Breadcrumb"', 'aria-label="Other"'), 'breadcrumb'),
            (html.replace('BreadcrumbList', 'WebPage'), 'breadcrumb'),
            (html.replace('href="/founders/submit"', 'href="/unrelated"'), 'directory destinations'),
            (html.replace('href="/startup-journeys"', 'href="https://other.example/startup-journeys"'), 'directory destinations'),
            (html.replace('</main>', '<a href="/contribute">Support</a></main>'), 'global Support'),
            (html.replace('unified-experience.js', 'outdated.js'), 'assets missing'),
        ):
            with self.subTest(reason=reason):
                with self.assertRaisesRegex(RuntimeError, reason):
                    audit.verify_public_page('/explore', changed, 'All sections')
        source = (ROOT / "views/experience/hub.php").read_text()
        self.assertIn('<h1>All sections</h1>', source)
        self.assertNotIn('What would you like to do?', source)

    def test_start_here_is_a_real_website_page_not_a_placeholder(self):
        page_source = (ROOT / "views/editorial/start.php").read_text()
        for marker in ("Start here: learn and take your next step", "Explore My Thoughts",
                       "Explore Startup Journeys", "Visit Ubunifu Institute",
                       "Read Founder Stories"):
            self.assertIn(marker, page_source)
        live = (ROOT / "tests/live_site_sentinel.cjs").read_text()
        self.assertIn('Start Here is empty or missing its substantive public content', live)
        self.assertIn("'/start-here'", live)


if __name__ == "__main__":
    unittest.main(verbosity=2)
