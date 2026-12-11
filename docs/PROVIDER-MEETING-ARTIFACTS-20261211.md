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
