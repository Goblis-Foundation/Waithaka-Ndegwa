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


## Cisco Webex isolated guest participant pilot

PR #493 passed all four CI workflows before this successor was branched. This successor retains its Zoom room, the four existing calendar and transcript pathways, and the previous native AI functionality.

The same private room now offers a Webex provider selection. The official Meetings Widget is used in a separately bundled static React client. It is not served in the Portal origin, and it does not receive an institutional OAuth token or a Portal login session. It receives only the explicitly selected destination, a dedicated guest access token and its provider-reported expiry. The parent and child validate exact origin, window identity and per-frame nonce. The widget is imported only after a separate user action reviewing the destination. The widget's own controls determine device permissions and joining/leaving; mounting is not proof of attendance. Local unmount/frame removal does not prove departure.

Webex discontinued new legacy Guest Issuer applications. The supported guest authorization path uses an administrator-approved Service App with guest-issuer:read and guest-issuer:write, paid subscriber eligibility, and POST https://webexapis.com/v1/guests/token. A guest subject is persistent and may be created or refreshed by that call. The response's subject, display name, identity, token and expiry are validated. The Service App credential stays on the server. The guest bearer is NOT cryptographically scoped to the chosen meeting; it can authorize other guest messaging, people or calling operations. The pilot's approved destination allowlist is an application boundary, not a provider-enforced token restriction. Do not activate this pilot if that residual privilege or identity persistence is unacceptable. Never use an existing institutional account or administrator bearer as a guest credential.

The runtime binds the dedicated guest subject to the exact local owner. There is a maximum of twelve configured meeting destinations. The initial supported URL subset is exact HTTPS Webex site /meet/ or /join/ participant links without query credentials, or /j.php with a canonical MTID. Unsupported links remain on the native Webex path. No automatic join, recording, transcription, messaging, invitation, account switching or AI processing. The server issues a token only after explicit owner consent, POST and CSRF, allowlist validation, and request reservation. It retains metadata only and limits issuance to three attempts per day, with at most one provider-confirmed unexpired token and no unresolved issuance. A timeout may already have created a guest or token; no automatic retry. A request unresolved for at least 24 hours can be marked owner-reconciled only after independent confirmation from the original provider account or support that no still-valid token remains, with a non-sensitive verification reference. Time alone is not sufficient. The register holds up to 100 receipts; it does not silently discard them.

Keep WAITHAKA_WEBEX_ROOM_ENABLED off until real provider and security acceptance. Use:
- WAITHAKA_WEBEX_ROOM_ORIGIN: exact independently hosted HTTPS origin, different from both the Portal and the Zoom room.
- WAITHAKA_WEBEX_ROOM_OWNER_ID: the verified local owner identifier; not another user's identity.
- WAITHAKA_WEBEX_ROOM_SERVICE_TOKEN: current dedicated approved Service App token, stored only in the private runtime. Refresh/rotation is an operator responsibility in this pilot, not an automated OAuth flow.
- WAITHAKA_WEBEX_ROOM_GUEST_SUBJECT and WAITHAKA_WEBEX_ROOM_GUEST_NAME: stable dedicated guest identity and approved display name.
- WAITHAKA_WEBEX_ROOM_MEETINGS: comma-separated exact approved meeting destinations.
- WAITHAKA_WEBEX_ROOM_ENABLED=1: enable only after acceptance and owner authorization.

The static files are staged at /webex-room/ on the separate host. Use deploy/webex-room/provision-widget.sh with an independently reviewed dependency lock and empty staging directory. The source pins @webex/widgets 1.28.2 and build dependencies; validate actual peer requirements, supported runtime, dependency advisories and generated assets before approving the lock and building. Node 20 is selected because the current official Widget guide states support for Node 20 and earlier; Node 20's upstream end of life and the vendor runtime constraint must be reconciled in a reviewed isolated build environment before production. The package lock, compiled widget, actual CSP/network acceptance, domain, Service App grant, guest expiry behavior and real device tests are not yet verified. The static host configuration is a starting restrictive policy; do not weaken the Portal's own policy to accommodate vendor assets.

Synthetic PHP unit, DB and authenticated HTTP fixtures cover exact destination, owner/identity checks, token response and expiry, replay/active-token/uncertain-issuance controls, disabled test-mode HTTP and manual reconciliation. Synthetic JS tests cover parent/child isolation, consent before issuing and opening, mocked widget mount/unmount, and no bearer echo. These are not the actual SDK bundle or a real meeting. Native Webex joining and separately authorized transcript retrieval remain the recovery path.

Official sources:
- https://developer.webex.com/meeting/docs/widgets
- https://developer.webex.com/create/docs/sa-guest-management
- https://www.npmjs.com/package/@webex/widgets

Remaining work is unchanged: Teams ACS, Google Meet add-on and approved host actions, full provider event subscriptions, native OpenAI/Claude coding agents, billing reconciliation and notifications, subscription delegation, protected release review, actual provider authorization and production activation. The Zoom and Webex pilots are distinct provider adapters in the same room, not separate duplicated executive workspaces.
