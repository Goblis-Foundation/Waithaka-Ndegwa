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


## Microsoft Teams external participant pilot

PR #494 passed all four CI workflows before this successor was branched. Zoom and Webex embedded candidates and all previous AI, calendar, selected artifact and transcript retention paths remain present. Teams now uses the same private meeting-room route, exact frame handshake and shared participant-bearer receipt lifecycle. No duplicate executive workspace is created. The Webex ledger key and previous state names are unchanged.

Microsoft's September 23, 2026 ACS roadmap retains Teams Meeting Interoperability as a supported integrated scenario while retiring standalone ACS on September 30, 2028. New major versions of the affected calling SDKs will require migration before that date. Do not build standalone ACS calling, the retiring ACS UI library, or ACS Chat for Teams interop into this pilot. Personal Teams, webinars, town halls, unsupported meeting links and host/organizer workflows retain native Teams. Current source: https://learn.microsoft.com/azure/communication-services/acs-retirement-and-breaking-changes-guide .

An operator provisions one dedicated external ACS identity in an approved separate resource and binds it to the exact local owner. No Entra account token, Graph scope, mailbox, calendar, institutional secret or administrator role is supplied to the calling client. Only the supported work/school meeting-link subset (meeting thread and tenant/organizer context, not channel/personal links or arbitrary URLs) is eligible and at most twelve destinations are configured. The application allowlist is not a provider-enforced meeting restriction. The resource access key stays in the trusted runtime. The fixed HTTPS Identity REST endpoint signs its exact path, timestamp, resource host and SHA-256 content hash, requests scope voip.join only and expiresInMinutes=60, and checks the returned expiry. The join-only scope does not authorize general call initiation but may join other eligible calls. No fallback to broader voip or chat permissions. If the selected meeting cannot be joined with this scope, retain native Teams. No identity is automatically created, no token automatically refreshed, and no live provider call occurs in CI.

Explicit owner authorization, canonical production runtime, POST/CSRF and exact destination are required before issuance. Teams and Webex have separate bounded metadata receipt namespaces and three attempts/day, one unexpired or unresolved credential per provider, no retry and explicit reconciliation of unresolved attempts after at least 24 hours plus actual provider verification. Neither the token, resource key, raw ACS identity nor raw destination is stored in the receipt. The ACS resource may bill for calling usage. Token expiry is not a guaranteed usage or spending limit, and local hangup is not proof of provider departure. The original provider must be used to verify or revoke credentials. Do not assert that the token is meeting-bound.

The separately hosted static client accepts only the canonical Portal parent, its window and a per-frame nonce. The exact meeting destination and temporary ACS token are passed only to that isolated origin, never through URLs. A second explicit action chooses to join using the locally entered display name, microphone muted, camera off. The raw Calling SDK is dynamically imported, not the retiring UI library. The app provides participant microphone/camera controls, bounded remote video rendering, and local hangup. No screen share, outgoing new calls, remote host controls, chat, participant removal or end-for-everyone action is supplied. Native meeting roles and lobby are controlled by the provider.

Teams requires real-time recording/transcription notices for ACS applications. The pilot observes the Recording and Transcription feature properties and change events, supplemented by a 500 ms local property read, without additional provider polling. Unknown status or explicit consent requirements block new outbound media. A new active recording or transcription requires separate user review, resets unsubmitted consent and requests mute/stop of outbound media. Only an explicit consent action calls the SDK grantTeamsConsent when the provider requires it. Consent does not turn on the microphone/camera. Media controls recheck current status; the SDK enforces its own Teams policy and capabilities. Failure to observe the required APIs results in local closure and native fallback. Test actual event timing, reconnect, initial property initialization, consent policy and media shutoff before enabling; synthetic state tests do not establish compliance or provider behavior.

Use an independent HTTPS origin (different from Portal, Zoom and Webex) serving reviewed static assets at /teams-room/. Do not copy the isolated host's SDK network policy to the Portal. Provision with deploy/teams-room/provision-calling.sh, a reviewed dependency lock, Node 22 and an empty staging directory. The candidate manifest pins @azure/communication-calling 1.46.1, @azure/communication-common 2.5.0 and Vite 6.4.1; do not claim these are the latest at release. Review versions, compatibility, advisories, lockfile and generated bundle; actual SDK bundle has not been built or accepted. Validate network endpoints, frame headers, device permissions, desktop/browser support, audio/video, remote media rendering and close/expiry semantics. Do not expose the staging directory or secrets.

Configure only after separate provider/resource, cost and identity approval:
- WAITHAKA_TEAMS_ROOM_ORIGIN: independently approved isolated HTTPS origin.
- WAITHAKA_TEAMS_ROOM_OWNER_ID: exact local owner ID.
- WAITHAKA_TEAMS_ROOM_RESOURCE: exact https://<resource>.communication.azure.com endpoint.
- WAITHAKA_TEAMS_ROOM_ACCESS_KEY: dedicated resource access key in private runtime only.
- WAITHAKA_TEAMS_ROOM_IDENTITY: pre-provisioned ACS communication identity bound to this owner.
- WAITHAKA_TEAMS_ROOM_MEETINGS: exact approved comma-separated work/school meeting URLs.
- WAITHAKA_TEAMS_ROOM_ENABLED=1: disabled until live acceptance.

Regression coverage includes synthetic PHP HMAC/scope/expiry, database owner/grant/receipt/recovery and HTTP privacy/CSRF/test-mode checks, plus synthetic JavaScript parent/child, notice changes, consent, muted-first media and closure. CI checks the static staging script syntax. It does not build or join a real SDK meeting. All previous tests and documentation remain. Independent review and protected production deployment are still required.

Official references:
- https://learn.microsoft.com/en-us/rest/api/communication/identity/communication-identity/issue-access-token?view=rest-communication-identity-2023-10-01
- https://learn.microsoft.com/en-us/azure/communication-services/concepts/identity-model
- https://learn.microsoft.com/en-us/rest/api/communication/authentication
- https://learn.microsoft.com/en-us/azure/communication-services/how-tos/calling-sdk/teams-interoperability
- https://learn.microsoft.com/en-us/azure/communication-services/how-tos/calling-sdk/record-calls
- https://learn.microsoft.com/en-us/azure/communication-services/how-tos/calling-sdk/call-transcription
- https://learn.microsoft.com/en-us/azure/communication-services/concepts/interop/guest/capabilities

Outstanding: Google Meet add-on, supported host-management actions, provider event subscriptions, native OpenAI and Claude coding agents, actual billing reconciliation, expenditure notifications, subscription delegation, reviewed provider artifacts/hosting/account acceptance and production release. Teams authenticated Microsoft 365 identity participation is also separate from this external-participant pilot.


## Google Meet add-on — shared agenda and private scratchpad

This successor retains the fully green PR #495, including Zoom, Webex and Teams participant clients, prior AI and meeting artifacts. Google Meet deliberately uses the generally available Meet Add-ons SDK for application-in-Meet collaboration, not embedded Meet video or the discontinued Meet Media API. Google announced the permanent Media API shutdown for 15 January 2027; Meet REST and Add-ons remain supported.

The add-on runs on a separately approved static HTTPS origin. It initializes the documented Meet SDK 1.1.0 session with the approved Cloud project number, then selects the correct side-panel or main-stage client. A participant can author a title (120 characters) and agenda (1600 characters), explicitly review the exact content, and start a shared activity. Editing either field resets consent. The only shared payload is a versioned title and agenda with a fixed same-origin main-stage URL; serialized additionalData is capped at 3800 characters, below Google's 4096-character limit. Participants joining later may see this snapshot. Meet may notify participants; shared content is not revocable once received. No automatic invitation, email, chat, participant identification, screen sharing, recording, live media or AI call. The main stage treats received data as untrusted text. This is a shared starting snapshot, not synchronized editing or verified minutes. Unconfirmed activity starts do not automatically retry. Activity termination uses a distinct explicit action subject to initiator privileges.

The personal side-panel scratchpad is local to the frame and is never serialized into shared activity state. No Portal credentials, cookies, private records, localStorage, server persistence or meeting information retrieval is provided. Notes can be lost on frame closure or Meet unloading; copy before leaving. Screen sharing may expose personal notes. Clipboard use is explicit, with manual selection as fallback. A separate user-opened Portal workbench link includes no content or tokens. Review and paste authorized material after signing in. The existing meeting capture form requires explicit organisation and private retention consent. It labels the origin user-reported Meet add-on handoff, not provider-fetched evidence or attendance, retains the original local digest and deduplicates requests. The existing minutes, reports, source-linked AI and commitments workflow remains unchanged and requires separate AI consent. Google Meet transcript retention remains available through the existing REST connector.

Deployment is not automatic. Use deploy/meet-addon/provision-addon.mjs with the approved exact isolated HTTPS origin, actual Cloud project number, reviewed official SDK 1.1.0 JavaScript bytes and SHA-256 digest, approved PNG logo, empty staging directory and separate private manifest output path. It verifies the digest, prepares static pages at /meet-addon/, creates deployment.mjs with only the public origin and project number, and generates an exact-origin Workspace add-on manifest (supportsScreenSharing:false). The generated manifest requests no additional Google API OAuth scopes; actual installation, admin and consent configuration must still be verified. Source deployment paths remain blocked by the main Portal server. Use an independently registered origin distinct from Portal and the other meeting clients; no shared cookies, private API or CORS grants. Verify the exact Meet frame-ancestor and SDK CSP/network requirements with a real installed add-on; do not weaken the Portal's policy. No digest, project, hosting domain or logo approval is fabricated.

In the approved staging Google Cloud project, enable the Google Workspace Marketplace SDK and Google Workspace Add-ons API, create the documented HTTP deployment using the generated manifest, install only for an approved test user and verify the side panel, main stage, participant notification, exact reviewed sharing, late join, close/end, scratchpad isolation, clipboard and separate Portal handoff. Inspect actual iframe permissions, SDK compatibility and data exposure. Keep public Marketplace publication and wider organisation installation disabled until explicitly approved. No provider project, deployment, installation, shared meeting activity or live test has been performed.

Regression fixtures cover synthetic SDK session selection, exact consent reset, bounded sharing, private notes exclusion, safe text rendering, uncertain start, duplicate prevention, end/closure and offline staging digest verification. PHP database and HTTP fixtures cover consent, organisation, idempotency, note ownership and user-reported provenance. Combined CI and independent review remain required.

Official references:
- https://developers.google.com/workspace/meet/add-ons/guides/quickstart
- https://developers.google.com/workspace/meet/add-ons/guides/collaborate-in-the-add-on
- https://developers.google.com/workspace/meet/add-ons/reference/websdk/addon_sdk.activitystartingstate
- https://developers.google.com/workspace/meet/add-ons/guides/deploy-add-on
- https://developers.google.com/workspace/meet/add-ons/guides/add-on-security
- https://developers.google.com/workspace/meet/release-notes

Remaining: supported host-management actions, provider event subscriptions, authenticated Microsoft 365 participation, native OpenAI/Claude coding agents, provider billing reconciliation and expenditure notifications, ChatGPT plan delegation, independent protected-release review, actual SDK provisioning/hosting/provider acceptance and production activation. All earlier workstreams remain retained.


## Google Meet reviewed pre-meeting host policy

This successor retains fully green PR #496 and adds a narrow host-management workflow. The existing Google Meet artifact connection remains read-only. A distinct OAuth service google_meet_host uses its own client registration and /write/connections/callback/google_meet_host. Request only the identity scopes and https://www.googleapis.com/auth/meetings.space.settings; reject extra scopes at authorization, operation and scope-bearing refresh response. The scope can manage settings for accessible spaces more broadly than this pilot. Do not claim that OAuth itself restricts the account to the locally approved spaces. Verify app approval, consent and administrator policy. No existing artifact, calendar or mailbox grant is broadened.

The owner-private /write/meetings/host-policy route supports reading the exact approved immutable space resource (spaces/<id>), showing its dated observed access and moderation policy, and preparing one restrictive change. Reusable meeting codes, arbitrary URLs and unapproved names are rejected. At most 20 preapproved spaces, selected by the operator after verifying persistent space ownership and eligibility. Read only through the separately confirmed account, including current userinfo subject verification. Preparation is local only, requires an explicit organisation, a current observation no older than five minutes and consent. The ten-minute proposal binds the exact space, account, grant/app fingerprint, selected field, previous projected settings, target, organisation and immutable digest. It requires separate confirmation and current version before apply.

Supported initial targets: config.accessType=RESTRICTED (only invitees join without knocking; admission is still subject to native host controls); config.moderationRestrictions.chatRestriction, reactionRestriction or presentRestriction=HOSTS_ONLY, only when moderation is already ON. Unknown or already-set values, active spaces and unsupported fields cannot produce a proposal. No moderation-mode toggle, privilege expansion, entry-point change, attendance report generation, recording/transcription/smart-notes settings, member mutation, invitations, calendar write, email action or ending conferences. Native Meet retains all other host controls. These are persistent space settings, affecting later conferences that reuse the space; not a setting for one calendar occurrence only.

Apply re-reads the exact resource and checks the projected settings and absence of an active conference before sending a single PATCH to the official fixed HTTPS spaces endpoint, with the precise updateMask and only the selected nested field. No wildcard update. The provider does not document an atomic compare-and-set here, so a race with external changes or conference activation is still possible. Do not claim absolute prevention or full remote-state comparison. A confirmed response and fresh independent GET must match the intended value and other projected fields before marking verified. An ambiguous response or read-back mismatch remains unconfirmed, never automatically retried or rolled back. A later explicit reconciliation reads the current value, recording observed desired/different without claiming the original request caused it. Unknown values leave the receipt unresolved. No further proposal for that space while an attempt is unresolved. Unused proposals may be cancelled locally. At most 100 retained proposals/receipts, six application attempts per hour; no token, raw response, join URL or participant content retained.

WAITHAKA_MEET_HOST_ENABLED=1 and WAITHAKA_MEET_HOST_SPACES (comma-separated immutable resources) are separate runtime controls; default off. Configure the dedicated client via Integrations and confirm the actual eligible account. Do not activate without review and verification of the precise scope, account, space ownership, provider field masks and live read-back in a disposable approved inactive space. A live application can affect participant admission and features; each change needs individual approval in the Portal. No live grant, read, PATCH or meeting change was executed during implementation.

Synthetic database coverage exercises OAuth namespace and scopes, exact provider subject, allowlist, expiry, changed credential, active-space preflight, single-field patch, independent read-back, uncertain response, local cancellation and read-only reconciliation. HTTP fixtures cover private owner access, CSRF and disabled live requests during testing. Combined CI and independent review remain pending. Native host management for other providers, more Meet host actions, event subscriptions, authenticated Teams identity, coding agents, billing reconciliation, expenditure notifications, plan delegation, all live acceptance and production deployment remain open.

Official references:
- https://developers.google.com/workspace/meet/api/reference/rest/v2/spaces/get
- https://developers.google.com/workspace/meet/api/reference/rest/v2/spaces/patch
- https://developers.google.com/workspace/meet/api/guides/meeting-spaces-configuration
- https://developers.google.com/workspace/meet/api/guides/meeting-spaces-overview
