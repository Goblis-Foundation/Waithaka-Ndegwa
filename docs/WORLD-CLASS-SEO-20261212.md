# World-class search discovery programme — 12 December 2026

## Objective and scope
Waithaka Ndegwa is an independent, Kenya-rooted, globally relevant English-language publication. Preserve the approved identity, all canonical editorial and individual-opportunity records, public readers' navigation, historical evidence, and private Writer boundaries. Improve useful discovery across Google, Bing and supported AI search experiences without buying links, generating fake local authority, keyword stuffing, mass publishing thin AI text or creating unreviewed translated/country duplicates.

The public search sample returned the homepage, About, My Thoughts, professional information, and other collections. Direct web retrieval of the homepage, robots.txt and sitemap.xml was unavailable in the audit environment; no independent live response headers, index coverage, rankings, analytics totals or field performance are inferred from search snippets. The repository and isolated test suite are the implementation evidence.

## Implemented candidate
- Canonicalize the public opportunity landing, complete unfiltered browse and substantive country pagination separately. Ad hoc search, category, eligibility and status facets remain useful for readers but receive noindex,follow and clean canonical directory links. Keep actual pagination and existing detail URLs intact. Low-quality country pages retain their existing noindex gate. Archived desk detail pages remain directly accessible with history but receive noindex.
- Assemble the main sitemap from the existing ordinary articles, public resources, journeys, editorial collections, eligible public publishing records and approved opportunity country directories. Retain the separate publishing sitemap. Deduplicate by exact local canonical URL; exclude filters, external hosts, unsafe/private destinations and invalid/future timestamps. Use the meaningful approved editorial correction/update timestamp or original publication date for ordinary articles, not the database row updated_at. The ordinary sitemap query reads only public slug/date data and retains the existing 5,000-article bound; a sitemap index or chunked archives are needed before that bound becomes material.
- Keep one page identity and one breadcrumb trail. Preserve ProfilePage and CollectionPage as the specific page type, with the canonical page ID; connect article and author/publisher identifiers consistently. Country list schema describes the visible current page rather than all unshown listings. No public rich-result markup on private, noindex or error pages. Preserve genuine photos, approved social-preview metadata, original attribution and image descriptions.
- The private SEO publishing checks compare the effective public titles and descriptions, flag duplicates on both sampled pages, flag missing original summaries, and assess approved photo/alternative text readiness. Opportunity and sponsored fields come from public snapshots, never unpublished desk drafts. Checks are bounded to 200 pages; they are review prompts, not algorithmic penalties.
- Add owner dashboard access to SEO and retain a separate work area mapped to issue #288. All 55 earlier work areas and 47 existing mappings remain intact; proposed inventory is 56 areas, 48 mapped, 8 unlinked, 15 streams.

## Editorial operating standard
Prioritize original experience, Kenya and Africa's economic/enterprise systems, evidence-led social entrepreneurship, agribusiness/value chains, infrastructure, innovation, and individual opportunities. Each article should have a distinct reader question, clear title and summary, meaningful headings, accurate dates, source citations and analysis, approved contextually relevant photos, author identity, and relevant links to related articles/resources. Keep facts, opinions, sponsor disclosure and update notes distinct. For opportunities, verify exact individual eligibility, official application URL, opening/closing or rolling dates, geographic scope and closed/archived lifecycle. Improve existing material before creating overlapping pages. Real partnerships, original reporting and relevant external references are preferred to link schemes.

## Measurement and release acceptance
- CI: isolated HTTP tests for primary sitemap and publication dates, canonical filters and browse pagination, single structured breadcrumb, profile/article identity and public schema suppression; offline tests for duplicate metadata, safe URL/dates and no-drop inventory. Exact-head CI and protected production deployment required.
- Post-release: fetch both actual sitemaps and robots.txt from the production canonical domain; verify HTTP status, content type, canonical, noindex and robots policy on representative public, archived, paginated, facet, legacy redirect and protected pages. Validate Article/ProfilePage/BreadcrumbList and supported types in Google's Rich Results Test and schema validator; inspect actual rendered output.
- Verify the intended Search Console and Bing Webmaster Tools properties, sitemap processing, URL Inspection and any retained IndexNow provider receipts. Existing Search Console review supports 28/90-day equal-length finalized periods and separately consented schedules; existing IndexNow delivery queue retains actual status. Submission or HTTP success does not establish indexing. No credentials, grants, submission or real provider acceptance occurred in this candidate.
- Measure search impressions, clicks, CTR, position, indexed canonical pages and search query/country/device coverage using real returned data. Missing rows are unknown, not zero. Compare comparable periods and content cohorts; identify investigation priorities, not invented causes. Monitor Bing search and AI citations when actual reporting is available.
- Core Web Vitals targets (75th percentile of real page loads, mobile and desktop separately): LCP <= 2.5 s, INP <= 200 ms, CLS <= 0.1. Use field data when available; separate lab Lighthouse and browser regression results from field evidence. Preserve image dimensions, responsive variants, high-priority hero imagery and consent/privacy protections. Physical-device and accessibility acceptance remain issue #76.
- Review content freshness and search performance weekly or monthly according to the existing approved schedule; do not auto-edit or fabricate search results. Obtain genuine reviewed content, source evidence and quality links, not guarantees of top ranking.

## References
- https://developers.google.com/search/docs/appearance/structured-data/profile-page
- https://developers.google.com/search/docs/appearance/structured-data/article
- https://developers.google.com/search/docs/appearance/structured-data/breadcrumb
- https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap
- https://developers.google.com/search/docs/specialty/ecommerce/pagination-and-incremental-page-loading
- https://developers.google.com/crawling/docs/faceted-navigation
- https://developers.google.com/search/docs/appearance/page-experience
- https://web.dev/articles/vitals
- https://www.bing.com/webmasters/help/bing-webmaster-guidelines-30fba23a
- https://www.bing.com/webmasters/help/indexnow-0z209wby

No original article, project, opportunity, approved photo, historical record or institutional access policy was deleted. No new subscriptions, mailbox writes or third-party indexing submissions occurred. Live provider acceptance and measured gains remain distinct from source and CI readiness.
