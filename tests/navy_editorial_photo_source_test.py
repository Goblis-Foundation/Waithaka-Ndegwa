#!/usr/bin/env python3
import copy,importlib.util,json,unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("photo_review",ROOT/"bin/review-opportunity-photo-context-20261210.py")
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
class NavySourceTest(unittest.TestCase):
    def setUp(self):
        self.candidate=json.loads((ROOT/"app/content/opportunity-photo-context-preview-20261210.json").read_text())["candidates"][0]
        self.page={"title":"File:"+mod.PD_FILE,"categories":[{"title":x} for x in mod.PD_CATEGORIES],"imageinfo":[{"sha1":mod.PD_SHA,"width":4256,"height":2832,"mime":"image/jpeg","extmetadata":{k:{"value":v} for k,v in {"LicenseShortName":"Public domain","Copyrighted":"False","Artist":self.candidate["credit_expected"],"ImageDescription":"Plenary Hall, Addis Ababa","LicenseUrl":""}.items()}}]}
    def test_pinned_navy_record(self):
        mod.validate_navy_source(self.candidate,self.page)
    def test_missing_rights_category(self):
        self.page["categories"].pop()
        with self.assertRaises(ValueError):mod.validate_navy_source(self.candidate,self.page)
    def test_copyrighted(self):
        self.page["imageinfo"][0]["extmetadata"]["Copyrighted"]["value"]="True"
        with self.assertRaises(ValueError):mod.validate_navy_source(self.candidate,self.page)
    def test_changed_original(self):
        self.page["imageinfo"][0]["sha1"]="0"*40
        with self.assertRaises(ValueError):mod.validate_navy_source(self.candidate,self.page)
    def test_unrelated_file(self):
        self.candidate["id"]="unrelated"
        with self.assertRaises(ValueError):mod.validate_navy_source(self.candidate,self.page)
if __name__=="__main__":unittest.main()
