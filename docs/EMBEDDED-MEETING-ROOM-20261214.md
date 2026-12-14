# Embedded meeting room — 14 December 2026

This candidate follows all four successful CI workflows for PR #492 (native AI, voice, vision, meetings, selected transcript retention, projects and expenditure controls). Those checks do not establish that this new candidate or its live integrations have passed acceptance.

## One Meeting Centre, provider-specific capabilities

The existing owner-private Meeting Centre links to /write/meetings/room (canonical Portal alias). Existing schedule and artifact connectors, notes, reviewed minutes, project evidence, and manual provider joining remain unchanged.

| Provider | Existing integration | Embedded participation / remaining work |
|---|---|---|
| Zoom | Scheduled meetings, recording inventory, selected transcript retention | New isolated desktop Meeting SDK participant pilot for explicitly approved internal meetings; external-user authorization and host controls remain separate. |
| Cisco Webex | Schedule and selected transcript retrieval/retention | Official Meetings Widget / Browser SDK integration remains pending separate participant authorization and implementation. |
| Microsoft Teams | Outlook/Teams links and selected transcript retrieval/retention | Azure Communication Services calling SDK requires a separate resource and identity, tenant/role acceptance, cost controls, real-time recording/transcription notices. Personal Teams retains native joining. |
| Google Meet | Existing Meet REST artifacts and private retained copies | Use supported Meet REST API and add-ons SDK for app-in-Meet collaboration. Do not claim embedded Google Meet video in the Portal. |

Google's 28 October 2026 release notes announce winding down the developer-preview Meet Media API and permanent endpoint shutdown on 15 January 2027. Do not build new reliance on that preview. Meet REST and Add-ons SDK remain supported. Future Google host/member management must use the current supported REST APIs and separately authorized writes. Do not replace normal provider joins with arbitrary iframe URLs.

## Zoom participant pilot

The Web Meeting SDK component view is for desktop human participation, not an AI notetaker, bot, recording integration or mobile client. Version 6.10.5, documented 23 November 2026, is the deliberately pinned starting release, not a claim of the newest or mandatory minimum version at deployment. Verify support and security updates before staging. A server-side HS256 SDK JWT includes the approved exact numeric meeting number, participant role 0, appKey, iat, exp and tokenExp. It has an approximately 30-minute remaining authorization lifetime. The server never issues host role 1, ZAK, OBF or external meeting authorization. Local issuance is not evidence of provider acceptance, attendance, recording status or departure.

The owner selects an allowlisted internal meeting and explicitly opens the isolated client. The parent creates a sandboxed frame only after consent. Exact HTTPS origin, frame window and a fresh per-frame nonce bind the handshake. The signature endpoint is authenticated, owner-only, POST and CSRF protected. It is disabled outside the canonical production Portal, and rejects unauthorized meeting numbers. One retained request cannot be replayed while its receipt is present; hour/day issuance rate limits apply. At most 100 local metadata receipts retained. Receipts contain issuance time, expiry and meeting digest, not the JWT, passcode, attendee name or media. JWT replay at the provider until expiry is not prevented by the local request registry.

The separate client receives only meeting number, signed credential and expiry. Display name and passcode are entered locally inside the frame, then submitted to Zoom only through the SDK after a second explicit join action. No Portal login, notes, calendar or project records are supplied. No automatic AI or recording is invoked. No provider call occurs merely on page load. The meeting host and Zoom control attendance, waiting room, audio/video, recording notices and participant permissions. Existing provider controls may expose additional capabilities if the participant is promoted; no host credential is issued by this application. Closing the frame removes the local client; departure and charges are not independently verified. A native Zoom join remains available.

## Deployment boundary — disabled by default

Do not serve deploy/zoom-room through the Portal origin. Its deployment files remain blocked by the existing main-server deploy directory rules. Use a separately registered HTTPS domain that is not waithakandegwa.com or any of its subdomains, with no shared authentication cookies, no private API or records, no Portal CORS access and no unrelated services. Serve the staged static contents at /zoom-room/ on that dedicated origin. The static client accepts messages only from https://www.waithakandegwa.com, its exact parent window and the handshake nonce. The isolated origin's response header must allow frame-ancestors only for this canonical Portal and grant the relevant media permissions. Verify effective server headers, HTTPS and sandbox behavior. The separate host's supplied Apache policy is a starting configuration for Zoom SDK network requirements; never copy its script/worker allowances to the Portal. Disable caching and directory listing; do not expose config, staging manifests or secrets.

Use deploy/zoom-room/provision-sdk.sh with an independently reviewed SHA-256 manifest containing one digest and exact filename for each of the six pinned Zoom public scripts and an empty staging directory. The script fetches only pinned official HTTPS URLs, verifies each digest before staging, and does not deploy anything. No digests have been invented or approved. The pinned SDK may fetch its versioned media dependencies from https://source.zoom.us/6.10.5/lib/av; automatic media hot-patching is disabled. Actual supply-chain review, artifact provenance and browser compatibility remain required.

Only after approval and verified isolated deployment configure the following private environment values:
- WAITHAKA_ZOOM_ROOM_ORIGIN: exact approved separate HTTPS origin, without trailing slash or path.
- WAITHAKA_ZOOM_ROOM_CLIENT_ID / WAITHAKA_ZOOM_ROOM_CLIENT_SECRET: dedicated approved Zoom Meeting SDK app credentials; never reuse calendar/transcript grants, place the secret in browser code or commit it.
- WAITHAKA_ZOOM_ROOM_INTERNAL_MEETINGS: comma-separated exact 9–11 digit numbers, at most 20, individually verified to belong to the developer's own eligible Zoom account. This allowlist is operator verification, not a provider host lookup. Remove expired or changed meetings.
- WAITHAKA_ZOOM_ROOM_ENABLED=1: activate only after real acceptance and approval. Default off.

Accept the pinned real SDK on a disposable internal meeting with approved participants. Confirm exact role, account ownership, waiting room, device permission, mute/camera, recording notices, leave behavior, no Portal data/cookies in the frame, desktop layout, failure and expired-credential behavior. Verify no uncontrolled outbound actions, secret leakage or broad API access. Verify provider pricing/entitlement and legal/consent requirements. Keep native joins available for unsupported browsers, external meetings or failures. No paid or real provider meeting has been joined by development or CI.

## Regression coverage and outstanding work

Synthetic PHP unit tests validate origin and number parsing, local HS256 signature, participant role, expiry and configuration. Guarded HTTP fixtures check anonymous/collaborator exclusion, CSRF, POST-only issuance and disabled test runtime. Synthetic JavaScript fixtures check exact origin/source/nonce, duplicate handshakes, explicit consent before frame creation and SDK load, one selected credential, fake SDK join/leave and no credential echo. CI syntax-checks the staging script. These tests are not live SDK, deployment or media acceptance.

Remaining workstreams: Webex widget/browser SDK, Teams ACS embedded calling/notice handling, Google Meet add-on/approved host management, external Zoom authorization and host controls, event subscriptions, native coding agents, actual billing reconciliation, proactive expenditure notifications, ChatGPT plan delegation and protected production activation. All prior source/retention/AI workstreams remain in the integrated release; separate review and acceptance are still required.

Official references:
- https://developers.zoom.us/docs/meeting-sdk/web/
- https://developers.zoom.us/docs/meeting-sdk/auth/jwt/
- https://developers.zoom.us/docs/meeting-sdk/auth/
- https://developers.zoom.us/changelog/meeting-sdk/web/6.10.5
- https://developers.zoom.us/docs/meeting-sdk/web/browser-support/
- https://developer.webex.com/meeting/docs/widgets
- https://learn.microsoft.com/azure/communication-services/concepts/teams-interop
- https://developers.google.com/workspace/meet/overview
- https://developers.google.com/workspace/meet/release-notes
