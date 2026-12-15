#!/usr/bin/env python3
"""Offline regression: a single additive TXT, no other DNS change."""
import sys
from pathlib import Path
from copy import deepcopy
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'deploy/aws'))
import twilio_domain_dns as dns

apex = {'Name': dns.DOMAIN, 'Type': 'TXT', 'TTL': 300, 'ResourceRecords': [{'Value': '"v=spf1 include:_spf.google.com ~all"'}]}
mx = {'Name': dns.DOMAIN, 'Type': 'MX', 'TTL': 300, 'ResourceRecords': [{'Value': '1 mail.example.org.'}]}
dkim = {'Name': 'google._domainkey.' + dns.DOMAIN, 'Type': 'TXT', 'TTL': 300, 'ResourceRecords': [{'Value': '"v=DKIM1; p=fixture"'}]}
old = {'Name': dns.HOST, 'Type': 'TXT', 'TTL': 120, 'ResourceRecords': [{'Value': '"twilio-domain-verification=old-preserve"'}]}
unrelated = [apex, mx, dkim]
plan = dns.changes_for(unrelated)
assert len(plan) == 1 and plan[0]['Action'] == 'CREATE'
new = plan[0]['ResourceRecordSet']
assert new['Name'] == dns.HOST and new['TTL'] == 3600 and dns.values([new]) == {dns.VERIFICATION}
assert dns.changes_for(unrelated + [new]) == []
records = unrelated + [old]
before = deepcopy(records)
plan = dns.changes_for(records)
assert records == before
assert [r['Action'] for r in plan] == ['DELETE', 'CREATE']
assert plan[0]['ResourceRecordSet'] == old
updated = plan[1]['ResourceRecordSet']
assert updated['Name'] == dns.HOST and updated['TTL'] == old['TTL']
assert updated['ResourceRecords'][:-1] == old['ResourceRecords']
assert dns.values([updated]) == dns.values([old]) | {dns.VERIFICATION}
assert dns.changes_for([updated]) == []
for bad in ([old, old], [dict(old, SetIdentifier='routed')], [dict(old, Type='CNAME')], [dict(old, Type='NS')]):
    try:
        dns.changes_for(bad)
        raise AssertionError('Unsafe record set accepted')
    except RuntimeError:
        pass
print('PASS: exact Twilio host only; create, additive compare-and-swap, idempotence, preserved TTL and unrelated DNS, conflicting-record refusal.')
