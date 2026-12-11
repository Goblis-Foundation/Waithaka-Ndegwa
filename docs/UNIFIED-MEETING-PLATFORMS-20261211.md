# Unified meeting platform capabilities — 11 December 2026

## Scope and current implementation

The personal executive workspace must unify Google Meet, Zoom, Cisco Webex and Microsoft Teams without merging institutional provider identities. Existing native provider interfaces are retained for live hosting, video/audio controls, screen sharing, whiteboards, chat and other actions that are not yet implemented through a verified API. A connected calendar or saved join link is not evidence of recording, transcript, chat or host access.

### Implemented in this candidate

- Private connected meeting workbench: `/write/meetings/workbench`, available from Meetings, My Day and the Google Meet artifact workspace.
- Use the saved combined agenda for explicitly selected meeting preparation. Calendar rows without a meeting join link are not relabelled Google Meet or Teams meetings. Display stale/incomplete observations, and keep provider links separate from AI source material.
- Zoom duration, Webex end time and Teams start/end are extracted from their observed provider responses. Microsoft Graph requests UTC; invalid/ambiguous source times fail closed; a missing end retains a clearly labelled planning placeholder. Existing reminder event IDs are preserved. No arbitrary 30-minute duration where an actual valid end exists.
- Source-linked note creation with organisation selection, immutable provider/source metadata and duplicate protection. Scheduled information is not evidence of attendance or decisions. Manual notes and transcripts from all four providers are distinctly labelled as user-provided rather than API-verified.
- The existing Google Meet read-only artifact connector supports selected saved transcript ranges into the shared AI meeting workbench. Speaker/time labels remain; no silent truncation of a long transcript. An explicitly created note is a separate retained copy and is not automatically deleted when a Meet snapshot is removed.
- Existing private notes, voice capture, reviewed minutes, action planning, Word/Excel/PowerPoint exports, printable reports and presentation mode are reused. Longer authorised files may be retained in the document inbox. The note handoff neither sends content to AI nor creates meetings, invitations or messages.
- No actual OAuth grant, provider setting, live meeting, mailbox or organisation source record was changed. Account and physical-device acceptance remain separate.

## Capability roadmap and provider boundaries

| Capability | Google Meet | Zoom | Webex | Microsoft Teams |
|---|---|---|---|---|
| Schedule and join | Existing Google Calendar/booking integration; Meet spaces API separate | Existing delegated list and native join | Existing delegated list and native join | Existing Outlook delegated calendar and native Teams join |
| Create, update, cancel | Calendar-backed invitation and Meet space changes require separate reviewed permission | Meetings create/update/delete API; granular own-user write scope | Meetings schedules write, invitee/meeting settings | Calendar-backed Graph event preferred if artifacts are needed; onlineMeeting create is standalone; work/school entitlement |
| Host, co-host, access, lobby, recording settings | Meet spaces config/members, separate settings grant | Meeting settings, SDK/host-authorized options | Host/schedule/preference and participant controls | Graph onlineMeeting options, tenant/role restrictions |
| Native collaboration | Native meeting app, screen sharing, captions, chat; API availability differs | Native meetings, chat, whiteboard, SDK where entitled | Native meetings, messaging, whiteboard | Native meeting chat, files, PowerPoint sharing, whiteboard, breakout rooms |
| Live embedded meetings | Evaluate official Meet add-ons/SDK capabilities; no assumption of embeddable conferencing | Official Meeting SDK, domain/app and participant/host requirements | Official Webex Meetings SDK and account requirements | Teams native app/approved embedded communications architecture; no generic iframe or credential passthrough |
| Conference history and attendance | Conference records, participants and participant sessions | Past meeting instances and participants; check host/account scopes | Meeting instances and participants read | Attendance reports subject to meeting policy and permissions |
| Recording metadata and files | Existing metadata/browser links; Drive file downloads need separate suitable consent | Cloud recording API; scoped own-user listing/content | Recording API and native portal; scoped access | callRecording APIs for eligible work/school accounts; admin consent where required |
| Transcripts and recaps | Existing structured transcript entries; smart notes API distinct | Cloud recording transcript/summary APIs, eligibility | Meeting transcript and snippet APIs; eligibility | Graph callTranscript and meeting recap, calendar-backed eligible meeting, tenant admin controls |
| Provider artifacts to local workbench | Existing direct selected saved transcript handoff | Manual authorised transcript/notes/file now; scoped direct adapter next | Manual authorised transcript/notes/file now; scoped direct adapter next | Manual authorised transcript/notes/file now; scoped direct adapter next |
| AI, documents, action planning | Shared private workbench | Shared private workbench | Shared private workbench | Shared private workbench |
| Events and sync | Workspace Events API | Zoom webhooks | Webex webhooks | Graph change notifications |
| Webinars, events, rooms, phone | Separate products/roles and eligibility | Separate product APIs and entitlement | Separate products/roles and eligibility | Separate webinars/town halls/phone/rooms capabilities and entitlement |

Provider product capability does not mean that the same API, plan, personal account or delegated OAuth grant supports the capability. Never request full admin or tenant-wide rights merely to make the screen look connected.

## Delivery sequence

1. Shared source-linked meeting desk and observed duration normalization; protected production acceptance.
2. Explicit advanced read-only capability grants, separately selected provider accounts, and fixed official API adapters for artifacts/history/attendance. Do not silently replace current calendar access. Google Meet existing read-only scope is `https://www.googleapis.com/auth/meetings.space.readonly`. Teams transcript access requires `OnlineMeetingTranscript.Read.All` for eligible work/school accounts and administrator policy; personal accounts are not supported for this endpoint. Zoom/Webex granular scopes must be verified for each actual endpoint, product and account.
3. Scoped artifact selection/import: bind source identity, exact meeting instance, artifact ID, scope and expiry; validate content and bounded pages, never send a bearer token to a provider-returned arbitrary URL, no automatic download/import, separate retention and AI consent. Preserve provenance and deduplicate. No participant directory harvesting, performance evaluation or covert recording.
4. Individually reviewed provider meeting creation/update/cancellation with stable idempotency/readback, conflict checks and explicit guest-notification controls. The existing per-write institutional email rules remain binding, including provider-generated invitations. Never silently activate a recording, join a call as a bot or end a meeting.
5. Add event subscriptions with verified signatures, replay prevention, scope binding, renewal, bounded queues and reconciliation. Evaluate official SDKs and provider native collaboration; real audio/video embedding and host controls must use an approved product, never an iframe pretending to be a complete integration.
6. Actual owner acceptance with the exact selected accounts, eligible meeting artifacts, device testing, provider limits/costs and rights verification. Keep the broader AI, document, calendar, project and cross-entity workstreams open.

## Official research

- https://developers.google.com/workspace/meet/api/guides/overview
- https://developers.google.com/workspace/meet/api/guides/authenticate-authorize
- https://developers.google.com/workspace/meet/api/reference/rest/v2
- https://developers.zoom.us/docs/api/meetings/
- https://developer.webex.com/meeting/docs/meetings
- https://developer.webex.com/meeting/docs/api/v1/meetings
- https://developer.webex.com/meeting/docs/api/v1/meeting-transcripts
- https://developer.webex.com/meeting/docs/api/v1/recordings
- https://developer.webex.com/meeting/docs/integration-scopes
- https://learn.microsoft.com/en-us/graph/api/resources/onlinemeeting?view=graph-rest-1.0
- https://learn.microsoft.com/en-us/graph/api/onlinemeeting-list-transcripts?view=graph-rest-1.0
- https://learn.microsoft.com/en-us/graph/api/application-post-onlinemeetings?view=graph-rest-1.0

No outstanding issue is closed by this roadmap. Implementation is distinct from actual account authorization and verified live capability.
