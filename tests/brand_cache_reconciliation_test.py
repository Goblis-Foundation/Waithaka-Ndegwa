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
    def test_wrong_scope_rejected_before_aws(self):
        with self.assertRaises(ValueError):m.invalidate(["/*"])
if __name__=="__main__":unittest.main(verbosity=2)
