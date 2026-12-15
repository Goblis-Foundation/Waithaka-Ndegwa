#!/usr/bin/env python3
"""Offline tests for retirement cache recovery; no network or AWS calls."""
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch
import zipfile
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'deploy/aws'))
import reconcile_retired_asset_cache as m
REV = 'a' * 40

class RetirementTests(unittest.TestCase):
    def test_origin_must_return_410_before_invalidation(self):
        purge = Mock()
        with self.assertRaises(RuntimeError):
            m.reconcile(REV, read=lambda path: 200, purge=purge, pause=lambda n: None)
        purge.assert_not_called()

    def test_known_incident_is_cleared_even_on_fresh_runner(self):
        purge = Mock(return_value='incident-id')
        result = m.reconcile(REV, read=lambda path: 410, purge=purge, pause=lambda n: None)
        self.assertTrue(result['verified'])
        purge.assert_called_once_with(m.INCIDENT_REFERENCE)
        self.assertEqual(result['scope'], m.INVALIDATION_PATH)

    def test_stale_alias_after_incident_gets_new_exact_batch(self):
        calls = []
        def read(path):
            return 410 if '?v=' in path or len(calls) == 2 else 200
        def purge(reference):
            calls.append(reference)
            return str(len(calls))
        self.assertTrue(m.reconcile(REV, read, purge, pause=lambda n: None)['verified'])
        self.assertEqual(calls, [m.INCIDENT_REFERENCE, 'wn-retired-schooling-' + REV])

    def test_persistent_200_is_failure(self):
        result = m.reconcile(REV, lambda p: 410 if '?v=' in p else 200, Mock(return_value='id'), pause=lambda n: None)
        self.assertFalse(result['verified'])

    def test_bundle_must_have_correct_revision_and_no_retired_asset(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'release.zip'
            def bundle(revision, retired):
                with zipfile.ZipFile(path, 'w') as z:
                    z.writestr('app/release-identity.json', json.dumps({'schema':1,'revision':revision}))
                    if retired:
                        z.writestr('assets/images/journey/early-learning-960w.webp', b'fixture')
            bundle(REV, False)
            m.bundle_retired_absent(path, REV)
            for revision, retired in [('b'*40, False), (REV, True)]:
                bundle(revision, retired)
                with self.assertRaises(RuntimeError):
                    m.bundle_retired_absent(path, REV)

    def test_aws_exact_scope_and_idempotent_poll(self):
        dist = 'E1234567890AB'
        arn = 'arn:aws:cloudfront::' + m.ACCOUNT + ':distribution/' + dist
        calls = []
        def fake(*args):
            if args[:2] == ('sts', 'get-caller-identity'):
                return {'Account': m.ACCOUNT}
            if args[:2] == ('cloudformation', 'describe-stacks'):
                return {'Stacks':[{'StackStatus':'CREATE_COMPLETE','Outputs':[{'OutputKey':'DistributionId','OutputValue':dist},{'OutputKey':'DistributionArn','OutputValue':arn}]}]}
            if args[:2] == ('cloudfront', 'get-distribution'):
                return {'Distribution':{'ARN':arn,'DistributionConfig':{'Aliases':{'Items':['www.waithakandegwa.com']}}}}
            self.assertEqual(args[:2], ('cloudfront', 'create-invalidation'))
            batch = json.loads(args[args.index('--invalidation-batch') + 1])
            calls.append(batch)
            return {'Invalidation':{'Id':'fixed-id','InvalidationBatch':batch,'Status':'InProgress' if len(calls)==1 else 'Completed'}}
        with patch.object(m, 'aws', side_effect=fake):
            self.assertEqual(m.invalidate(m.INCIDENT_REFERENCE, pause=lambda n: None), 'fixed-id')
        self.assertEqual(calls[0], calls[1])
        self.assertEqual(calls[0]['Paths'], {'Quantity':1,'Items':[m.INVALIDATION_PATH]})
        with patch.object(m, 'aws') as aws:
            with self.assertRaises(ValueError):
                m.invalidate('/*')
            aws.assert_not_called()
        with patch.object(m, 'aws', return_value={'Account':'wrong'}) as aws:
            with self.assertRaises(RuntimeError):
                m.invalidate(m.INCIDENT_REFERENCE)
            self.assertEqual(aws.call_count,1)
if __name__ == '__main__':
    unittest.main(verbosity=2)
