# Intelligent article production — 12 December 2026

## Owner direction and editorial policy

Keep Waithaka Ndegwa as the central workspace. OpenAI leads drafting and implementation; Anthropic Claude independently audits. Google Gemini, Microsoft Foundry and AWS Bedrock assist where enabled. The author supplies the idea, lived experience, evidence and judgment. AI cannot invent the author's experiences, achievements, quotes, statistics, sources or photo evidence.

Google explicitly rejects a preferred SEO word count. These are flexible house editorial targets, not search-engine ranking factors or publication quotas:

| Format | Target |
| --- | --- |
| Short commentary or field observation | 400–700 words |
| Personal experience or opinion | 800–1,200 words |
| Standard analytical article | 1,200–2,000 words |
| Research or enterprise case study | 2,000–3,500 words |
| Major investigation or reference article | 3,500+ words; draft section by section where useful |

Use a descriptive headline, short standfirst, meaningful opening, context/evidence, coherent sections, original interpretation, counterpoints and limits, implications, and a purposeful conclusion. A narrative may use a different structure if that better serves the subject. H2/H3 structure, concise paragraphs, relevant internal links, credible primary sources, accurate publication/update dates and the existing byline support readable long-form writing. Do not pad copy, force a photo count, generate thin duplicate content or claim research not undertaken.

## Implemented workflow

1. Capture a typed idea in Studio or record/upload speech, review the transcript, then choose Develop article with AI. Both create/open the existing private Writer article, not a parallel article library. A recording already linked to a draft reopens that draft rather than creating a duplicate.
2. The owner-only article studio selects an existing owned ordinary article and exact working revision. Only deliberately selected text is submitted to a selected AI. OpenAI returns a structured headline, standfirst, body and private verification notes. The five editorial profiles control flexible draft targets and bounded output tokens. No provider automatically receives private notes, audio, photos or attached records.
3. Claude is the independent audit provider. Gemini, Foundry, Bedrock, OpenAI and Claude can provide supplementary reviews or research questions. Every article AI route, including OpenAI drafting, requires the same explicit executive provider allowlist and validated configuration, in addition to selected-text consent. Provider readiness labels are configuration observations, not live access claims. Source is limited to 12,000 characters and 24 KB, without silent truncation. Use the separate existing Google Workspace grounded research tool for actual search-assisted research and bring checked evidence back. A planning suggestion is not a source verification. No automatic provider fallback or claim of real authenticated inference.
4. Edit a complete returned draft before explicitly saving it to the original Writer. The entire prior working title, standfirst and HTML body, existing private source notes, selected text and verification notes remain in private source notes. If retention would exceed the existing source-note limit, fail closed. Stale revisions cannot overwrite newer work. Public and scheduled snapshots remain unchanged until the normal publish action. Opportunities and sponsored features retain their own publishing desk safeguards.
5. Keep the existing approved relevant featured photograph. Place up to six additional photos per batch, with an explicit section destination, accurate alt text and optional caption. No private photo is implicitly imported. Each selected JPEG/PNG/WebP must be <=8 MiB and <=20 MP; batch <=24 MiB. Prepare all selected photos before public storage. Re-encode new photos to WebP, max 1,600 px longest side, preserving aspect ratio and correcting recognised JPEG orientation; strip embedded metadata. Keep the original files separately. The existing public media library retains each optimised copy with a fingerprint. Insert a standard figure/img/figcaption after the chosen text, with real dimensions and lazy loading. Previous text, images and featured banner remain. On partial storage or draft conflict, retain created library assets and report their IDs; review the saved draft before retrying. Public-media permission explicitly covers immediate public file URLs even before article publication. Actual device, upload-limit, image-orientation and public storage acceptance remain required.
6. The normal Writer publish action remains available; Publish & prepare socials publishes or schedules the selected article and opens the existing source-linked publishing package. The social preparation uses saved public/scheduled source fields, not later private draft text. Review channel-specific copy, media, rights, exact destination and current publishing permissions, then use existing approval and scheduling/direct-delivery workflow. Respect the personal Facebook pause, platform-specific assisted delivery and actual provider receipts. No social job is silently sent, no unapproved channel is enabled and a publication redirect does not prove social distribution.

## Article inference attempt safety

Every request form carries a two-hour HMAC-bound owner, article and working-revision token. Before external inference, the server validates consent, selected text, provider/task compatibility, token identity and configured provider authority, then reserves the unique attempt under a database lock. A replay does not make another provider request or consume another request allowance. The encrypted owner-scoped history retains up to 100 attempts, never evicting a still-valid token. The article shows its ten latest attempt receipts: attempting, completed suggestion or unconfirmed. Receipts store only request metadata, not prompts, credentials or provider output. No automatic retry or fallback; an unconfirmed or interrupted request may still have incurred provider usage. A new explicit submission is a distinct request. Existing per-hour/day limits remain. No claim of actual provider billing or live access is inferred from a receipt.

## Acceptance and limitations

New tests cover the shared provider enablement gate, task/provider separation, source byte limits, editorial profiles, strict structured results, incomplete/malformed responses, selected-source permissions, owner isolation, stale revision conflicts, original source retention, section placement, safe escaped captions, actual dimensions and local image optimisation. The existing article, media library, voice, publishing, consent and founder/desk routes remain authoritative. The historical register preserves all previous 56 work areas and adds this 57th area under #393.

Exact-head CI and production deployment are separate. Real OpenAI/Claude/Gemini/etc. credentials, budgets, web-grounded evidence, audio transcription, public media upload and preview, platform grants, social queue and delivery receipts, original photo rights, mobile performance and Search Console evidence require independent actual account/owner acceptance. The candidate does not establish that any new article, image, post, newsletter or mailbox action has occurred. No new subscriptions or paid infrastructure are created.

## Research sources
- https://developers.google.com/search/docs/fundamentals/creating-helpful-content
- https://developers.google.com/search/docs/fundamentals/using-gen-ai-content/
- https://developers.google.com/search/docs/fundamentals/ai-optimization-guide
- https://developers.google.com/search/docs/appearance/structured-data/article
- https://developers.google.com/search/docs/appearance/google-images
- https://www.nngroup.com/articles/be-succinct-writing-for-the-web/
- https://platform.claude.com/docs/en/api/versioning?version=2026-10-21
