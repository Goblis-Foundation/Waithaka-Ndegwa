#!/usr/bin/env python3
"""Publish only the owner-supplied Twilio TXT on the existing personal DNS zone."""
import argparse
import json
import subprocess
from pathlib import Path

# Reuse the existing account and delegation safeguards.
from microsoft_domain_dns import ACCOUNT, DOMAIN, aws, dig, decode_txt, authority_servers

HOST = '_twilio.' + DOMAIN
VERIFICATION = 'twilio-domain-verification=2e4761712045a60c48b1c6dcf6ce4389'
TTL = 3600

def changes_for(records):
    exact = [r for r in records if r['Name'].lower() == HOST]
    if any(r['Type'] in {'CNAME', 'NS'} for r in exact):
        raise RuntimeError('Conflicting alias or delegated verification host; refusing mutation.')
    txt = [r for r in exact if r['Type'] == 'TXT']
    if len(txt) > 1:
        raise RuntimeError('Unexpected multiple TXT sets.')
    if not txt:
        return [{'Action': 'CREATE', 'ResourceRecordSet': {'Name': HOST, 'Type': 'TXT', 'TTL': TTL, 'ResourceRecords': [{'Value': json.dumps(VERIFICATION)}]}}]
    original = txt[0]
    if set(original) != {'Name', 'Type', 'TTL', 'ResourceRecords'}:
        raise RuntimeError('Routed or nonstandard TXT; refusing mutation.')
    if any(decode_txt(v['Value']) == VERIFICATION for v in original['ResourceRecords']):
        return []
    updated = dict(original, ResourceRecords=[*original['ResourceRecords'], {'Value': json.dumps(VERIFICATION)}])
    # Preserve existing TTL and every value; concurrent edits cause DELETE to fail.
    return [{'Action': 'DELETE', 'ResourceRecordSet': original}, {'Action': 'CREATE', 'ResourceRecordSet': updated}]

def values(records):
    return {decode_txt(v['Value']) for r in records if r['Name'].lower() == HOST and r['Type'] == 'TXT' for v in r.get('ResourceRecords', [])}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--apply', action='store_true')
    args = parser.parse_args()
    if aws('sts', 'get-caller-identity')['Account'] != ACCOUNT:
        raise RuntimeError('Wrong AWS account.')
    zones = [z for z in aws('route53', 'list-hosted-zones')['HostedZones'] if z['Name'] == DOMAIN and not z['Config']['PrivateZone']]
    if len(zones) != 1:
        raise RuntimeError('Expected one public personal-domain hosted zone.')
    zone = zones[0]['Id']
    delegation = aws('route53', 'get-hosted-zone', '--id', zone)['DelegationSet']['NameServers']
    servers = authority_servers(dig('NS', DOMAIN), delegation, lambda server: dig('A', server))
    records = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    previous = values(records)
    for server in servers:
        if {decode_txt(v) for v in dig('TXT', HOST, '@' + server)} != previous:
            raise RuntimeError('Authoritative TXT differs from selected zone; no changes made.')
    changes = changes_for(records)
    out = Path('twilio-dns-evidence')
    out.mkdir(exist_ok=True)
    (out / 'plan.json').write_text(json.dumps({'host': HOST, 'zone': zone, 'Changes': changes}, indent=2))
    report = {'host': HOST, 'account': ACCOUNT, 'apply': args.apply, 'changes': len(changes), 'authoritative_verified': False}
    (out / 'result.json').write_text(json.dumps(report, indent=2))
    if not args.apply:
        print(json.dumps(report)); return
    if changes:
        result = aws('route53', 'change-resource-record-sets', '--hosted-zone-id', zone, '--change-batch', json.dumps({'Comment': 'Owner-requested Twilio domain verification only', 'Changes': changes}))
        change_id = result['ChangeInfo']['Id']
        report['change_id'] = change_id
        (out / 'result.json').write_text(json.dumps(report, indent=2))
        subprocess.run(['aws', 'route53', 'wait', 'resource-record-sets-changed', '--id', change_id], check=True, timeout=300)
    after = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    if changes_for(after) or values(after) != previous | {VERIFICATION}:
        raise RuntimeError('Verification read-back did not preserve the prior TXT values.')
    if authority_servers(dig('NS', DOMAIN), delegation, lambda server: dig('A', server)) != servers:
        raise RuntimeError('Delegation changed during update.')
    for server in servers:
        if {decode_txt(v) for v in dig('TXT', HOST, '@' + server)} != values(after):
            raise RuntimeError('Authoritative DNS does not yet match Route 53.')
    report['authoritative_verified'] = True
    report['twilio_console_verified'] = False
    (out / 'result.json').write_text(json.dumps(report, indent=2))
    print(json.dumps(report))
    print('PASS: all authoritative nameservers publish the requested Twilio TXT. Existing TXT values and TTL preserved; no other record set was changed. Twilio console verification is separate.')

if __name__ == '__main__':
    main()
