# Independent native workspaces and business continuity — 11 December 2026

## Architecture requirement
Waithaka Ndegwa centralises access and orchestration. It must not control access to the independent original applications. Keep ChatGPT Projects in the existing native workspace under the same subscription; original accounts, project ownership, files, instructions, chats and available tools remain with ChatGPT. Never proxy browser sessions, scrape private project history, migrate projects without consent, or require this dashboard for native login. No new AI subscription or paid API usage is activated.

## Implemented in this candidate
- Private /write/continuity centre linked from the dashboard, native ChatGPT launchpad, sidebar and Commitment Centre. Direct native app and public status links open in a new tab; no proxy, health claim or redirect through this dashboard.
- Download static offline continuity HTML or portable browser bookmarks. Default export contains only known public native addresses and instructions. Opt-in active saved ChatGPT shortcut labels/addresses; optional one-context open-commitment snapshot (up to 500, fail closed rather than truncate). Original deadlines/timezones and local references preserved; no raw correspondence, document text, provider tokens, passwords, financial details or API calls. Private export requires explicit plaintext-device and bookmark-sync consent; no automatic persistence in browser storage/service worker, no sharing or external upload. Download has no-store, attachment and restrictive security headers. Offline HTML includes no scripts, remote resources, forms or dependency on the website. File works locally; native apps still require internet, provider availability and their own authentication.
- Recovery template for keeping stable item references, original deadlines, evidence and unresolved outcomes in existing native ChatGPT projects or protected local notes. The exported file is not an offline write database or automatic sync engine.
- Authenticated local recovery review: original optional native ChatGPT conversation address, organisation, stable reference, title, responsible person, original date/timezone, evidence. Strict native URL validation and owner-private encrypted staging. Preview matching titles in same context; explicit decision to retain evidence only, link an existing commitment without mutation, or create a distinct open commitment. Match check rerun under the existing follow-up lock; additional explicit distinct confirmation required when exact title match exists. Semantic matching is not exhaustive.
- Review bound to an expiring random revision; stable owner/ref identity and digest. Same reference/content returns original receipt, conflicting reuse rejected. New commitment and recovery receipt persisted in one database transaction; existing closed commitments never reopened by replay. Original source linked in Commitment Centre, with retained original date. All decisions are local only; no external write, provider request, AI call, correspondence, payment, publication or calendar replay.
- Isolated database/loopback HTTP tests cover public vs private export, escaping, organisation and owner isolation, archive exclusion, plaintext consent, exact reference replay, conflicting evidence, expired review, source links, explicit disposition, unchanged existing source, deadline retention and no correspondence.

## Continuity runbook
1. Before interruption: download public bookmark file to existing browser and a recent offline HTML kit if needed. Store private copies only in approved encrypted device storage. Check original provider sign-in separately. Native ChatGPT sidebar remains the complete original project list; local bookmarks include only registered addresses.
2. During interruption: use native providers directly. Continue existing projects; save selected responses and decisions in their source context. Keep stable recovery references, original deadlines and exact source evidence. Do not duplicate uncertain external operations.
3. On restoration: verify production revision, DB integrity, worker heartbeat, backup health and freshness of provider observations. Reconcile any uncertain calendar/booking/financial/publishing/mail outcomes before any further operation. Review recovery items and link existing obligations or retain distinct ones only.
4. For future verified sync adapters: maintain per-provider/account/resource cursor and source version; process complete paginated read before updating cursor. Google Calendar 410 and Microsoft Graph delta reset require full replacement of only the affected cached source collection, not deletion of original provider or local commitment records. Preserve old view as stale until complete refreshed view is verified. Use stable IDs, idempotent processing, transactional outbox, bounded retries/backoff and uncertain-outcome review. Separate incoming read sync from outbound writes; provider notification or HTTP acceptance is not proof of completion. Per-write institutional mailbox approval remains binding, replies/forwards/acknowledgements manual.
5. Exercise failures without disrupting live service: confirm native links and downloaded page without network to dashboard, simulated worker/cursor interruption, duplicate receipt replay, restore from an isolated backup, and reconciliation of source changes. Record actual recovery time and data gap with evidence.

## Recovery objectives and gates
- Proposed target (requires owner/business validation): independent native access should have no dependency on dashboard availability. There is no promise of third-party uptime. Local snapshot freshness is time of export, not a guaranteed recovery point.
- Determine acceptable recovery time (RTO) and recovery point (RPO) for website, private DB, object store, credential vault, DNS and workers based on business impact; measure them in isolated restore exercises. The current candidate adds no paid standby region, new cloud infrastructure, provider grant or automatic restore.
- Full provider-side incremental sync, backup/restore drills, off-site status/health monitoring, private MCP caller authentication/tunnel activation, actual native project inventory, physical browser/device acceptance, and all historical workstreams remain outstanding until verified. This candidate does not claim complete offline access to private local data, live automatic cross-system recovery or guaranteed zero data loss.

## Research
- https://help.openai.com/en/articles/10169521-projects-in-chatgpt
- https://help.openai.com/en/articles/10056348-finding-your-chats-projects-and-files-in-chatgpt
- https://docs.aws.amazon.com/wellarchitected/latest/framework/rel13.html
- https://docs.aws.amazon.com/wellarchitected/latest/framework/rel13-bp01.html
- https://docs.aws.amazon.com/prescriptive-guidance/latest/cloud-design-patterns/transactional-outbox.html
- https://developers.google.com/workspace/calendar/api/guides/sync
- https://learn.microsoft.com/en-us/graph/delta-query-overview
- https://support.google.com/chrome/answer/96816
- https://support.mozilla.org/en-US/kb/export-firefox-bookmarks-to-backup-or-transfer

No actual native project, provider account, institutional mailbox, calendar, payment, DNS or infrastructure record changed. Require exact-head CI and guarded deployment acceptance.
