#!/usr/bin/env python3
import importlib.util, unittest
from unittest.mock import patch
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("audit",ROOT/"deploy/aws/audit_public_brand_navigation.py")
a=importlib.util.module_from_spec(spec);spec.loader.exec_module(a)
def fixture(body):
    img="https://www.waithakandegwa.com/assets/images/editorial-photos/climate-learning-20261205-photo-v1.jpg"
    return a.Document('<html><head><title>Opportunities</title><link rel="canonical" href="https://www.waithakandegwa.com/opportunities"><meta property="og:site_name" content="Waithaka Ndegwa"><meta property="og:image" content="'+img+'"><meta name="twitter:image" content="'+img+'"></head><body><main><h1>Opportunities</h1>'+body+'</main></body></html>')
class AuditTests(unittest.TestCase):
    def test_safe_public_scope(self):
        for path in ("/write/login","/client/order/secret","/payments/status","/newsletter/unsubscribe?token=private","/contact?token=secret","/opportunities?search=secret","/opportunities?page=100","https://example.org/opportunities","/opportunities/country/../delete","/opportunities/apply","/opportunities?status=all&status=closed"):
            self.assertIsNone(a.public_route(path),path)
        self.assertEqual(a.public_route("/opportunities?status=all&browse=all&page=2"),"/opportunities?browse=all&page=2&status=all")
        self.assertEqual(a.public_route("/opportunities/country/malawi"),"/opportunities/country/malawi")
        self.assertIsNone(a.image_route("https://other.test/assets/images/a.jpg"))
        self.assertIsNone(a.image_route("/assets/images/../private.png"))
    def test_bad_banner_and_links(self):
        p=fixture('<header class="desk-hero"><a href="/about" target="_blank"><img class="editorial-directory-art" src="/assets/images/kenya-campus.jpg" alt="Strathmore"></a><p>People · Ideas · Impact</p></header>')
        failures=a.document_findings("/opportunities",p)
        self.assertTrue(any("Forced new browser context" in x for x in failures))
        self.assertTrue(any("Retired slogan" in x for x in failures))
        self.assertTrue(any("unrelated institutional" in x for x in failures))
        self.assertTrue(any("unnecessarily linked" in x for x in failures))
    def test_correct_contextual_banner(self):
        img="https://www.waithakandegwa.com/assets/images/editorial-photos/climate-learning-20261205-photo-v1.jpg"
        p=fixture('<figure data-directory-banner><img data-editorial-photo class="editorial-directory-art" src="'+img+'" alt="Practical learning in Kenya"><figcaption>Contextual photograph; no programme, provider or award affiliation is implied.</figcaption></figure><a href="/about" rel="noopener">Read</a><script>const s="People · Ideas · Impact";</script>')
        self.assertEqual(a.document_findings("/opportunities",p),[])
        self.assertEqual(p.links,["/about"])
    def test_public_download_contract(self):
        path="/resources/first-customer-checklist/download"
        self.assertEqual(a.public_route(path),path)
        with patch.object(a,"get",return_value=(200,b"Editable worksheet","text/plain; charset=utf-8","")):
            self.assertEqual(a.inspect(path)["findings"],[])
        for response in [(404,b"","text/html",""),(200,b"","text/plain",""),(200,b"<html>Error</html>","text/html","")]:
            with patch.object(a,"get",return_value=response):self.assertTrue(a.inspect(path)["findings"])
    def test_missing_image_and_logo(self):
        p=fixture('<figure data-article-banner><img src="/assets/images/logo.png"></figure>')
        f=a.document_findings("/my-thoughts/example",p)
        self.assertTrue(any("Legacy logo" in x for x in f));self.assertTrue(any("logo-only" in x for x in f));self.assertTrue(any("missing alt" in x for x in f))
if __name__=="__main__":unittest.main(verbosity=2)
