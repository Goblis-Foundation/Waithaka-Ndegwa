#!/usr/bin/env python3
"""Offline regression tests: no AWS requests, mail or DNS changes."""
import copy
import sys
import unittest
from pathlib import Path
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/"deploy/aws"))
import google_mail_dns as m
import repair_legacy_spf as repair

def fixture(spf,dkim=True):
    rows=[{"Name":m.DOMAIN,"Type":"TXT","TTL":300,"ResourceRecords":[{"Value":m.txt(v)} for v in ("google-site-verification=fixture","MS=fixture",spf)]}]
    if dkim:rows.append({"Name":m.DKIM_NAME,"Type":"TXT","TTL":300,"ResourceRecords":[{"Value":m.txt(m.DKIM)}]})
    return rows

class MailDnsTests(unittest.TestCase):
    def test_repaired_spf_recognized_and_never_reverted(self):
        self.assertEqual(m.GOOGLE_ONLY_SPF,repair.DESIRED)
        self.assertEqual(m.LEGACY_ADDITIVE_SPF,repair.LEGACY)
        for spf,state in ((m.GOOGLE_ONLY_SPF,"reviewed_google_only"),(m.LEGACY_ADDITIVE_SPF,"legacy_repair_required")):
            r=fixture(spf);before=copy.deepcopy(r)
            self.assertEqual(m.spf_state(r),state)
            self.assertEqual(m.changes_for(r),[])
            self.assertEqual(r,before)
            r=fixture(spf,False);before=copy.deepcopy(r)
            changes=m.changes_for(r)
            self.assertEqual(len(changes),1)
            self.assertEqual(changes[0]["Action"],"CREATE")
            self.assertEqual(changes[0]["ResourceRecordSet"]["Name"],m.DKIM_NAME)
            self.assertEqual(r,before)
    def test_old_unknown_multiple_and_routed_spf_fail_closed(self):
        for spf in (m.OLD_SPF,"v=spf1 include:other.example ~all"):
            with self.assertRaises(RuntimeError):m.changes_for(fixture(spf))
        r=fixture(m.GOOGLE_ONLY_SPF)
        r[0]["ResourceRecords"].append({"Value":m.txt(m.LEGACY_ADDITIVE_SPF)})
        with self.assertRaises(RuntimeError):m.changes_for(r)
        r=fixture(m.GOOGLE_ONLY_SPF);r[0]["SetIdentifier"]="routed"
        with self.assertRaises(RuntimeError):m.changes_for(r)
        r=fixture(m.GOOGLE_ONLY_SPF);r[1]["ResourceRecords"]=[{"Value":m.txt("v=DKIM1; p=unexpected")}]
        with self.assertRaises(RuntimeError):m.changes_for(r)
    def test_manual_apply_rejects_missing_confirmation_before_aws(self):
        for args in (["google_mail_dns.py","--apply"],["google_mail_dns.py","--apply","--confirm-dkim-only","unrelated"]):
            with patch.object(sys,"argv",args),patch.object(m,"aws") as aws:
                with self.assertRaises(RuntimeError):m.main()
                aws.assert_not_called()
    def test_workflow_cannot_apply_on_push_or_pr(self):
        w=(ROOT/".github/workflows/google-mail-dns.yml").read_text()
        self.assertIn("github.event_name != 'pull_request'",w)
        self.assertIn('[ "$EVENT_NAME" = \'workflow_dispatch\' ] && [ "$MODE" = \'apply_dkim\' ]',w)
        self.assertEqual(w.count("google_mail_dns.py --apply"),1)
        self.assertIn('--confirm-dkim-only "$DKIM_CONFIRMATION"',w)
if __name__=="__main__":unittest.main(verbosity=2)
