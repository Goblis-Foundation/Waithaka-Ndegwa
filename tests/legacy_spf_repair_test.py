"""Offline, non-mutating regression checks for issue #209."""
import copy
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'deploy' / 'aws'))
from repair_legacy_spf import DOMAIN, LEGACY, DESIRED, changes_for, google_mx_only


def fixture(spfs=None):
    return [
        {'Name': DOMAIN, 'Type': 'TXT', 'TTL': 300,
         'ResourceRecords': [{'Value': json.dumps(v)} for v in
                             ['google-site-verification=fixture', 'MS=fixture', *(spfs or [LEGACY])]]},
        {'Name': DOMAIN, 'Type': 'MX', 'TTL': 300,
         'ResourceRecords': [{'Value': '1 smtp.google.com.'}]},
    ]


def rejects(fn):
    try:
        fn()
    except RuntimeError:
        return
    raise AssertionError('Expected fail-closed rejection')


original = fixture()
before = copy.deepcopy(original)
changes = changes_for(original)
assert [c['Action'] for c in changes] == ['DELETE', 'CREATE']
assert changes[0]['ResourceRecordSet'] == before[0]
assert changes[1]['ResourceRecordSet']['TTL'] == 300
assert changes[1]['ResourceRecordSet']['ResourceRecords'] == fixture([DESIRED])[0]['ResourceRecords']
assert original == before
assert not changes_for(fixture([DESIRED]))
assert google_mx_only(original) == {'1 smtp.google.com.'}
rejects(lambda: changes_for(fixture(['v=spf1 include:other.example ~all'])))
rejects(lambda: changes_for(fixture([LEGACY, DESIRED])))
rejects(lambda: changes_for([original[1]]))
rejects(lambda: changes_for([dict(original[0], SetIdentifier='routed'), original[1]]))
rejects(lambda: changes_for([original[0], original[0], original[1]]))
rejects(lambda: google_mx_only([original[0], dict(original[1], ResourceRecords=[{'Value': '10 mail.example.'}])]))
workflow = (Path(__file__).resolve().parents[1] / '.github' / 'workflows' / 'legacy-spf-review.yml').read_text()
assert "cron: '0 3 * * *'" in workflow
assert "if [ \"$EVENT_NAME\" = 'workflow_dispatch' ] && [ \"$MODE\" = 'apply' ]; then" in workflow
assert "python3 -B deploy/aws/repair_legacy_spf.py --apply --confirm-google-only" in workflow
assert "python3 -B deploy/aws/repair_legacy_spf.py\n" in workflow
print('PASS: daily SPF monitoring is read-only; DNS mutation remains manual-dispatch and exact-confirmation gated.')
print('PASS: exact SPF compare-and-swap, Google MX gate, preservation and idempotency.')
