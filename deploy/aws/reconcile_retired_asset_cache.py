#!/usr/bin/env python3
"""Clear the documented retired-photo edge incident; fail closed on live origin or identity mismatch."""
import argparse
import json
import re
import time
import urllib.error
import urllib.request
import zipfile
from pathlib import Path
from reconcile_brand_cache import aws, ACCOUNT, ROOT, NoRedirect
from verify_release_identity import verify, SHA

ASSETS = ('/assets/images/journey/early-learning.webp', '/assets/images/journey/early-learning-480w.webp')
RETIRED = re.compile(r'assets/images/journey/early-learning(?:-[0-9]+w)?\.webp\Z', re.I)
INVALIDATION_PATH = '/assets/images/journey/early-learning*'
INCIDENT_REFERENCE = 'wn-retired-schooling-49530231442'

def bundle_retired_absent(path, revision):
    if not SHA.fullmatch(revision):
        raise ValueError('Invalid revision')
    with zipfile.ZipFile(path) as z:
        if z.namelist().count('app/release-identity.json') != 1 or json.loads(z.read('app/release-identity.json')) != {'schema': 1, 'revision': revision}:
            raise RuntimeError('Bundle identity differs')
        if any(RETIRED.fullmatch(name) for name in z.namelist()):
            raise RuntimeError('Retired photograph remains in immutable bundle')

def fetch(path):
    if not any(path == p or re.fullmatch(re.escape(p) + r'\?v=retired-[a-f0-9]{40}', path) for p in ASSETS):
        raise ValueError('Unexpected public asset probe')
    request = urllib.request.Request(ROOT + path, headers={'User-Agent': 'Waithaka-Retired-Asset-Acceptance/1.0', 'Cache-Control': 'no-cache, no-store'})
    try:
        response = urllib.request.build_opener(NoRedirect()).open(request, timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        status = response.code
        if status not in (200, 410):
            raise RuntimeError('Unexpected retired asset HTTP status: ' + str(status))
        return status

def invalidate(reference, pause=time.sleep):
    if reference != INCIDENT_REFERENCE and not re.fullmatch(r'wn-retired-schooling-[a-f0-9]{40}', reference):
        raise ValueError('Unexpected invalidation reference')
    if aws('sts', 'get-caller-identity').get('Account') != ACCOUNT:
        raise RuntimeError('Wrong AWS account')
    stacks = aws('cloudformation', 'describe-stacks', '--stack-name', 'waithaka-edge').get('Stacks', [])
    if len(stacks) != 1 or stacks[0].get('StackStatus') not in {'CREATE_COMPLETE', 'UPDATE_COMPLETE'}:
        raise RuntimeError('Edge stack not stable')
    outputs = {o['OutputKey']: o['OutputValue'] for o in stacks[0]['Outputs']}
    dist = outputs.get('DistributionId', '')
    arn = 'arn:aws:cloudfront::' + ACCOUNT + ':distribution/' + dist
    if not re.fullmatch(r'[A-Z0-9]{8,24}', dist) or outputs.get('DistributionArn') != arn:
        raise RuntimeError('Wrong distribution identity')
    current = aws('cloudfront', 'get-distribution', '--id', dist)['Distribution']
    if current.get('ARN') != arn or 'www.waithakandegwa.com' not in current.get('DistributionConfig', {}).get('Aliases', {}).get('Items', []):
        raise RuntimeError('Wrong site distribution')
    batch = {'Paths': {'Quantity': 1, 'Items': [INVALIDATION_PATH]}, 'CallerReference': reference}
    identity = None
    for attempt in range(24):
        result = aws('cloudfront', 'create-invalidation', '--distribution-id', dist, '--invalidation-batch', json.dumps(batch, separators=(',', ':')))['Invalidation']
        if result.get('InvalidationBatch') != batch or not result.get('Id') or (identity is not None and identity != result['Id']):
            raise RuntimeError('Unexpected invalidation identity or scope')
        identity = result['Id']
        if result.get('Status') == 'Completed':
            return identity
        if result.get('Status') != 'InProgress':
            raise RuntimeError('Unexpected invalidation status')
        if attempt < 23:
            pause(10)
    raise RuntimeError('Scoped invalidation did not complete')

def reconcile(revision, read=fetch, purge=invalidate, pause=time.sleep):
    if not SHA.fullmatch(revision):
        raise ValueError('Invalid revision')
    # The release-derived cache key must return 410 before any invalidation.
    # The static cache policy forwards the v query parameter to the origin.
    checks = []
    for path in ASSETS:
        fresh = read(path + '?v=retired-' + revision)
        if fresh != 410:
            raise RuntimeError('Fresh retired asset still accessible; origin removal not established: ' + path)
        before = read(path)
        checks.append({'path': path, 'fresh': fresh, 'before': before})
    # A fixed idempotent invalidation resolves the documented distributed edge
    # incident even when the current runner sees fresh bytes. If stale bytes
    # are observed on a later release, use a new revision-bound request.
    reference = 'wn-retired-schooling-' + revision if any(r['before'] != 410 for r in checks) else INCIDENT_REFERENCE
    # Always complete the historical global invalidation; a second request is
    # only necessary when an observed stale alias survives that completed batch.
    invalidations = [purge(INCIDENT_REFERENCE)]
    for row in checks:
        row['after'] = read(row['path'])
    if any(row['after'] != 410 for row in checks) and reference != INCIDENT_REFERENCE:
        invalidations.append(purge(reference))
    for attempt in range(18):
        for row in checks:
            row['after'] = read(row['path'])
        if all(row['after'] == 410 for row in checks):
            return {'verified': True, 'invalidations': invalidations, 'scope': INVALIDATION_PATH, 'checks': checks}
        if attempt < 17:
            pause(10)
    return {'verified': False, 'invalidations': invalidations, 'scope': INVALIDATION_PATH, 'checks': checks}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--bundle', required=True)
    parser.add_argument('--expected-revision', required=True)
    parser.add_argument('--report', required=True)
    args = parser.parse_args()
    report = {'revision': args.expected_revision, 'verified': False}
    out = Path(args.report)
    out.parent.mkdir(parents=True, exist_ok=True)
    try:
        bundle_retired_absent(args.bundle, args.expected_revision)
        if not verify(args.expected_revision):
            raise RuntimeError('Live application revision differs')
        report.update(reconcile(args.expected_revision))
        if report['verified'] and not verify(args.expected_revision):
            report['verified'] = False
            raise RuntimeError('Live application revision changed during cache reconciliation')
    except Exception as exc:
        report['error'] = type(exc).__name__ + ': ' + str(exc)[:400]
    out.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report, indent=2), flush=True)
    if not report['verified']:
        raise SystemExit('Retired public asset cache acceptance did not pass')
if __name__ == '__main__':
    main()
