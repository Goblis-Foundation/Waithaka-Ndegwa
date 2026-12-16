"""Review and optionally repair only the known legacy personal-domain SPF RRset.

The default is a read-only plan. Applying requires explicit confirmation that
Google Workspace is the only authorized outbound sender for this domain.
Neither MX, DKIM, verification TXT nor any other DNS record is modified.
"""
import argparse
import json
import subprocess
from pathlib import Path

from microsoft_domain_dns import authority_servers, aws, decode_txt, dig

ACCOUNT = '466401734428'
DOMAIN = 'waithakandegwa.com.'
LEGACY = 'v=spf1 a mx include:websitewelcome.com include:_spf.google.com ~all'
DESIRED = 'v=spf1 include:_spf.google.com ~all'
CONFIRMATION = 'Google Workspace is the only authorized outbound sender'
GOOGLE_MX = {
    'smtp.google.com.', 'aspmx.l.google.com.',
    'alt1.aspmx.l.google.com.', 'alt2.aspmx.l.google.com.',
    'alt3.aspmx.l.google.com.', 'alt4.aspmx.l.google.com.',
}


def simple_rrset(records, typ):
    matches = [r for r in records if r['Name'] == DOMAIN and r['Type'] == typ]
    if len(matches) != 1:
        raise RuntimeError(f'Expected exactly one apex {typ} RRset.')
    record = matches[0]
    if set(record) != {'Name', 'Type', 'TTL', 'ResourceRecords'} or not record['ResourceRecords']:
        raise RuntimeError(f'Refusing to operate on a non-simple apex {typ} RRset.')
    return record


def normalize_mx(value):
    parts = value.split()
    if len(parts) != 2 or not parts[0].isdigit():
        raise RuntimeError('Unexpected MX value.')
    return f'{int(parts[0])} {parts[1].lower().rstrip(".")}.'


def google_mx_only(records):
    values = {normalize_mx(r['Value']) for r in simple_rrset(records, 'MX')['ResourceRecords']}
    if not values or any(v.split()[1] not in GOOGLE_MX for v in values):
        raise RuntimeError('MX does not exclusively point to recognized Google hosts. Stop for review.')
    return values


def txt_values(record):
    return {decode_txt(r['Value']) for r in record['ResourceRecords']}


def changes_for(records):
    original = simple_rrset(records, 'TXT')
    values = [decode_txt(r['Value']) for r in original['ResourceRecords']]
    spf = [v for v in values if v.lower().startswith('v=spf1')]
    if spf == [DESIRED]:
        return []
    if spf != [LEGACY]:
        raise RuntimeError('SPF differs from the exact reviewed legacy record. No change.')
    updated = dict(original)
    updated['ResourceRecords'] = [
        {'Value': json.dumps(DESIRED)} if decode_txt(r['Value']) == LEGACY else dict(r)
        for r in original['ResourceRecords']
    ]
    return [
        {'Action': 'DELETE', 'ResourceRecordSet': original},
        {'Action': 'CREATE', 'ResourceRecordSet': updated},
    ]


def verify_authority(zone, records):
    provider = aws('route53', 'get-hosted-zone', '--id', zone)['DelegationSet']['NameServers']
    servers = authority_servers(dig('NS', DOMAIN), provider, lambda name: dig('A', name))
    expected_txt = txt_values(simple_rrset(records, 'TXT'))
    expected_mx = google_mx_only(records)
    for server in servers:
        if {decode_txt(v) for v in dig('TXT', DOMAIN, '@' + server)} != expected_txt:
            raise RuntimeError('Authoritative TXT differs from this hosted zone. No change.')
        if {normalize_mx(v) for v in dig('MX', DOMAIN, '@' + server)} != expected_mx:
            raise RuntimeError('Authoritative MX differs from this hosted zone. No change.')
    return servers


# Read only the named production environment and allowlisted non-secret settings.
# Do not retrieve or print SMTP usernames/passwords, application keys or other
# environment values in workflow evidence.
APPLICATION = 'waithaka-ndegwa'
ENVIRONMENT = 'waithaka-ndegwa-production'
REGION = 'af-south-1'
SETTINGS = ('APP_ENV','APP_URL','MAIL_TRANSPORT','MAIL_FROM','SMTP_HOST','SMTP_PORT','SMTP_ENCRYPTION')
SCOPE = 'aws:elasticbeanstalk:application:environment'

def website_sender_projection(data):
    out = {'website_sender_state':'unknown','domain_wide_inventory_complete':False,
           'mailbox_or_message_accessed':False,'mail_sent':False}
    if not isinstance(data,list) or len(data)!=1 or not isinstance(data[0],dict):
        return dict(out,reason='unique_deployed_environment_unverified')
    item=data[0]
    if item.get('application')!=APPLICATION or item.get('environment')!=ENVIRONMENT or item.get('status')!='deployed':
        return dict(out,reason='unique_deployed_environment_unverified')
    rows=item.get('settings')
    if not isinstance(rows,list) or any(not isinstance(x,dict) or set(x)!={'name','value'} or x['name'] not in SETTINGS for x in rows):
        return dict(out,reason='unexpected_settings_projection')
    if len({x['name'] for x in rows})!=len(rows):
        return dict(out,reason='duplicate_projected_settings')
    values={x['name']:x['value'] for x in rows}
    if values.get('APP_ENV')!='production' or values.get('APP_URL')!='https://www.waithakandegwa.com':
        return dict(out,reason='runtime_identity_unverified')
    transport=values.get('MAIL_TRANSPORT')
    if transport=='disabled':
        return dict(out,website_sender_state='disabled',reason='website_transport_disabled_not_domain_inventory')
    sender=values.get('MAIL_FROM')
    if not isinstance(sender,str) or sender.count('@')!=1 or sender.rsplit('@',1)[1].lower()!=DOMAIN.rstrip('.'):
        return dict(out,reason='website_sender_domain_unverified')
    if transport=='smtp' and str(values.get('SMTP_HOST','')).lower().rstrip('.')=='smtp-relay.gmail.com' and str(values.get('SMTP_PORT'))=='587' and values.get('SMTP_ENCRYPTION')=='tls':
        return dict(out,website_sender_state='google_workspace_relay',reason='deployed_website_settings_match_reviewed_google_relay')
    if transport in ('ses','smtp'):
        return dict(out,website_sender_state='other_transport_review_required',reason='website_uses_other_or_unverified_transport')
    return dict(out,reason='unknown_transport')

def website_sender_evidence(run=subprocess.run):
    query="ConfigurationSettings[].{application:ApplicationName,environment:EnvironmentName,status:DeploymentStatus,settings:OptionSettings[?Namespace=='"+SCOPE+"' && ("+" || ".join("OptionName=='"+k+"'" for k in SETTINGS)+")].{name:OptionName,value:Value}}"
    try:
        proc=run(['aws','elasticbeanstalk','describe-configuration-settings','--application-name',APPLICATION,
                  '--environment-name',ENVIRONMENT,'--region',REGION,'--query',query,
                  '--output','json','--no-cli-pager','--cli-connect-timeout','8','--cli-read-timeout','15'],
                 text=True,capture_output=True,timeout=45,check=False)
        if proc.returncode:
            return dict(website_sender_projection(None),reason='website_configuration_read_unavailable')
        return website_sender_projection(json.loads(proc.stdout))
    except (OSError,ValueError,subprocess.TimeoutExpired):
        return dict(website_sender_projection(None),reason='website_configuration_read_unavailable')

def check_monitored_state(changes, website):
    """Check the last verified production baseline without initiating any repair."""
    if changes:
        raise RuntimeError('Legacy SPF has returned. Review all senders before any manual change.')
    if website.get('website_sender_state') != 'google_workspace_relay':
        raise RuntimeError('Cannot confirm the production Google Workspace relay. Check the website mail configuration.')


def main():
    parser = argparse.ArgumentParser()
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--apply', action='store_true')
    mode.add_argument('--expect-google-only', action='store_true',
                      help='Read only. Fail if the confirmed SPF or website relay no longer matches.')
    parser.add_argument('--confirm-google-only', default='')
    args = parser.parse_args()
    if args.apply and args.confirm_google_only != CONFIRMATION:
        raise RuntimeError('Apply requires explicit confirmation of the domain-wide outbound sender inventory.')
    if aws('sts', 'get-caller-identity')['Account'] != ACCOUNT:
        raise RuntimeError('Wrong AWS account.')
    zones = [z for z in aws('route53', 'list-hosted-zones')['HostedZones']
             if z['Name'] == DOMAIN and not z['Config']['PrivateZone']]
    if len(zones) != 1:
        raise RuntimeError('Expected exactly one public personal-domain hosted zone.')
    zone = zones[0]['Id']
    records = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    servers = verify_authority(zone, records)
    changes = changes_for(records)
    website = website_sender_evidence()
    Path('legacy-spf-website-sender.json').write_text(json.dumps(website, indent=2))
    print(json.dumps(website))
    if args.apply and changes and website['website_sender_state'] not in ('google_workspace_relay','disabled'):
        raise RuntimeError('Website sender evidence is unavailable or indicates another transport. No SPF change.')
    original = simple_rrset(records, 'TXT')
    before_other_txt = txt_values(original) - {LEGACY, DESIRED}
    before_mx = google_mx_only(records)
    Path('legacy-spf-before.json').write_text(json.dumps({
        'domain': DOMAIN, 'authorities': servers,
        'txt': original, 'mx': simple_rrset(records, 'MX')
    }, indent=2))
    Path('legacy-spf-plan.json').write_text(json.dumps({'Changes': changes}, indent=2))
    print(json.dumps({
        'domain': DOMAIN, 'authorities': len(servers), 'google_mx_only': True,
        'spf_state': 'legacy_repair_available' if changes else 'already_google_only',
        'mode': 'apply' if args.apply else 'read_only',
        'outbound_sender_inventory_confirmation_required': bool(changes) and not args.apply
    }))
    if not args.apply:
        if args.expect_google_only:
            check_monitored_state(changes, website)
            print('PASS: authoritative SPF, Google MX and production Google relay match the verified baseline.')
        print('Read only. DNS and relay checks do not test inbox delivery. No changes made.')
        return
    if changes:
        result = aws('route53', 'change-resource-record-sets', '--hosted-zone-id', zone,
                     '--change-batch', 'file://legacy-spf-plan.json')
        subprocess.run(['aws', 'route53', 'wait', 'resource-record-sets-changed',
                        '--id', result['ChangeInfo']['Id']], check=True)
    after = aws('route53', 'list-resource-record-sets', '--hosted-zone-id', zone)['ResourceRecordSets']
    after_txt = simple_rrset(after, 'TXT')
    if (changes_for(after) or after_txt['TTL'] != original['TTL']
            or txt_values(after_txt) - {DESIRED} != before_other_txt
            or google_mx_only(after) != before_mx):
        raise RuntimeError('Route 53 read-back failed. Review the saved before/plan evidence.')
    if verify_authority(zone, after) != servers:
        raise RuntimeError('Public authority changed during repair. Review DNS before continuing.')
    print('PASS: Google-only SPF, preserved other apex TXT and MX, verified on all authoritative nameservers.')
    print('Actual mail delivery and SPF/DKIM/DMARC alignment still require separately authorized delivery evidence.')


if __name__ == '__main__':
    main()
