"""Offline, non-mutating regression checks for issue #209."""
import copy
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'deploy' / 'aws'))
from repair_legacy_spf import DOMAIN, LEGACY, DESIRED, changes_for, google_mx_only, website_sender_projection, website_sender_evidence, SETTINGS, APPLICATION, ENVIRONMENT


def fixture(spfs=None):
    return [
        {'Name': DOMAIN, 'Type': 'TXT', 'TTL': 300,
         'ResourceRecords': [{'Value': json.dumps(v)} for v in
                             ['google-site-verification=fixture', 'MS=fixture',
                              'anthropic-domain-verification-fixture=fixture', 'unrelated=fixture',
                              *(spfs or [LEGACY])]]},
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
assert 'elif [ "$EVENT_NAME" = \'schedule\' ] || [ "$EVENT_NAME" = \'push\' ]; then' in workflow
assert "python3 -B deploy/aws/repair_legacy_spf.py --expect-google-only" in workflow
assert workflow.count("--apply") == 1
assert "python3 -B deploy/aws/repair_legacy_spf.py\n" in workflow
print('PASS: daily SPF monitoring is read-only; DNS mutation remains manual-dispatch and exact-confirmation gated.')
print('PASS: exact SPF compare-and-swap, Google MX gate, preservation and idempotency.')

# Sanitized runtime settings are evidence of one sender only; even a matching
# production relay can never certify the whole domain-wide sender inventory.
from types import SimpleNamespace
def sender_fixture(**overrides):
    values={'APP_ENV':'production','APP_URL':'https://www.waithakandegwa.com','MAIL_TRANSPORT':'smtp','MAIL_FROM':'fixture@waithakandegwa.com','SMTP_HOST':'smtp-relay.gmail.com','SMTP_PORT':'587','SMTP_ENCRYPTION':'tls'}
    values.update(overrides)
    return [{'application':APPLICATION,'environment':ENVIRONMENT,'status':'deployed',
             'settings':[{'name':k,'value':v} for k,v in values.items()]}]
assert website_sender_projection(sender_fixture())['website_sender_state']=='google_workspace_relay'
assert website_sender_projection(sender_fixture())['domain_wide_inventory_complete'] is False
assert website_sender_projection(sender_fixture(MAIL_TRANSPORT='ses'))['website_sender_state']=='other_transport_review_required'
assert website_sender_projection(sender_fixture(MAIL_TRANSPORT='disabled'))['website_sender_state']=='disabled'
assert website_sender_projection(sender_fixture(SMTP_HOST='other.example'))['website_sender_state']=='other_transport_review_required'
assert website_sender_projection(sender_fixture(MAIL_FROM='other@other.example'))['website_sender_state']=='unknown'
assert website_sender_projection(sender_fixture(SMTP_PASSWORD='SECRET'))['website_sender_state']=='unknown'
assert website_sender_projection(sender_fixture(APP_ENV='staging'))['website_sender_state']=='unknown'
assert website_sender_projection(sender_fixture()+sender_fixture())['website_sender_state']=='unknown'
wrong=sender_fixture();wrong[0]['status']='pending'
assert website_sender_projection(wrong)['website_sender_state']=='unknown'
def fake_run(cmd,**kwargs):
    assert cmd[:3]==['aws','elasticbeanstalk','describe-configuration-settings']
    q=cmd[cmd.index('--query')+1]
    assert all(k in q for k in SETTINGS)
    assert not any(k in q for k in ('SMTP_PASSWORD','SMTP_USERNAME','APP_KEY','DB_PASSWORD','SECRET'))
    assert kwargs['capture_output'] and kwargs['timeout']==45
    return SimpleNamespace(returncode=0,stdout=json.dumps(sender_fixture()),stderr='')
evidence=website_sender_evidence(fake_run)
assert evidence['website_sender_state']=='google_workspace_relay'
assert 'fixture@' not in json.dumps(evidence) and 'smtp-relay.gmail.com' not in json.dumps(evidence)
assert website_sender_evidence(lambda *a,**kw:SimpleNamespace(returncode=1,stdout='',stderr='SECRET'))['website_sender_state']=='unknown'
assert evidence['mail_sent'] is False and evidence['mailbox_or_message_accessed'] is False
print('PASS: allowlisted production website sender evidence, no secrets, no domain-wide inference, no mail action.')

# Exercise the actual monitor entry point offline. Reject any unexpected AWS call.
import contextlib
import io
import tempfile
from unittest.mock import patch
import repair_legacy_spf as repair


def monitor(records, state='google_workspace_relay', args=('--expect-google-only',)):
    def read_only(service, action, *rest):
        return {
            ('sts', 'get-caller-identity'): {'Account': repair.ACCOUNT},
            ('route53', 'list-hosted-zones'): {'HostedZones': [
                {'Name': DOMAIN, 'Id': 'fixture', 'Config': {'PrivateZone': False}}]},
            ('route53', 'list-resource-record-sets'): {'ResourceRecordSets': records},
        }[service, action]
    output = io.StringIO()
    with patch.object(sys, 'argv', ['spf', *args]), patch.object(repair, 'aws', read_only), \
            patch.object(repair, 'verify_authority', return_value=['a', 'b', 'c', 'd']), \
            patch.object(repair, 'website_sender_evidence', return_value={'website_sender_state': state}), \
            patch.object(repair.subprocess, 'run', side_effect=AssertionError('unexpected subprocess')), \
            tempfile.TemporaryDirectory() as temp, patch.object(repair, 'Path', Path(temp).joinpath), \
            contextlib.redirect_stdout(output):
        repair.main()
        report = json.loads(output.getvalue().splitlines()[1])
        assert report['mode'] == 'read_only'
        return report


healthy = monitor(fixture([DESIRED]))
assert healthy['spf_state'] == 'already_google_only'
assert healthy['outbound_sender_inventory_confirmation_required'] is False
rejects(lambda: monitor(fixture()))
rejects(lambda: monitor(fixture([DESIRED, LEGACY])))
for state in ('other_transport_review_required', 'unknown', 'disabled'):
    rejects(lambda: monitor(fixture([DESIRED]), state))
assert monitor(fixture(), args=())['outbound_sender_inventory_confirmation_required'] is True
rejects(lambda: monitor(fixture(), args=('--apply',)))
try:
    with contextlib.redirect_stderr(io.StringIO()):
        monitor(fixture(), args=('--expect-google-only', '--apply', '--confirm-google-only', repair.CONFIRMATION))
except SystemExit as exc:
    assert exc.code == 2
else:
    raise AssertionError('The monitor must never run in apply mode')
print('PASS: read-only monitoring detects legacy SPF, uncertain website settings and relay changes.')
