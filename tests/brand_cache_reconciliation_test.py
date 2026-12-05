#!/usr/bin/env python3
import importlib.util
from pathlib import Path
import unittest
from unittest.mock import Mock
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("cache",ROOT/"deploy/aws/reconcile_brand_cache.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class BrandCacheTests(unittest.TestCase):
    def test_clean_cache_does_not_invalidate(self):
        expected={name:("a" if name=="social-default.png" else "b")*64 for name in m.ASSETS}
        def fetch(path):return next(digest for name,digest in expected.items() if name in path)
        purge=Mock()
        self.assertTrue(m.reconcile(expected,fetch,purge,pause=lambda _:None)["verified"]);purge.assert_not_called()
    def test_only_stale_path_purged_and_rechecked(self):
        expected={"social-default.png":"a"*64,"icon-source.png":"b"*64}
        purged=[]
        def fetch(path):
            if "icon-source.png" in path:return "b"*64
            if "?v="+"a"*16 in path or purged:return "a"*64
            return "c"*64
        def purge(paths):purged.extend(paths);return "reviewed-id"
        result=m.reconcile(expected,fetch,purge,pause=lambda _:None)
        self.assertTrue(result["verified"])
        self.assertEqual(purged,["/assets/images/social-default.png*"])
        self.assertEqual(result["invalidation"],"reviewed-id")
    def test_wrong_origin_never_invalidated(self):
        purge=Mock()
        with self.assertRaises(RuntimeError):m.reconcile({"social-default.png":"a"*64},lambda _:"b"*64,purge,pause=lambda _:None)
        purge.assert_not_called()
    def test_independent_incident_reconciled_even_when_local_cache_is_fresh(self):
        expected=m.INCIDENT_EXPECTED
        def fetch(path):return next(digest for name,digest in expected.items() if name in path)
        purge=Mock(return_value="same-review-invalidation")
        result=m.reconcile(expected,fetch,purge,pause=lambda _:None,reviewed_incident=True)
        self.assertTrue(result["verified"])
        purge.assert_called_once_with(sorted("/assets/images/"+name+"*" for name in m.ASSETS),caller_reference=m.INCIDENT_REFERENCE)
        self.assertEqual(result["reviewed_incident"],m.INCIDENT_REFERENCE)
        purge.reset_mock()
        with self.assertRaises(RuntimeError):
            m.reconcile(expected,lambda _:"c"*64,purge,pause=lambda _:None,reviewed_incident=True)
        purge.assert_not_called()
    def test_idempotent_cloudfront_poll_checks_exact_batch_and_status(self):
        from unittest.mock import patch
        paths=sorted("/assets/images/"+name+"*" for name in m.ASSETS)
        dist="E1234567890AB"
        arn="arn:aws:cloudfront::"+m.ACCOUNT+":distribution/"+dist
        calls=[]
        def aws(*args):
            if args[:2]==("sts","get-caller-identity"):return {"Account":m.ACCOUNT}
            if args[:2]==("cloudformation","describe-stacks"):return {"Stacks":[{"StackStatus":"CREATE_COMPLETE","Outputs":[{"OutputKey":"DistributionId","OutputValue":dist},{"OutputKey":"DistributionArn","OutputValue":arn}]}]}
            if args[:2]==("cloudfront","get-distribution"):return {"Distribution":{"ARN":arn,"DistributionConfig":{"Aliases":{"Items":["www.waithakandegwa.com"]}}}}
            self.assertEqual(args[:2],("cloudfront","create-invalidation"))
            import json
            batch=json.loads(args[args.index("--invalidation-batch")+1]);calls.append(batch)
            return {"Invalidation":{"Id":"fixed-id","InvalidationBatch":batch,"Status":"InProgress" if len(calls)==1 else "Completed"}}
        with patch.object(m,"aws",side_effect=aws):
            self.assertEqual(m.invalidate(paths,m.INCIDENT_REFERENCE,pause=lambda _:None),"fixed-id")
        self.assertEqual(len(calls),2);self.assertEqual(calls[0],calls[1])
        self.assertEqual(calls[0]["CallerReference"],m.INCIDENT_REFERENCE)
        self.assertEqual(calls[0]["Paths"],{"Quantity":2,"Items":paths})
    def test_wrong_scope_rejected_before_aws(self):
        with self.assertRaises(ValueError):m.invalidate(["/*"])
if __name__=="__main__":unittest.main(verbosity=2)
