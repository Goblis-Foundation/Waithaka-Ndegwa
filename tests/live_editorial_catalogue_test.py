#!/usr/bin/env python3
"""Offline acceptance-rule tests; no requests or public writes."""
import datetime as dt
import hashlib
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import MagicMock, patch
import http.client
import ssl
import urllib.error

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("audit",ROOT/"deploy/aws/audit_live_editorial_catalogue.py")
audit=importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)
def at(value):return dt.datetime.fromisoformat(value)
ENTRY={"routing":"personal_only","slug":"example-scholarship-2027","aliases":["example-scholarship-2027","existing-scholarship-2027"],"source_key":"example:2027","deadline_iso":"2027-01-05T23:59:00+02:00","opens_iso":"2026-12-07T09:00:00+02:00","deadline_label":"5 January 2027; confirm official cutoff","apply_url":"https://example.invalid/apply","sources":[["Official source","https://example.invalid/terms"]]}
def page(status,cta=False):
    button='<a class="desk-button primary" href="https://example.invalid/apply">Apply</a>' if cta else ''
    return audit.Page('<main><aside data-opportunity-status="'+status+'">Status</aside><dl><dt>Deadline</dt><dd>'+ENTRY["deadline_label"]+'</dd></dl><footer class="desk-card desk-cta">'+button+'<p><a href="https://example.invalid/terms">Official source</a></p></footer></main>')
class AcceptanceTests(unittest.TestCase):
    def test_transient_transport_retries_exact_canonical_get(self):
        response=MagicMock()
        response.__enter__.return_value=response
        response.status=200
        response.read.return_value=b"reviewed"
        response.headers={"Content-Type":"image/jpeg"}
        opener=MagicMock()
        opener.open.side_effect=[urllib.error.URLError(ConnectionResetError(104,"reset")),TimeoutError("timeout"),response]
        with patch.object(audit.urllib.request,"build_opener",return_value=opener), patch.object(audit.time,"sleep") as sleep:
            self.assertEqual(audit.get("/assets/images/reviewed.jpg"),(200,b"reviewed","image/jpeg"))
        self.assertEqual(opener.open.call_count,3)
        self.assertEqual([c.args[0] for c in sleep.call_args_list],[0.5,1.0])
        for call in opener.open.call_args_list:
            self.assertEqual(call.args[0].full_url,audit.BASE+"/assets/images/reviewed.jpg")
            self.assertEqual(call.kwargs["timeout"],30)
    def test_partial_read_is_discarded_and_persistent_reset_fails(self):
        response=MagicMock()
        response.__enter__.return_value=response
        response.read.side_effect=http.client.IncompleteRead(b"partial",100)
        opener=MagicMock()
        opener.open.side_effect=[response,ConnectionResetError("reset"),ConnectionResetError("reset")]
        with patch.object(audit.urllib.request,"build_opener",return_value=opener), patch.object(audit.time,"sleep") as sleep:
            with self.assertRaises(ConnectionResetError):audit.get("/my-thoughts/example")
        self.assertEqual(opener.open.call_count,3)
        self.assertEqual(sleep.call_count,2)
    def test_nontransient_http_tls_and_invalid_urls_are_not_retried(self):
        opener=MagicMock()
        for status in (301,404,503):
            opener.open.reset_mock()
            opener.open.side_effect=urllib.error.HTTPError(audit.BASE+"/x",status,"status",{},None)
            with patch.object(audit.urllib.request,"build_opener",return_value=opener), patch.object(audit.time,"sleep") as sleep:
                self.assertEqual(audit.get("/x"),(status,b"",""))
            self.assertEqual(opener.open.call_count,1)
            sleep.assert_not_called()
        opener.open.reset_mock()
        opener.open.side_effect=urllib.error.URLError(ssl.SSLCertVerificationError("certificate"))
        with patch.object(audit.urllib.request,"build_opener",return_value=opener), patch.object(audit.time,"sleep") as sleep:
            with self.assertRaises(urllib.error.URLError):audit.get("/x")
        self.assertEqual(opener.open.call_count,1)
        sleep.assert_not_called()
        with patch.object(audit.urllib.request,"build_opener") as build:
            with self.assertRaises(ValueError):audit.get("https://other.example/x")
            build.assert_not_called()
    def test_oversized_response_does_not_retry(self):
        response=MagicMock()
        response.__enter__.return_value=response
        response.read.return_value=b"12345"
        opener=MagicMock()
        opener.open.return_value=response
        with patch.object(audit.urllib.request,"build_opener",return_value=opener), patch.object(audit.time,"sleep") as sleep:
            with self.assertRaises(ValueError):audit.get("/x",limit=4)
        self.assertEqual(opener.open.call_count,1)
        sleep.assert_not_called()
    def test_separate_deployed_evidence_root(self):
        self.assertEqual(audit.evidence_root({}),ROOT)
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            with self.assertRaises(ValueError):
                audit.evidence_root({"EDITORIAL_RELEASE_ROOT":tmp})
            (root/"app/content").mkdir(parents=True)
            (root/"app/opportunity_countries.php").write_text("<?php // fixture")
            self.assertEqual(audit.evidence_root({"EDITORIAL_RELEASE_ROOT":tmp}),root.resolve())
            # Historical release evidence need not contain the current audit code or tests.
            self.assertFalse((root/"tests/live_editorial_catalogue_test.py").exists())
            self.assertFalse((root/"deploy/aws/audit_live_editorial_catalogue.py").exists())
    def test_local_photo_credit_links(self):
        anchors={"photo-verified-example"}
        valid=audit.Page('<main><span class="editorial-photo-credit"><a href="/photo-credits#photo-verified-example">Photo credit</a></span><a href="https://provider.example/apply">Official application</a></main>')
        self.assertEqual(audit.credit_checks(valid,anchors,True),[])
        external=audit.Page('<span class="editorial-photo-credit"><a href="https://creativecommons.org/licenses/by-sa/4.0/">Licence</a></span>')
        self.assertTrue(audit.credit_checks(external,anchors,True))
        missing=audit.Page('<main><span class="editorial-photo-credit"><a href="/photo-credits#missing">Photo credit</a></span></main>')
        self.assertTrue(audit.credit_checks(missing,anchors,True))
        self.assertTrue(audit.credit_checks(audit.Page('<main>No credit</main>'),anchors,True))
        self.assertEqual(audit.credit_checks(audit.Page('<main>No photo</main>'),anchors,False),[])
        self.assertTrue(audit.credit_policy_enabled(ROOT))
    def test_consolidated_photo_sources(self):
        anchors={"photo-verified-example","photo-second"}
        img='<img data-editorial-photo data-editorial-photo-id="verified-example">'
        link='<footer><a data-editorial-photo-sources href="/photo-credits">Image sources</a></footer>'
        self.assertEqual(audit.credit_checks(audit.Page(img+link),anchors,True),[])
        self.assertEqual(audit.credit_checks(audit.Page(img+img.replace("verified-example","second")+link),anchors,False),[])
        for markup in (img, img+link+link, img.replace("verified-example","unknown")+link,
                       img.replace(' data-editorial-photo-id="verified-example"','')+link,
                       img+link.replace("/photo-credits","https://elsewhere.example/photo-credits")):
            self.assertTrue(audit.credit_checks(audit.Page(markup),anchors,True))
        self.assertEqual(audit.credit_checks(audit.Page(link),anchors,False),[])
    def test_exact_lifecycle(self):
        for timestamp,state in [("2026-12-07T06:59:59+00:00","upcoming"),("2026-12-07T07:00:00+00:00","current"),("2027-01-05T21:59:00+00:00","closed"),("2027-05-01T00:00:00+00:00","archived")]:
            self.assertEqual(audit.scholarship_state(ENTRY,at(timestamp)),state)
    def test_date_only_worldwide_boundary(self):
        e=dict(ENTRY,deadline_iso=None,deadline_date="2026-12-30",opens_iso=None)
        self.assertEqual(audit.scholarship_state(e,at("2026-12-31T11:59:59+00:00")),"current")
        self.assertEqual(audit.scholarship_state(e,at("2026-12-31T12:00:00+00:00")),"closed")
    def test_application_gates(self):
        future=at("2026-12-05T13:00:00+00:00")
        current=at("2026-12-08T13:00:00+00:00")
        self.assertEqual(audit.scholarship_checks(page("upcoming"),ENTRY,future),("upcoming",[]))
        self.assertEqual(audit.scholarship_checks(page("current",True),ENTRY,current),("current",[]))
        self.assertTrue(audit.scholarship_checks(page("upcoming",True),ENTRY,future)[1])
        self.assertTrue(audit.scholarship_checks(page("current"),ENTRY,current)[1])
        self.assertTrue(audit.scholarship_checks(audit.Page('<p>Wrong deadline</p>'),ENTRY,current)[1])
    def test_rolling_reviewed_opportunity(self):
        e=dict(ENTRY,deadline_mode="rolling",deadline_iso=None,deadline_date="",opens_iso=None)
        now=at("2026-12-05T13:00:00+00:00")
        self.assertEqual(audit.scholarship_state(e,now),"current")
        self.assertEqual(audit.scholarship_checks(page("current",True),e,now),("current",[]))
        self.assertEqual(audit.scholarship_state(dict(e,opens_iso="2026-12-07T09:00:00+02:00"),now),"upcoming")
        with self.assertRaises(ValueError):
            audit.scholarship_state(dict(e,deadline_date="2027-01-01"),now)
    def test_unknown_date_is_not_invented(self):
        e=dict(ENTRY,deadline_mode="unknown",deadline_iso=None,deadline_date="",opens_iso=None)
        now=at("2026-12-05T13:00:00+00:00")
        self.assertEqual(audit.scholarship_state(e,now),"current")
        self.assertEqual(audit.scholarship_checks(page("current",True),e,now),("current",[]))
        self.assertEqual(audit.scholarship_state(dict(e,opens_iso="2026-12-07T09:00:00+02:00"),now),"upcoming")
    def test_reviewed_manifest_inventory_and_cross_release_duplicates(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);content=root/"app/content";content.mkdir(parents=True)
            first,second,third,fourth,fifth,sixth,seventh,eighth,ninth=audit.REVIEWED_MANIFESTS
            def write(manifest,entries):
                (content/manifest[0]).write_text(json.dumps({"release":manifest[1],"entries":entries}))
            write(first,[ENTRY])
            e,findings=audit.reviewed_inventory(root,set())
            self.assertEqual(len(e),1);self.assertFalse(findings)
            unaoc=dict(ENTRY,slug="example-peacebuilders-2027",aliases=["example-peacebuilders-2027"],source_key="example:unaoc")
            malawi=dict(ENTRY,slug="example-malawi-rolling",aliases=["example-malawi-rolling","existing-malawi-rolling"],source_key="example:malawi",deadline_mode="rolling",deadline_iso=None,deadline_date="",opens_iso=None)
            write(second,[unaoc]);write(third,[malawi])
            alias="/opportunities/existing-malawi-rolling";canonical="/opportunities/example-malawi-rolling"
            e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),3);self.assertFalse(findings)
            self.assertEqual(e[alias]["audit_release"],third[1])
            aurora=dict(ENTRY,slug="example-aurora-research",aliases=["example-aurora-research"],source_key="example:aurora",deadline_mode="unknown",deadline_iso=None,deadline_date="",opens_iso=None)
            write(fourth,[aurora])
            e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),4);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-aurora-research"]["audit_release"],fourth[1])
            each=dict(ENTRY,slug="example-each",aliases=["example-each"],source_key="example:each",deadline_mode="unknown",deadline_iso=None,deadline_date="2027-01-05",opens_iso=None)
            write(fifth,[each])
            e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),5);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-each"]["audit_release"],fifth[1])
            choreo=dict(ENTRY,slug="example-choreomundus",aliases=["example-choreomundus"],source_key="example:choreomundus",deadline_mode="fixed",deadline_iso="2027-01-15T23:59:00+02:00",deadline_date="",opens_iso=None)
            write(sixth,[choreo]);e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),6);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-choreomundus"]["audit_release"],sixth[1])
            na=dict(ENTRY,slug="example-north-america",aliases=["example-north-america"],source_key="example:north-america")
            write(seventh,[na]);e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),7);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-north-america"]["audit_release"],seventh[1])
            campus=dict(ENTRY,slug="example-asia-egypt",aliases=["example-asia-egypt"],source_key="example:asia-egypt")
            write(eighth,[campus]);e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),8);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-asia-egypt"]["audit_release"],eighth[1])
            residency=dict(ENTRY,slug="example-residency",aliases=["example-residency"],source_key="example:residency")
            write(ninth,[residency]);e,findings=audit.reviewed_inventory(root,{alias})
            self.assertEqual(len(e),9);self.assertFalse(findings)
            self.assertEqual(e["/opportunities/example-residency"]["audit_release"],ninth[1])
            e,findings=audit.reviewed_inventory(root,{alias,canonical})
            self.assertEqual(len(findings),1)
            write(third,[dict(malawi,source_key=unaoc["source_key"])])
            with self.assertRaises(ValueError):audit.reviewed_inventory(root,set())
            write(third,[dict(malawi,aliases=malawi["aliases"]+unaoc["aliases"])])
            with self.assertRaises(ValueError):audit.reviewed_inventory(root,set())
            write(third,[dict(malawi,aliases=malawi["aliases"]+[malawi["aliases"][0]])])
            with self.assertRaises(ValueError):audit.reviewed_inventory(root,set())
    def test_humboldt_exact_reviewed_context(self):
        expected=audit.photo_assignments(ROOT)
        image=expected["/opportunities/humboldt-residency-oceanic-horizons-2027"]
        self.assertIn("mombasa-container-ship-20261206-maritime-v1.jpg",image["url"])
        self.assertEqual(image["sha256"],"2068d692c7005694786ec99218650ded7a701f5f03197636043b92f61ebf3ff6")
        self.assertEqual(image["small_sha256"],"7694cfa996ac76feb16cc5b4bd20ddc84381801e294b0524d2be541200e7b191")
    def test_aurora_each_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        if not (root/"app/content/editorial-photo-aurora-each-20261205.json").is_file():
            self.skipTest("Older evidence tree predates the two additional photographs")
        expected=audit.photo_assignments(root)
        self.assertEqual(expected["/opportunities/each-erasmus-mundus-analytical-chemistry-2027"]["sha256"],"bbc7f68b799f21e09433fd0b538aa4126dff885eab1c245d58bb2c3db2c668e7")
        self.assertEqual(expected["/opportunities/aurora-humanitarian-research-grants"]["sha256"],"c1b9cf1c8e74bc3134257768c1435ff609881844768dcca6f152ba48420cbd38")
        self.assertNotIn("/opportunities/opportunities-directory",expected)
    def test_choreomundus_photo_assignment(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        route="/opportunities/choreomundus-erasmus-mundus-scholarships-2027"
        self.assertEqual(expected[route]["sha256"],"6e778bddeafdf133838f2301486ad6cef4ed97c88b65c8435d4f71371fa2dcb8")
        self.assertIn("vmu-central-building-20261206-photo-v1.jpg",expected[route]["url"])
        self.assertNotIn("/opportunities/opportunities-directory",expected)
    def test_contextual_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        manifest=json.loads((root/"app/content/editorial-photo-context-assignments-20261206.json").read_text())
        for row in manifest["assignments"]:
            prefix={"articles":"/my-thoughts/","opportunities":"/opportunities/"}[row["scope"]]
            image=expected[prefix+row["slug"]]
            self.assertIn(row["photo_id"]+"-",image["url"])
            self.assertRegex(image["sha256"],r"^[a-f0-9]{64}$")
        self.assertEqual(len(manifest["assignments"]),21)
        self.assertEqual(expected["/opportunities/beit-trust-postgraduate-scholarships-2027-2028"],expected["/opportunities/mastercard-cambridge-scholars-2027-2028"])
    def test_9_december_contextual_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        manifest=json.loads((root/"app/content/editorial-photo-context-assignments-20261209b.json").read_text())
        self.assertEqual(manifest["revision"],"20261209-context-v1")
        self.assertEqual(len(manifest["assignments"]),1)
        pinned={
            "/opportunities/au-ecosocc-civil-society-democratic-resilience-book-2026":("adef-meeting-african-union-2016","834e2695ee6de5dea367fb61d4372fa12413e946bfc8e72d1bdf619d681525f9","118d0c73f1b187df7212c45cbce420404f1f2b1565203092d81dc1b146235633","editorial-photos-au-ecosocc"),
        }
        for route,(photo_id,full_hash,small_hash,directory) in pinned.items():
            entry=expected[route]
            self.assertIn(photo_id+"-",entry["url"])
            self.assertEqual(entry["sha256"],full_hash)
            self.assertEqual(entry["small_sha256"],small_hash)
            self.assertIn(directory+"/",entry["url"])
            self.assertIn(photo_id+"-",entry["small_url"])
            full=root/"assets/images"/directory/entry["url"].rsplit("/",1)[-1]
            small=root/"assets/images"/directory/entry["small_url"].rsplit("/",1)[-1]
            self.assertEqual(hashlib.sha256(full.read_bytes()).hexdigest(),full_hash)
            self.assertEqual(hashlib.sha256(small.read_bytes()).hexdigest(),small_hash)
        # The old candidates are still excluded; the new assignments have exact pins.
        final=json.loads((root/"app/content/editorial-photo-context-assignments-20261210.json").read_text())
        self.assertEqual(final["revision"],"20261210-context-v1")
        self.assertEqual(len(final["assignments"]),2)
        pinned_final={
            "/opportunities/mo-ibrahim-leadership-fellowship-uneca-2027":("un-addis-ababa-plenary-hall-2009","63205da2c5e320640bf78a67ab211ce84fc3b6729a3f85c969440a056a3a0a99","e30c41c1dfeb7e189daa8fa725b26077f7082dc2c4c4ff522c91798f54b90a57"),
            "/opportunities/thrive-fellowship-summer-2027":("stripe-san-francisco-office-2019","1bf0d6a9d1a46492d6146b585ca65f31b1f8701d4607c967fa3e3739ed6e4cb6","a9661814735d8c04b5106b8f123ce752aeed8ba9382dd1dbcc3a384ab95f774e"),
        }
        for route,(ident,full_hash,small_hash) in pinned_final.items():
            entry=expected[route]
            self.assertIn(ident+"-",entry["url"])
            self.assertEqual(entry["sha256"],full_hash)
            self.assertEqual(entry["small_sha256"],small_hash)
            for key,digest in (("url",full_hash),("small_url",small_hash)):
                p=root/"assets/images/editorial-photos-final-context"/entry[key].rsplit("/",1)[-1]
                self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),digest)
        self.assertNotIn("puck-building-new-york-2010",str(expected))
        self.assertNotIn("africa-hall-uneca-workshop-2006",str(expected))
        assignment=json.loads((root/"app/content/editorial-photo-delivery-article-assignment-20261210.json").read_text())
        self.assertEqual(assignment["revision"],"20261210-delivery-article-context-v1")
        self.assertEqual(len(assignment["assignments"]),1)
        article=expected["/my-thoughts/social-enterprise-s-next-test-turning-commitments-into-delivery"]
        self.assertIn("lodwar-mothers-greenhouse-2011-",article["url"])
        self.assertEqual(article["sha256"],"ecdce4b2c48b39ad6cec3e466ffe4b680147c3d8e350bbeaca5ada3d71f3aea4")
        self.assertEqual(article["small_sha256"],"e7fb9db346cded67e017e0080244de962889a267e823f0d0baeafc097a3a03fd")
        for key,h in (("url",article["sha256"]),("small_url",article["small_sha256"])):
            image=root/"assets/images/editorial-photos-delivery-article"/article[key].rsplit("/",1)[-1]
            self.assertEqual(hashlib.sha256(image.read_bytes()).hexdigest(),h)

        self.assertEqual(expected["/opportunities/jj-wbgsp-2027-developing-country-scholarships"],expected["/opportunities/cega-african-research-fellowship-2027-2028"])
        self.assertEqual(expected["/opportunities/ecowyert-zimbabwe-regional-trade-training"],expected["/opportunities/ecowyert-south-africa-regional-trade-training"])
        self.assertEqual(expected["/opportunities/commonwealth-shared-scholarships-2027-2028"],expected["/opportunities/mastercard-cambridge-scholars-2027-2028"])
        self.assertEqual(expected["/opportunities/erasmus-mundus-joint-masters-2027"],expected["/opportunities/emildai-erasmus-mundus-masters-2027-2029"])
        self.assertTrue(audit.Page('<article data-photo-review-required><h1>Title</h1></article>').photo_review_required)
        self.assertFalse(audit.Page('<article><h1>Title</h1></article>').photo_review_required)
    def test_institutional_ev_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        pinned={"/opportunities/makerere-infectious-disease-modelling-fellowship-2026":"31c262b7d697a8d612be414d931636899a957f59ae7530f266ffaa589b7ff506","/opportunities/makerere-midwize-embolden-phd-2026":"31c262b7d697a8d612be414d931636899a957f59ae7530f266ffaa589b7ff506","/opportunities/mastercard-foundation-scholars-cmu-africa-open":"ef00044cb875f070778985913f7a8dc316a15853db5f4e957690ae00f99df1a4","/opportunities/mastercard-foundation-scholars-alu-open":"93cc95756b4eb9884c83501fbf37da560cff607f4341a773993c1af30bca5f07","/my-thoughts/electric-vehicles-biofuels-africa":"18b534d942d0ab26cba20d7ce28852f1d9b8708e64beb2b8316e3c195142f276"}
        for route,digest in pinned.items():
            self.assertEqual(expected[route]["sha256"],digest)
        self.assertIn("nairobi-basigo-electric-bus-20261206-ev-v1.jpg",expected["/my-thoughts/electric-vehicles-biofuels-africa"]["url"])

    def test_north_america_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        self.assertEqual(expected["/opportunities/sfu-international-undergraduate-scholars-entrance-2027"]["sha256"],"4923957314c5106a44281ba12f00738d99ba1e7bb731495bb934928bfc801749")
        self.assertEqual(expected["/opportunities/notre-dame-master-global-affairs-funding-2027"]["sha256"],"90480fcdc907b5a74624b8d0cb917ffa60bee5274048997905047497ffca66a6")

    def test_berkeley_photo_assignment(self):
        expected=audit.photo_assignments(ROOT)
        self.assertEqual(expected["/opportunities/cega-african-research-fellowship-2027-2028"]["sha256"],"ef73443d55d74306c53b6f924ec8344fae393863067cccca9799a99c59781e61")

    def test_8_december_contextual_photos_and_responsive_public_acceptance(self):
        expected=audit.photo_assignments(ROOT)
        pinned={
            "/opportunities/pulitzer-africa-reporting":("tanzania-photographers-at-work-2016","dd589ff840dd0cfb87dd161eb2e39aa52e0006fd104951a3a4da0b5c0a7c2ba7","274159c29e5e1ccce49b53ea42e0923af6be6bd83f2df42f52a47c6cacee6803","editorial-photos-journalism-innovation"),
            "/opportunities/young-africa-innovates-nigeria-cohort-2-2026":("bida-poly-building-tech-lab-2021","95c506ca440031988de22cafd64912c320d08ec1585c2530807efd5778d64775","56f1a1e8b1f8eaf174c232e72d5f81e547b7e07fe4f6c4c3ceb03caa9227d25a","editorial-photos-journalism-innovation"),
            "/opportunities/malawi-drsh-flexible-seed-grants":("malawi-local-sorghum-variety-2010","b08ad1686993d50bc210aa869942c74a8f18f998bf94963233e26b91b709fcca","37dc3a8eeefe8dfa20fe1e3669a953d72a8fd29a305affc3f35132ee82102edb","editorial-photos-malawi-sorghum"),
            "/opportunities/undp-ieee-genai-for-good-cities-2026":("nairobi-kicc-skyline-december-2025","3b508dc36de81fce4271d23b5729e229e34c575fd14731a391fce836e92e2d61","59592964e25888e9eb4d9d4bb16e06fa7d2cc41f0e09784482f48b30f971a27d","editorial-photos-nairobi-city-context"),
            "/opportunities/cyprusaid-university-limassol-scholarships-2026-2027":("limassol-skyline-2024","ada6e32f464f4ae54b2c36a7307647227fa9e38df48682a7d30ad43d831d581a","8d1531f2eb9e29954195dca7e3ff6259e07d7702535ae603b3b7dd1229876bdd","editorial-photos-limassol"),
            "/opportunities/front-line-protection":("drissa-traore-human-rights-conference-2021","e37a4a4f59057838515729a5c729476c6a92664a8a59be749dca80a256a59c9f","5f1fb62b1964179d2d1d46cd1d85562b32e913708879c428e09248ec2f087459","editorial-photos-frontline"),
            "/opportunities/prince-claus-relief":("saspol-caves-ladakh-2021","c47047dd20160918c524fe03f6031901f6ec758a8d39bf1f9a445d1eebce3b29","62525ee15f21126169405143026fe116e74d06baa64e76362ff11ecaecf5047e","editorial-photos-saspol"),
            "/opportunities/unaoc-generation-dialogue-young-peacebuilders-2027":("usip-youth-peacebuilders-dialogue-2016","c7f5b2d6e5d548c7422405202e77b2451a701f84b28570d45141f8b73bfa7ab4","51dfe52af17d9b43a8b90c4572ea2f11c60803c8257c713a569ebda4e56d477b","editorial-photos-usip-youth")
        }
        for route,(photo_id,full_hash,small_hash,directory) in pinned.items():
            entry=expected[route]
            self.assertIn(photo_id+"-",entry["url"])
            self.assertEqual(entry["sha256"],full_hash)
            self.assertEqual(entry["small_sha256"],small_hash)
            self.assertIn(directory+"/",entry["url"])
            self.assertIn(photo_id+"-",entry["small_url"])
            full=ROOT/"assets/images"/directory/entry["url"].rsplit("/",1)[-1]
            small=ROOT/"assets/images"/directory/entry["small_url"].rsplit("/",1)[-1]
            full_bytes=full.read_bytes();small_bytes=small.read_bytes()
            self.assertEqual(hashlib.sha256(full_bytes).hexdigest(),full_hash)
            self.assertEqual(hashlib.sha256(small_bytes).hexdigest(),small_hash)
            self.assertEqual(audit.jpeg_dimensions(full_bytes),(1200,630))
            self.assertEqual(audit.jpeg_dimensions(small_bytes),(640,336))
            row={"path":route,"header":{"src":entry["url"],"srcset":entry["small_url"]+" 640w, "+entry["url"]+" 1200w"},
                 "photo_kind":"verified_photo","image_sha256":full_hash,"image_dimensions":(1200,630)}
            with patch.object(audit,"get",return_value=(200,small_bytes,"image/jpeg")):
                self.assertEqual(audit.photo_assignment_failures(row,entry),[])
            bad=dict(row,header={"src":entry["url"],"srcset":entry["url"]+" 1200w"})
            self.assertTrue(any("Responsive source set" in x for x in audit.photo_assignment_failures(bad,entry)))
            with patch.object(audit,"get",return_value=(200,small_bytes+b"tamper","image/jpeg")):
                self.assertTrue(any("mobile photo bytes" in x for x in audit.photo_assignment_failures(row,entry)))

    def test_asia_egypt_photo_assignments(self):
        expected=audit.photo_assignments(ROOT)
        self.assertEqual(expected["/opportunities/ait-scholarships-january-2027"]["sha256"],"b2225e84638e0d3fecd47a3955e7d2f99f83de05bba8c1813f83cfc0dd62d718")
        self.assertEqual(expected["/opportunities/ejust-ticad9-african-scholarships-fall-2027"]["sha256"],"05c45ed64aa3bff6a9f8fc4dd53cb04b49f799c5f91137a898b9cf655a802701")
    def test_maritime_photo_assignments(self):
        expected=audit.photo_assignments(ROOT)
        self.assertEqual(expected["/opportunities/nimasa-blue-economy-accelerator-hackathon-2026"]["sha256"],"2068d692c7005694786ec99218650ded7a701f5f03197636043b92f61ebf3ff6")
        self.assertEqual(expected["/opportunities/ecowyert-south-africa-regional-trade-training"]["sha256"],"059f5e7ca9e6be1c33a780bf559c4e20443265a801cc1d2d114953896e5a5613")
        self.assertFalse(any("ait-pathum-thani-campus" in p["url"] for p in expected.values()))
    def test_coverage_does_not_certify_unclassified_or_failed_images(self):
        verified={"path":"/opportunities/verified","photo_kind":"verified_photo","failures":[]}
        custom={"path":"/my-thoughts/custom","photo_kind":"custom_unclassified","failures":[]}
        missing={"path":"/opportunities/missing","photo_kind":"photo_review_required","failures":[]}
        self.assertTrue(audit.photographic_coverage([verified])["photographic_coverage_complete"])
        self.assertFalse(audit.photographic_coverage([])["photographic_coverage_complete"])
        report=audit.photographic_coverage([verified,custom,missing])
        self.assertFalse(report["photographic_coverage_complete"])
        self.assertEqual(report["custom_images_requiring_classification"],[custom["path"]])
        self.assertEqual(report["photographs_still_required"],[missing["path"]])
        self.assertFalse(audit.photographic_coverage([dict(verified,failures=["wrong digest"])])["photographic_coverage_complete"])
    def test_intro_requires_the_actual_profile_selection(self):
        publisher=(ROOT/"bin/publish-inaugural-article.php").read_text()
        asset="assets/images/journey/speaking.webp"
        self.assertTrue(audit.intro_photo_selected(ROOT,publisher,asset))
        self.assertFalse(audit.intro_photo_selected(ROOT,publisher,"assets/images/journey/conversation.webp"))
        self.assertFalse(audit.intro_photo_selected(ROOT,publisher.replace("professional_intro_fields","unused_fields"),asset))
        self.assertFalse(audit.intro_photo_selected(ROOT,publisher.replace("professional_profile.php","other.php"),asset))
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            (root/"app").mkdir()
            self.assertFalse(audit.intro_photo_selected(root,publisher,asset))
            source=(ROOT/"app/professional_profile.php").read_text().replace("speaking.webp","other.webp")
            (root/"app/professional_profile.php").write_text(source+"\n// speaking.webp\n")
            self.assertFalse(audit.intro_photo_selected(root,publisher,asset))

    def test_retained_owner_photo_requires_exact_reviewed_asset(self):
        expected=audit.retained_owner_photos(ROOT)
        self.assertEqual(set(expected),{"/my-thoughts/impact-driven-inspiration","/my-thoughts/from-impact-evidence-to-economic-demand"})
        for route,photo in expected.items():
            row={"path":route,"header":{"src":audit.BASE+photo["asset"]},"photo_kind":"custom_unclassified","image_http":200,"image_mime":"image/webp","image_sha256":photo["sha256"],"failures":[]}
            accepted=dict(row,failures=[])
            audit.classify_owner_photo(accepted,photo)
            self.assertEqual(accepted["photo_kind"],"verified_owner_photo")
            self.assertTrue(audit.photographic_coverage([accepted])["photographic_coverage_complete"])
            wrong=dict(row,image_sha256="0"*64,failures=[])
            audit.classify_owner_photo(wrong,photo)
            self.assertEqual(wrong["photo_kind"],"custom_unclassified")
            self.assertTrue(wrong["failures"])
            substitute=dict(row,header={"src":audit.BASE+"/assets/images/journey/other.webp"},failures=[])
            audit.classify_owner_photo(substitute,photo)
            self.assertEqual(substitute["photo_kind"],"custom_unclassified")
            self.assertFalse(audit.photographic_coverage([substitute])["photographic_coverage_complete"])
    def test_immutable_photo_acceptance(self):
        small_raw=bytes([0xFF,0xD8,0xFF,0xC0,0x00,0x11,0x08,0x01,0x50,0x02,0x80,
                          0x03,0x01,0x11,0x00,0x02,0x11,0x00,0x03,0x11,0x00,0xFF,0xD9])
        expected={"url":"https://www.waithakandegwa.com/assets/images/editorial-photos-supplement/a.jpg","sha256":"a"*64,
                  "small_url":"https://www.waithakandegwa.com/assets/images/editorial-photos-supplement/a-small.jpg",
                  "small_sha256":hashlib.sha256(small_raw).hexdigest()}
        row={"path":"/opportunities/a-b","header":{"src":expected["url"],"srcset":expected["small_url"]+" 640w, "+expected["url"]+" 1200w"},
             "photo_kind":"verified_photo","image_sha256":"a"*64,"image_dimensions":(1200,630)}
        with patch.object(audit,"get",return_value=(200,small_raw,"image/jpeg")):
            self.assertFalse(audit.photo_assignment_failures(row,expected))
            self.assertTrue(audit.photo_assignment_failures(dict(row,image_sha256="b"*64),expected))
            self.assertTrue(audit.photo_assignment_failures(dict(row,photo_kind="custom_unclassified"),expected))
            self.assertTrue(audit.photo_assignment_failures(dict(row,header={"src":"https://www.waithakandegwa.com/incorrect.jpg"}),expected))
            self.assertTrue(audit.photo_assignment_failures(dict(row,header={"src":expected["url"],"srcset":expected["url"]+" 1200w"}),expected))
        with patch.object(audit,"get",return_value=(200,small_raw+b"tamper","image/jpeg")):
            self.assertTrue(any("mobile photo bytes" in x for x in audit.photo_assignment_failures(row,expected)))
    def test_preserved_alias_and_duplicates(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);manifest=root/"app/content/europe-scholarship-publication-20261205.json";manifest.parent.mkdir(parents=True)
            manifest.write_text(json.dumps({"release":"europe-scholarship-publication-20261205","entries":[ENTRY]}))
            canonical="/opportunities/"+ENTRY["slug"];alias="/opportunities/"+ENTRY["aliases"][1]
            e,findings=audit.scholarship_inventory(root,{alias});self.assertEqual(set(e),{alias});self.assertFalse(findings)
            e,findings=audit.scholarship_inventory(root,{alias,canonical});self.assertEqual(set(e),{canonical});self.assertTrue(findings)
            e,findings=audit.scholarship_inventory(root,set());self.assertEqual(set(e),{canonical});self.assertFalse(findings)
if __name__=="__main__":unittest.main(verbosity=2)
