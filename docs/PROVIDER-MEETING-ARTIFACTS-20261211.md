# Provider-specific meeting artifacts — 11 December 2026

Advances #393 and the four-platform workbench. This is a separately gated implementation; an existing meeting/calendar connection never grants artifact access.

## Separate OAuth applications and user grants
Register each feature's exact callback in its own app and save its credentials in the corresponding Integrations card. No fallback to existing meeting/calendar app credentials.
- Zoom: /write/connections/callback/meetings_zoom_recordings — user:read:user, cloud_recording:read:list_user_recordings. Requires paid eligible account with cloud recording.
- Webex: /write/connections/callback/meetings_webex_transcripts — spark:people_read, meeting:transcripts_read.
- Teams: /write/connections/callback/meetings_microsoft_transcripts — User.Read, OnlineMeetings.Read, OnlineMeetingTranscript.Read.All, offline_access. Eligible work/school account only; administrator consent and tenant transcript-access policy apply. No app-only or tenant-wide service access.
- Google Meet continues using the existing separate Meet artifact connection.

Only explicitly requested read permissions (and standard identity scope extras) are accepted. Existing authorization flows, account confirmation and encrypted token storage are reused. Refresh uses the feature's exact client credentials. Selected artifact reads independently check the current account subject with its official profile endpoint.

## Functionality
- /write/meetings/artifacts is owner-only; page load makes no network request. CSRF-protected, rate-limited, explicit reads.
- Zoom: bounded first page of own cloud recordings in the last seven UTC dates, recording titles, source time, file types and status. No passwords, host URLs, play/download links or file content returned. Native Zoom download remains the fallback for recording/transcript files.
- Webex: enter the exact meeting instance resource ID; list existing transcripts; validate parent ID; explicitly choose a transcript and retain original VTT bytes through fixed official /v1/meetingTranscripts/{id}/download query. No provider-returned links followed.
- Teams: use an eligible exact meeting participant join URL as encoded OData filter on fixed /me/onlineMeetings, never fetch that URL. Require one exact match, list transcripts for that meeting and explicitly choose one. Fixed /me/onlineMeetings/{meetingId}/transcripts/{transcriptId}/content. Support WebVTT or the newer explicitly selected unattributed text format where policy permits.
- Discovery lists are bounded and incomplete pagination is disclosed. Selection snapshots are owner/account scoped and expire in ten minutes. No silent truncation: raw content capped at 200 KB and additional existing inbox local extraction limits apply; oversized or malformed content must be handled in the provider and split manually.
- No HTTP redirects for artifact content, no arbitrary destination or bearer passthrough. Verify MIME, UTF-8, VTT syntax, and source identity. Strict resource ID alphabet may reject unsupported opaque ID forms; do not guess a transformed resource.
- Retain exact bytes in the existing private document inbox with SHA-256 integrity, immutable provider-source reference, selected format and entity. Duplicate imports reopen verified local original; identical bytes from different providers do not collapse provenance. The ordinary manual upload cannot claim a provider source. This retention does not call AI. The existing reviewed analysis, note and meeting workbench flows remain available.
- No recording activation, recording deletion, invitation, guest notification, chat, meeting mutation, automatic content import or mailbox write.

## Acceptance and outstanding work
Synthetic unit/database/guarded HTTP fixtures cover scope and client separation, exact query and content paths, identity mismatch, source isolation, explicit consent, expired selection, byte integrity, duplicates, malformed content and collaborator denial. Live production validation still requires deployment evidence plus real app registration, verified eligible grant, actual returned content formats and private storage acceptance. No actual OAuth grant was issued during implementation. Zoom transcript download, Webex recording inventory/playback, Teams recording/attendance, complete pagination, meeting instance discovery, provider meeting mutations, event subscriptions and live SDKs remain outstanding. Current retention/deletion policy and provider limits remain separately tracked.

## Official sources
- https://developers.zoom.us/docs/api/meetings/
- https://developers.zoom.us/docs/integrations/oauth-scopes-granular/
- https://developer.webex.com/meeting/docs/meetings
- https://developer.webex.com/meeting/docs/api/v1/meeting-transcripts
- https://developer.webex.com/meeting/docs/api/guides/access-meeting-resources-guide
- https://learn.microsoft.com/en-us/graph/api/onlinemeeting-get?view=graph-rest-1.0
- https://learn.microsoft.com/en-us/graph/api/onlinemeeting-list-transcripts?view=graph-rest-1.0
- https://learn.microsoft.com/en-us/graph/api/calltranscript-get?view=graph-rest-1.0
- https://learn.microsoft.com/en-us/graph/permissions-reference

Keep all historical executive workspace and cross-entity implementation workstreams open. Do not confuse implemented code with verified live provider access.


## Scheduled private artifact availability checks — 14 December 2026

The integrated candidate following PR #489 adds an owner-private watch register within the existing Meeting Artifacts centre. No provider requests occur on page load or during local rule creation, pause or renewal. The owner chooses an exact Google Meet conferenceRecords resource, Webex meeting instance ID, Teams participant join URL, or the confirmed Zoom account's seven-date recording inventory; associates it with an organisation; and separately authorises read-only metadata checks. Exact account, app configuration and grant fingerprint are bound to the authorization. Google uses the existing confirmed Meet grant with a strict read-only scope allowlist and verifies the returned subject. Other platforms reuse the existing separate artifact connections and profile identity checks. Changed grants or accounts require explicit renewal. Pasted meeting links are never fetched.

Automatic polling is independently disabled by default. After verifying owner consent, account access, deployment and the existing worker, set WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED=1 in the approved runtime. Each authorization lasts at most seven days, checks become eligible at six-hour intervals, and at most 28 attempts are permitted. No more than 12 retained watch definitions; at most one due read per worker invocation, with an active reservation preventing concurrent starts. Failed, interrupted, paused, expired or superseded watches do not automatically restart. An already-started read can finish when paused; its superseded result is not stored. Reauthorization is explicit, version-checked and preserves the last successful observation. There is no automatic renewal. A worker preparation-stage status is not evidence that a particular artifact was retrieved.

Google reads only the first page of recording/transcript metadata from the exact conference (at most 30 each). Teams and Webex use the existing bound transcript listing and Zoom uses the existing recent inventory; no returned file URLs are followed. Results disclose bounded pagination and cap displayed Zoom file metadata at 100. Watch records keep account-bound source selection and local metadata privately; no access token, returned media URL, transcript entries, raw recording, AI prompt or mailbox content is retained by this watch. Unknown or failed retrieval does not assert artifact absence; the last observed result remains dated and marked old. A listed transcript is not proof of retrievable text.

An explicit fresh review opens the original selected artifact workflow. Teams and Webex retain originals only after separate manual selection/retention consent. Google uses its existing transcript-entry review, and Zoom continues to use native recording download for content. Subsequent selected notes, reviewed meeting minutes, AI project evidence and commitments reuse existing modules. No automatic media download, transcript import, AI interpretation, notification, meeting join, recording activation, host control, calendar mutation or mailbox write. Content auto-retention, webhooks and complete pagination remain outstanding; do not describe this as complete two-way synchronization.

Acceptance uses synthetic four-provider database transport, cadence, identity and app-change tests, manual-selection preservation, disabled runtime and owner/CSRF HTTP checks. Verify real account grants and returned metadata, worker cadence, effective privacy and operational monitoring before activation. The previous integrated AI, meeting, vision, voice, usage and budget functionality remains retained. Current API references: https://developers.google.com/workspace/meet/api/reference/rest/v2/conferenceRecords.transcripts/list ; https://learn.microsoft.com/en-us/graph/api/onlinemeeting-list-transcripts?view=graph-rest-1.0 ; the Webex and Zoom official references above.


## One-time deferred retention of selected transcripts — 14 December 2026

This successor includes the PR #490 application corrections: updated preparation-stage counts and fresh reads of OAuth client settings so credential rotation cannot be hidden by per-request setting caches. It also adds a separate, owner-authorized retention queue for exact selected Google Meet, Teams and Webex transcripts. Zoom remains on the existing recent-recording inventory and native download pathway.

The owner first reads the original artifact listing, chooses one transcript, its organisation and format, and explicitly authorizes one deferred retrieval and retention within 24 hours. The queue snapshots only the exact selected Teams/Webex row and account binding, or the exact Google transcript resource and binding; subsequent metadata watches or manual discoveries cannot replace it. The manual immediate import remains available. Existing provider account verification and read-only scopes remain required. Google deferred retention also verifies the current provider subject and binds the saved copy to the selected organisation; an existing copy in another or unassigned context is not silently reclassified. Source-linked note capture respects that organisation.

WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED=1 independently enables this production worker stage only after account, storage and worker acceptance. Disabled by default. At most one pending request per invocation; no parallel active reservation, automatic retry or replay. Pending requests can be cancelled before reservation. Failed, interrupted or expired requests require review of the existing local source and manual handling; a failed receipt is not proof that no bytes were retained. The register holds at most 40 requests. Before reading and retaining, recheck exact authorization, owner, grant, runtime and expiry. Store originals through existing bounded private import routines; no AI inference, automatic meeting minutes, correspondence, recording activation, provider mutation, or blanket authorization for future transcripts. Queue receipts contain source identifiers, selected context, state and result link, not transcript text or bearer tokens. No automatic retention of unselected content, background recording downloads, new OAuth grants or provider webhooks are introduced.

Regression coverage uses isolated synthetic provider transports, duplicate and cancelled requests, replaced manual selection, source/account binding, organisation isolation, disabled runtime and HTTP consent. Actual provider grants, production worker and storage behavior, independent review and protected release remain required. Earlier AI, voice, visual, meeting and budget workstreams remain intact.
