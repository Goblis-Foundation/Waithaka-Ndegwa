#!/usr/bin/env python3
import importlib.util, unittest
from unittest.mock import patch
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("audit",ROOT/"deploy/aws/audit_public_brand_navigation.py")
a=importlib.util.module_from_spec(spec);spec.loader.exec_module(a)
def fixture(body):
    img="https://www.waithakandegwa.com/assets/images/social-default.png?v=aaa361a6fc5719ed"
    return a.Document('<html><head><title>Opportunities</title><link rel="canonical" href="https://www.waithakandegwa.com/opportunities"><meta property="og:site_name" content="Waithaka Ndegwa"><meta property="og:image" content="'+img+'"><meta name="twitter:image" content="'+img+'"></head><body><main><h1>Opportunities</h1>'+body+'</main></body></html>')
class AuditTests(unittest.TestCase):
    def test_reader_publication_checks_only_same_page_public_calendar(self):
        path="/opportunities/sample-call"
        doc=fixture('<button data-reader-save="'+path+'"></button><details data-reader-list hidden></details>'
                    '<a href="/contact?type=correction&amp;from=%2Fopportunities%2Fsample-call#contact-message">Correct</a>'
                    '<a href="/opportunities/sample-call?download=deadline">Date</a>'
                    '<a href="https://example.org/secret">External</a>')
        row={"path":path,"reader":a.reader_observation(path,doc),"findings":[]}
        ics=b"BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270101\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        with patch.object(a,"get",return_value=(200,ics,"text/calendar",None)) as read:
            result=a.check_reader_publication([row])
            read.assert_called_once_with(path+"?download=deadline",limit=32000)
            self.assertTrue(result["calendar_sample"]["valid"])
            self.assertEqual(row["findings"],[])
            self.assertEqual(result["corrections"],1)
        with patch.object(a,"get",return_value=(200,b"incomplete","text/html",None)):
            self.assertFalse(a.check_reader_publication([row])["calendar_sample"]["valid"])
            self.assertTrue(row["findings"])

    def test_booking_observations_do_not_expand_the_crawl(self):
        with patch.object(a, "get") as read:
            self.assertEqual(a.booking_alias_observations("predeployment_baseline"), [])
            self.assertEqual(a.booking_alias_observations("manual"), [])
            with patch.dict(a.os.environ, {"PUBLIC_AUDIT_BOOKING_ALIASES": "0"}):
                self.assertEqual(a.booking_alias_observations("production"), [])
            read.assert_not_called()
        self.assertEqual(len(a.BOOKING_ALIASES), 4)
        for path in a.BOOKING_ALIASES:
            self.assertIsNone(a.public_route(path))
            self.assertIsNone(a.public_route(path + "?date=2000-01-01"))
        self.assertIsNone(a.public_route("/book/manage/PRIVATE"))

    def test_booking_setup_is_distinct_from_web_and_calendar_failures(self):
        def page(path, title, message=""):
            body = ('<link rel="canonical" href="' + a.BASE + path + '">'
                    '<main><h1>' + title + '</h1><p>' + message + '</p>'
                    '<input name="host" value="PRIVATE"><a href="/book/manage/PRIVATE">Private</a></main>')
            return 200, body.encode(), "text/html", ""
        paths = list(a.BOOKING_ALIASES)
        responses = [
            page(paths[0], "Organisation booking unavailable"),
            page(paths[1], "Book a meeting · Goblis Foundation", "Availability temporarily closed"),
            page(paths[2], "Book a meeting · Goblis Group", "Scheduling is temporarily unavailable."),
            page(paths[3], "Book a meeting · Labl Group"),
        ]
        with patch.dict(a.os.environ, {"PUBLIC_AUDIT_BOOKING_ALIASES": "1"}), patch.object(a, "get", side_effect=responses) as read:
            rows = a.booking_alias_observations("production")
            self.assertEqual([c.args for c in read.call_args_list], [(p + "?date=2000-01-01",) for p in paths])
            self.assertEqual([r["state"] for r in rows], ["setup_required", "linked_paused", "linked_unavailable", "linked"])
            self.assertTrue(all(set(r) == {"path", "http", "state"} for r in rows))
            self.assertNotIn("PRIVATE", str(rows))
        errors = [
            (302, b"", "text/html", "/book/manage/PRIVATE"),
            TimeoutError("PRIVATE"),
            page(paths[2], "Book a meeting · Labl Group"),
            page(paths[0], "Book a meeting · Labl Group"),
        ]
        with patch.dict(a.os.environ, {"PUBLIC_AUDIT_BOOKING_ALIASES": "1"}), patch.object(a, "get", side_effect=errors):
            rows = a.booking_alias_observations("production")
            self.assertEqual([r["state"] for r in rows], ["page_error", "page_error", "unexpected_page", "unexpected_page"])
            self.assertEqual([r["http"] for r in rows], [302, None, 200, 200])
            self.assertNotIn("PRIVATE", str(rows))

    def test_safe_public_scope(self):
        for path in ("/portal/login","/portal/projects","/write/login","/client/order/secret","/payments/status","/newsletter/unsubscribe?token=private","/contact?token=secret","/opportunities?search=secret","/opportunities?page=100","https://example.org/opportunities","/opportunities/country/../delete","/opportunities/apply","/opportunities?status=all&status=closed"):
            self.assertIsNone(a.public_route(path),path)
        self.assertEqual(a.public_route("/opportunities?status=all&browse=all&page=2"),"/opportunities?browse=all&page=2&status=all")
        self.assertEqual(a.public_route("/opportunities/country/malawi"),"/opportunities/country/malawi")
        self.assertIsNone(a.image_route("https://other.test/assets/images/a.jpg"))
        self.assertIsNone(a.image_route("/assets/images/../private.png"))
    def test_bad_banner_and_links(self):
        p=fixture('<header class="desk-hero"><a href="/about" target="_blank"><img class="editorial-directory-art" src="/assets/images/kenya-campus.jpg" alt="Strathmore"></a><p>People · Ideas · Impact</p></header>')
        failures=a.document_findings("/opportunities",p)
        self.assertTrue(any("Internal link unexpectedly opens another context" in x for x in failures))
        self.assertTrue(any("Retired slogan" in x for x in failures))
        self.assertTrue(any("Unnecessary decorative directory" in x for x in failures))
    def test_external_link_policy(self):
        alias=a.local_url("https://www.waithakandegwa.co.ke/opportunities")
        self.assertIsNotNone(alias)
        self.assertEqual(alias.netloc,a.ROOT.netloc)
        bad=fixture('<a href="/about" target="_blank">Internal</a><a href="https://funding.example.org/apply">External</a>')
        findings=a.document_findings("/opportunities",bad)
        self.assertTrue(any("Internal link unexpectedly opens another context" in x for x in findings))
        self.assertTrue(any("External link does not open in a new tab" in x for x in findings))
        self.assertTrue(any("lacks noopener/noreferrer" in x for x in findings))
        good=fixture('<a href="/about">Internal</a><a href="https://www.waithakandegwa.co.ke/contact">Approved site alias</a><a href="https://funding.example.org/apply" target="_blank" rel="noopener noreferrer">External</a>')
        self.assertFalse(any("link" in x.lower() or "target" in x.lower() for x in a.document_findings("/opportunities",good)))
        missing_noreferrer=fixture('<a href="https://funding.example.org/apply" target="_blank" rel="noopener">External</a>')
        self.assertTrue(any("lacks noopener/noreferrer" in x for x in a.document_findings("/opportunities",missing_noreferrer)))
        unsafe_opener=fixture('<a href="https://funding.example.org/apply" target="_blank" rel="noopener noreferrer opener">External</a>')
        self.assertTrue(any("unsafe opener relationship" in x for x in a.document_findings("/opportunities",unsafe_opener)))
    def test_compact_directory_and_retired_figure(self):
        p=fixture('<header class="desk-hero opportunity-directory-hero"><h2>Find your next opportunity.</h2><p>Browse and search.</p></header><a href="/about" rel="noopener">Read</a><article><img src="/assets/images/relevant-listing.jpg" alt="Relevant individual opportunity"></article><script>const s="People · Ideas · Impact";</script>')
        for route in ("/opportunities","/opportunities?browse=all","/opportunities/country/kenya","/opportunities/country/malawi"):
            self.assertEqual(a.document_findings(route,p),[])
        self.assertEqual(p.links,["/about"])
        for body in ('<figure data-directory-banner></figure>','<header class="desk-hero"><img alt="Decoration" src="/assets/images/approved.png"></header>','<p>Practical learning in Kenya, Kisumu, 2013. A contextual photograph; no programme, provider or award affiliation is implied.</p>'):
            self.assertTrue(a.document_findings("/opportunities",fixture(body)),body)
        p.meta["og:image"]=p.meta["twitter:image"]="https://www.waithakandegwa.com/assets/images/editorial-photos/climate-learning-20261205-photo-v1.jpg"
        self.assertTrue(any("Directory social preview" in x for x in a.document_findings("/opportunities",p)))
    def test_retired_goal_history_does_not_remove_unrelated_opportunities(self):
        p=fixture('<p>The ambition is 30 successful startups by June 2030.</p>')
        self.assertIn("Retired personal Goal 2030 venture commitment",a.document_findings("/my-thoughts/old-commitment",p))
        p=fixture('<p>An incubator is inviting 30 startups to apply.</p>')
        self.assertFalse(any("Retired personal Goal" in s for s in a.document_findings("/opportunities/scholarship",p)))
        self.assertTrue(a.RETIRED_GOAL.search("Goblis Group’s source-approved report for November records 4 successful startups."))
        self.assertFalse(a.RETIRED_GOAL.search("Goblis Group operates businesses in Kenya."))
    def test_retired_brand_and_link(self):
        p=fixture('<a href="/media-centre">Old media link</a><p>My enterprises &amp; progress toward 30</p><p>Practical ideas. Honest learning. Lasting value.</p>')
        findings=a.document_findings("/explore",p)
        self.assertTrue(any("Retired public link" in x for x in findings))
        self.assertIn("Retired personal Goal 2030 venture commitment",findings)
        self.assertIn("Retired slogan in public presentation",findings)
        current=fixture('<a href="/contact">Contact</a><a href="/enterprises">My Enterprise Journey profiles</a><a href="https://other.example.org/media-centre" target="_blank" rel="noopener noreferrer">Source</a>')
        self.assertEqual(a.document_findings("/explore",current),[])
        legacy=fixture('<a href="/writing">Archive</a><a href="/writing/example">Article</a><a href="https://other.example.org/writing" target="_blank" rel="noopener noreferrer">External</a>')
        self.assertEqual(sum("Retired public writing link" in f for f in a.document_findings("/explore",legacy)),2)
    def test_retired_routes_in_public_machine_readable_metadata(self):
        raw=b'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://www.waithakandegwa.com/writing/example</loc></url><url><loc>https://www.waithakandegwa.com/my-thoughts/example</loc></url><url><loc>https://www.waithakandegwa.co.ke/media-centre</loc></url><url><loc>https://www.waithakandegwa.com/write/projects</loc></url><url><loc>https://other.example.org/writing/example</loc></url></urlset>'
        routes,old=a.sitemap_inventory(raw)
        self.assertEqual(routes,{"/my-thoughts/example"})
        self.assertEqual(old,["/media-centre","/writing/example"])
        feed=b'<rss><channel><title>Waithaka Ndegwa</title><item><link>https://www.waithakandegwa.com/writing/example</link><guid>https://www.waithakandegwa.com/writing/example</guid><guid isPermaLink="false">/media-centre</guid><description>Practical ideas. Honest learning. Lasting value.</description></item><item><link>https://other.example.org/writing/example</link><description>An incubator invites 30 startups to apply.</description></item></channel></rss>'
        self.assertEqual(a.feed_findings(feed),["Retired slogan in public feed","Retired public route in feed: /writing/example"])
        good=b'<rss><channel><item><link>https://www.waithakandegwa.com/my-thoughts/example</link><description>Current research.</description></item></channel></rss>'
        self.assertEqual(a.feed_findings(good),[])
        p=fixture('<p>Current public text.</p>')
        p.canonical="https://www.waithakandegwa.com/writing/example"
        p.meta["og:url"]="https://www.waithakandegwa.co.ke/media-centre"
        p.meta["twitter:title"]="Practical ideas. Honest learning. Lasting value."
        findings=a.document_findings("/my-thoughts/example",p)
        self.assertIn("Retired public route in canonical: /writing/example",findings)
        self.assertIn("Retired public route in og:url: /media-centre",findings)
        self.assertIn("Retired slogan in public presentation",findings)
        self.assertEqual(a.retired_public_route("http://www.waithakandegwa.com/writing/example"),"/writing/example")
        self.assertIsNone(a.local_url("http://www.waithakandegwa.com/writing/example"))
        self.assertIsNone(a.retired_public_route("/writing?token=private"))
        self.assertIsNone(a.retired_public_route("/write/media-centre"))
        self.assertIsNone(a.retired_public_route("https://other.example.org/writing/example"))
    def test_retired_download_contract(self):
        path="/resources/first-customer-checklist/download"
        self.assertIsNone(a.public_route(path))
        self.assertEqual(a.retired_public_route(path),path)
        with patch.object(a,"get",return_value=(410,b"Retired","text/plain; charset=utf-8","")):
            self.assertEqual(a.inspect(path)["findings"],[])
        for response in [(404,b"","text/html",""),(200,b"Worksheet","text/plain",""),(200,b"<html>Old content</html>","text/html","")]:
            with patch.object(a,"get",return_value=response):self.assertTrue(a.inspect(path)["findings"])
    def test_missing_image_and_logo(self):
        p=fixture('<figure data-article-banner><img src="/assets/images/logo.png"></figure>')
        f=a.document_findings("/my-thoughts/example",p)
        self.assertTrue(any("Legacy logo" in x for x in f));self.assertTrue(any("logo-only" in x for x in f));self.assertTrue(any("missing alt" in x for x in f))
if __name__=="__main__":unittest.main(verbosity=2)
