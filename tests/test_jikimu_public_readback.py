import importlib.util
import json
from pathlib import Path
import unittest

P = Path(__file__).resolve().parents[1] / "deploy/aws/observe_jikimu_access.py"
spec = importlib.util.spec_from_file_location("jikimu_readback", P)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

def fixture():
    return {"ok": True, "resource": "jikimu_foundation_access",
            "access_provider": "Goblis Foundation · Jikimu", "delivery_provider": "Ubunifu Institute",
            "capacity": {"campaign_code": m.CAMPAIGN, "title": "Jikimu Access to the Foundation Course",
                         "capacity_mode": "open", "accepting": True, "total": None, "remaining": None,
                         "reserved": 1500, "activated": 1200, "waitlisted": 25, "status": "active",
                         "reservation_hours": 168}}

def response(data):
    return (200, "application/json", json.dumps(data).encode())

F = b'<article aria-labelledby="jikimu-approved-access">Jikimu has no fixed numerical limit. Verified actual eligible learning expenditure. Participants do not pay. Eligibility review and admission. <a href="/join-jikimu/">Start</a></article>'
W = b'<section data-jikimu-access-handoff><article>No fixed numerical quota. Learners do not pay. Foundation reviews eligibility. Ubunifu admission. Confirm current participation. <a href="https://www.goblisfoundation.org/join-jikimu/">Start</a></article></section>'

class Readback(unittest.TestCase):
    def test_open_with_actual_counts_over_former_limit(self):
        self.assertEqual(m.classify("source_capacity", response(fixture()))["state"], "open_policy_accepting")

    def test_successor_credit_contract(self):
        data = fixture()
        cap = data["capacity"]
        del cap["capacity_mode"], cap["accepting"]
        cap["unlimited"] = True
        self.assertEqual(m.source_result(json.dumps(data).encode()), "open_policy_accepting")
        cap["status"] = "paused"
        self.assertEqual(m.source_result(json.dumps(data).encode()), "contract_rejected")
        cap["status"] = "active"
        cap["unlimited"] = False
        cap["total"] = 0
        cap["remaining"] = 0
        self.assertEqual(m.source_result(json.dumps(data).encode()), "open_policy_not_accepting")

    def test_scope_and_legacy_limit(self):
        data = fixture()
        del data["capacity"]["capacity_mode"]
        del data["capacity"]["accepting"]
        data["capacity"]["total"] = 1000
        data["capacity"]["remaining"] = 0
        self.assertEqual(m.classify("source_capacity", response(data))["state"], "legacy_numeric_quota_observed")
        data["capacity"]["campaign_code"] = "OTHER"
        self.assertEqual(m.classify("source_capacity", response(data))["state"], "contract_rejected")

    def test_unavailable_paused_or_malformed(self):
        for key, value, expected in [
            ("capacity_mode", "unavailable", "source_scope_unavailable"),
            ("accepting", False, "open_policy_not_accepting"),
            ("status", "paused", "open_policy_not_accepting"),
            ("remaining", 999999, "contract_rejected"),
            ("total", 0, "contract_rejected"),
            ("activated", 1600, "contract_rejected"),
            ("reserved", True, "contract_rejected"),
            ("member_email", "PRIVATE_FIXTURE@example.invalid", "contract_rejected"),
        ]:
            data = fixture()
            data["capacity"][key] = value
            result = m.classify("source_capacity", response(data))
            self.assertEqual(result["state"], expected)
            self.assertNotIn("PRIVATE_FIXTURE", json.dumps(result))

    def test_actual_marked_handoffs_and_destination(self):
        self.assertEqual(m.page_result("foundation_programme", F), "handoff_verified")
        self.assertEqual(m.page_result("personal_handoff", W), "handoff_verified")
        self.assertEqual(m.page_result("personal_handoff", W.replace(b"join-jikimu",b"other")), "handoff_not_verified")
        self.assertEqual(m.page_result("personal_handoff", W.replace(b"No fixed numerical quota",b"1,000 places")), "legacy_quota_copy_observed")
        self.assertEqual(m.page_result("personal_handoff", W.replace(b"data-jikimu-access-handoff",b"other")), "handoff_not_verified")

    def test_entry_link_must_reach_foundation_from_its_actual_origin(self):
        canonical = b"https://www.goblisfoundation.org/join-jikimu/"
        self.assertEqual(m.page_result("foundation_programme", F.replace(b"/join-jikimu/", canonical)), "handoff_verified")
        for destination in (b"/join-jikimu/", b"https://www.waithakandegwa.com/join-jikimu/",
                            b"//www.goblisfoundation.org/join-jikimu/", canonical + b"?source=other"):
            with self.subTest(destination=destination):
                self.assertEqual(m.page_result("personal_handoff", W.replace(canonical, destination)), "handoff_not_verified")

    def test_independent_checks_without_private_readiness_claim(self):
        records = {"source_capacity": response(fixture()), "foundation_programme": (200,"text/html",F),
                   "foundation_entry": (200,"text/html",b"<h1>Join Jikimu</h1>"),
                   "personal_handoff": (200,"text/html",W)}
        r = m.observe(records.__getitem__)
        self.assertTrue(r["public_policy_handoff_verified"])
        for field in ("authenticated_partner_connection_verified","learner_activation_verified","actual_cost_settlement_verified","private_data_retained","mutations_performed"):
            self.assertFalse(r[field])
        relative = W.replace(b"https://www.goblisfoundation.org", b"")
        broken = dict(records, personal_handoff=(200,"text/html",relative))
        rejected = m.observe(broken.__getitem__)
        self.assertFalse(rejected["public_policy_handoff_verified"])
        self.assertEqual(rejected["checks"]["personal_handoff"]["state"],"handoff_not_verified")
        self.assertEqual(rejected["checks"]["foundation_programme"]["state"],"handoff_verified")
        records["source_capacity"] = (503,"text/html",b"PRIVATE_FIXTURE")
        r = m.observe(records.__getitem__)
        self.assertFalse(r["public_policy_handoff_verified"])
        self.assertEqual(r["checks"]["personal_handoff"]["state"], "handoff_verified")
        self.assertNotIn("PRIVATE_FIXTURE", json.dumps(r))

    def test_transport_boundary(self):
        self.assertEqual(m.classify("source_capacity",(302,"",b""))["state"],"redirect_rejected")
        self.assertEqual(m.classify("source_capacity",(200,"text/html",b""))["state"],"unexpected_content_type")
        self.assertEqual(m.classify("source_capacity",(200,"application/json",b"x"*(m.LIMIT+1)))["state"],"response_too_large")

if __name__ == "__main__":
    unittest.main()
