"""Review the existing SPF and optionally publish only the reviewed DKIM record.

Never create or recreate the retired additive SPF. The separately gated legacy
SPF repair owns SPF changes after the complete outbound sender inventory is confirmed.
"""
import argparse
import json
import subprocess
from pathlib import Path

ACCOUNT = '466401734428'
DOMAIN = 'waithakandegwa.com.'
DKIM_NAME = 'google._domainkey.' + DOMAIN
OLD_SPF = 'v=spf1 a mx include:websitewelcome.com ~all'
LEGACY_ADDITIVE_SPF = 'v=spf1 a mx include:websitewelcome.com include:_spf.google.com ~all'
GOOGLE_ONLY_SPF = 'v=spf1 include:_spf.google.com ~all'
DKIM_CONFIRMATION = 'Publish only the reviewed Google Workspace DKIM record'
DKIM = 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAveN7W2js9ixTWXDL0vTBonALl/NX1u2bbhpNkCF8FkVyPgTKK1mW1FPOGGGhEdtSyL8+6sOAV6RZCG87XskZWgi+miI9wCwqGpGgU6r4So74lk8bG3jYNHnkJgD5K5tuWYfIL5SspD2pbZKHhDNKOgAYzO+3kcmK17g5rY5Xhvcdcw2oY+YPr4l/6im1W9h7LbWRh8kh+bf7e/TPpVQfhfU5cO1g/8pQM8H+ZZkQ9+ZRKYBhj7Cr5ssqHHB9xMmK8ZKvoig4CIjCw4CJfEZ9R/p++B0aS7iJLwbVrD8n/cMb9WgSYY/zcP6cZ50uwdMYbvvRFudJUEqkq9cIaJpEvwIDAQAB'


def aws(*args):
    return json.loads(subprocess.check_output(['aws', *args, '--output', 'json', '--no-cli-pager'], text=True))


def decode_txt(value):
    # Route 53 represents a long TXT RR as adjacent quoted character strings.
    import shlex
    return ''.join(shlex.split(value))


def txt(value):
    return ' '.join(json.dumps(value[i:i+200]) for i in range(0, len(value), 200))


def apex_txt(records):
    matches = [r for r in records if r['Name'] == DOMAIN and r['Type'] == 'TXT']
    if len(matches) != 1:
        raise RuntimeError('Expected exactly one apex TXT record set.')
    source = matches[0]
    if set(source) != {'Name', 'Type', 'TTL', 'ResourceRecords'} or not source['ResourceRecords']:
        raise RuntimeError('Refusing to operate on a routed or empty apex TXT record set.')
    return source


def spf_state(records):
    values = [decode_txt(r['Value']) for r in apex_txt(records)['ResourceRecords']]
    spfs = [v for v in values if v.lower().startswith('v=spf1')]
    if spfs == [GOOGLE_ONLY_SPF]:
        return 'reviewed_google_only'
    if spfs == [LEGACY_ADDITIVE_SPF]:
        return 'legacy_repair_required'
    if spfs == [OLD_SPF]:
        raise RuntimeError('Google Workspace SPF is missing; do not recreate the retired additive SPF. Review all senders first.')
    raise RuntimeError('SPF differs from the exact reviewed records; no changes made.')


def changes_for(records):
    # This tool never owns any apex record mutation, even on an old migration snapshot.
    spf_state(records)
    changes = []
    existing = [r for r in records if r['Name'] == DKIM_NAME]
    if existing:
        if len(existing) != 1 or existing[0]['Type'] != 'TXT' or set(existing[0]) != {'Name', 'Type', 'TTL', 'ResourceRecords'} or [decode_txt(r['Value']) for r in existing[0].get('ResourceRecords', [])] != [DKIM]:
            raise RuntimeError('Existing DKIM differs; refusing to replace it.')
    else:
        changes.append({'Action': 'CREATE', 'ResourceRecordSet': {'Name': DKIM_NAME, 'Type': 'TXT', 'TTL': 300, 'ResourceRecords': [{'Value': txt(DKIM)}]}})
    return changes


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--confirm-dkim-only', default='')
    args = parser.parse_args()
    if args.apply and args.confirm_dkim_only != DKIM_CONFIRMATION:
        raise RuntimeError('Explicit DKIM-only confirmation required before applying.')
    if aws('sts', 'get-caller-identity')['Account'] != ACCOUNT:
        raise RuntimeError('Wrong AWS account.')
    zones = [z for z in aws('route53', 'list-hosted-zones')['HostedZones'] if z['Name'] == DOMAIN and not z['Config']['PrivateZone']]
    if len(zones) != 1:
        raise RuntimeError('Expected exactly one public hosted zone for the personal domain.')
    zone_id = zones[0]['Id']
    records = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone_id)['ResourceRecordSets']
    changes = changes_for(records)
    before_apex = apex_txt(records)
    state = spf_state(records)
    if any(c['Action'] != 'CREATE' or c['ResourceRecordSet']['Name'] != DKIM_NAME or c['ResourceRecordSet']['Type'] != 'TXT' for c in changes):
        raise RuntimeError('Unexpected write outside the exact DKIM scope.')
    Path('mail-dns-before.json').write_text(json.dumps({'zone_id': zone_id, 'records': [r for r in records if r['Name'] in (DOMAIN, DKIM_NAME)]}, indent=2))
    Path('mail-dns-plan.json').write_text(json.dumps({'Changes': changes}, indent=2))
    print(json.dumps({'domain': DOMAIN, 'spf_state': state, 'spf_mutation': False, 'changed_record_names': sorted({c['ResourceRecordSet']['Name'] for c in changes}), 'mode': 'apply_dkim' if args.apply else 'read_only'}))
    if args.apply and changes:
        result = aws('route53', 'change-resource-record-sets', '--hosted-zone-id', zone_id, '--change-batch', 'file://mail-dns-plan.json')
        change_id = result['ChangeInfo']['Id']
        subprocess.run(['aws', 'route53', 'wait', 'resource-record-sets-changed', '--id', change_id], check=True)
        print('Route 53 change INSYNC: ' + change_id)
    if args.apply:
        after = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone_id)['ResourceRecordSets']
        if changes_for(after) or apex_txt(after) != before_apex:
            raise RuntimeError('DKIM read-back or preserved apex TXT differs. Review the saved evidence.')
        print('Reviewed DKIM record verified; apex TXT unchanged. DKIM activation and mail delivery remain separate.')
    if state == 'legacy_repair_required':
        print('Legacy SPF remains unresolved. Use the separate approved sender-inventory repair; do not infer SPF health from this review.')


if __name__ == '__main__':
    main()
