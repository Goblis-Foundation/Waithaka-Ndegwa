#!/usr/bin/env python3
"""Publish only the owner-supplied Anthropic TXT on the existing personal DNS zone."""
import argparse
import json
import subprocess
from pathlib import Path

# Reuse the existing account and delegation safeguards.
from microsoft_domain_dns import ACCOUNT, DOMAIN, aws, dig, decode_txt, authority_servers

HOST = DOMAIN
VERIFICATION = 'anthropic-domain-verification-fjz4cm=Jjqe1ezj1MMGf7IpqsAPMJLIc'
TTL = 300

def changes_for(records):
    exact = [r for r in records if r['Name'].lower() == HOST]
    if any(r['Type'] == 'CNAME' for r in exact):
        raise RuntimeError('Conflicting alias at apex. No changes made.')
    txt = [r for r in exact if r['Type'] == 'TXT']
    if len(txt) > 1:
        raise RuntimeError('Unexpected multiple TXT sets.')
    if not txt:
        return [{'Action': 'CREATE', 'ResourceRecordSet': {'Name': HOST, 'Type': 'TXT', 'TTL': TTL, 'ResourceRecords': [{'Value': json.dumps(VERIFICATION)}]}}]
    original = txt[0]
    if set(original) != {'Name', 'Type', 'TTL', 'ResourceRecords'}:
        raise RuntimeError('Routed or nonstandard TXT; refusing mutation.')
    prior = values(records)
    if any(v.startswith(VERIFICATION.split('=')[0] + '=') and v != VERIFICATION for v in prior):
        raise RuntimeError('Conflicting Anthropic challenge with this identifier. No changes made.')
    if VERIFICATION in prior:
        return []
    updated = dict(original, ResourceRecords=[*original['ResourceRecords'], {'Value': json.dumps(VERIFICATION)}])
    # Preserve existing TTL and every value; concurrent edits cause DELETE to fail.
    return [{'Action': 'DELETE', 'ResourceRecordSet': original}, {'Action': 'CREATE', 'ResourceRecordSet': updated}]

def values(records):
    return {decode_txt(v['Value']) for r in records if r['Name'].lower() == HOST and r['Type'] == 'TXT' for v in r.get('ResourceRecords', [])}

def ttl(records):
    return next((r['TTL'] for r in records if r['Name'].lower() == HOST and r['Type'] == 'TXT'), TTL)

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
    if len(set(servers)) != 4:
        raise RuntimeError('Incomplete Route 53 delegation.')
    records = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    previous = values(records)
    for server in servers:
        if {decode_txt(v) for v in dig('TXT', HOST, '@' + server)} != previous:
            raise RuntimeError('Authoritative TXT differs from selected zone; no changes made.')
    changes = changes_for(records)
    out = Path('anthropic-dns-evidence')
    out.mkdir(exist_ok=True)
    report = {'host': HOST, 'account': ACCOUNT, 'apply': args.apply, 'changes': len(changes), 'authoritative_verified': False}
    (out / 'result.json').write_text(json.dumps(report, indent=2))
    if not args.apply:
        print(json.dumps(report))
        return
    if changes:
        result = aws('route53', 'change-resource-record-sets', '--hosted-zone-id', zone, '--change-batch', json.dumps({'Comment': 'Owner-requested Anthropic domain verification only', 'Changes': changes}))
        change_id = result['ChangeInfo']['Id']
        report['change_id'] = change_id
        (out / 'result.json').write_text(json.dumps(report, indent=2))
        subprocess.run(['aws', 'route53', 'wait', 'resource-record-sets-changed', '--id', change_id], check=True, timeout=300)
    after = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    if changes_for(after) or values(after) != previous | {VERIFICATION} or ttl(after) != ttl(records):
        raise RuntimeError('Verification read-back did not preserve the prior TXT values.')
    if authority_servers(dig('NS', DOMAIN), delegation, lambda server: dig('A', server)) != servers:
        raise RuntimeError('Delegation changed during update.')
    for server in servers:
        if {decode_txt(v) for v in dig('TXT', HOST, '@' + server)} != values(after):
            raise RuntimeError('Authoritative DNS does not yet match Route 53.')
    report['authoritative_verified'] = True
    report['prior_txt_count'] = len(previous)
    report['result_txt_count'] = len(values(after))
    report['ttl'] = ttl(after)
    report['authorities_checked'] = servers
    report['anthropic_console_status'] = 'not checked'
    (out / 'result.json').write_text(json.dumps(report, indent=2))
    print(json.dumps(report))
    print('PASS: all authoritative nameservers publish the requested Anthropic TXT. Existing TXT values and TTL preserved. Anthropic console verification is separate.')

if __name__ == '__main__':
    main()
