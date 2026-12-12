# Executive AI Operations Centre

Owner-only at /write/ai. It is a private, explicitly selected text inference centre, not a replacement for native projects, tenant search, or external action permissions.

## Activation

Default: no provider enabled. Set WAITHAKA_EXECUTIVE_AI_PROVIDERS to a comma-separated list of explicitly approved providers, using the runtime's secret configuration. Never commit keys. Existing OpenAI and Gemini integration settings are reused. For Anthropic set WAITHAKA_ANTHROPIC_API_KEY and WAITHAKA_ANTHROPIC_MODEL to an approved Messages model. For Microsoft Foundry set WAITHAKA_FOUNDRY_RESOURCE (resource name, not URL), WAITHAKA_FOUNDRY_API_KEY and WAITHAKA_FOUNDRY_MODEL (deployment supporting Responses API). For AWS Bedrock set WAITHAKA_BEDROCK_REGION and WAITHAKA_BEDROCK_MODEL; grant the runtime role only the approved model inference permissions. Verify model access, pricing, limits, region and data-processing policies before enabling each adapter. No billing resources or IAM changes are made by this release.

Each request requires the owner to select one entity, task, provider and exact source text and explicitly consent. Maximum six attempts per hour and 24 per day; maximum 1,800 output tokens requested. Attempt metadata is retained without source or result. No retries, fallback, multi-provider fan-out or external action tools. Review the result manually before creating tasks or performing other actions. An ambiguous inference attempt is not evidence of a completed response. Provider-side data handling and charges remain subject to the respective account and contract.

## Separate workstreams

Native ChatGPT projects, Claude projects, Gemini Workspace access and Microsoft 365 Copilot tenant data are not imported by inference credentials. Retain original workspaces and use authorised connectors and tenant-specific grants. Microsoft Foundry inference is not Microsoft 365 Copilot access. Bedrock and Claude direct may provide overlapping model capabilities. Enterprise retrieval, documents, voice, meetings, scheduled multi-step execution, cost accounting and scoped action approvals need additional separately tested integration work; do not infer access from the provider status.

## Acceptance

Run php tests/run.php --unit and the complete CI matrix. Verify owner-only route, no-store headers, CSRF, explicit request confirmation, selected text isolation, disabled provider behaviour and safe completed output. Use approved synthetic text for a separate live test only after the credential/model/permission and spending checks. Never expose API credentials, provider error bodies, or cross-entity records. A successful synthetic test is not proof of native workspace access.

## Project-linked review
Open an owner-private project and select **Review project with AI** to preview its exact saved revision locally. The projection includes the title, context, objective, dates, milestone states and prerequisite references. It excludes personal responsibility labels, linked source content, internal IDs in the text, and decision history. The selected text is editable; no provider call occurs until a separate inference submission with consent. If the project changes or its context is mismatched, refresh the preview before submitting. Oversized projects fail closed rather than silently truncating the source. The attempt receipt retains only the project identifier and revision in addition to existing metadata. The project itself is not modified.

## OpenAI-led implementation and independent Claude audit
OpenAI remains the lead implementation and coding provider. Each local project offers **Lead coding with OpenAI** and **Independent audit with Claude**. The coding entry selects OpenAI and the technical planning task; the audit entry selects Anthropic and a separate independent audit task. Gemini, Microsoft Foundry and AWS Bedrock remain available for specialist assistance. Add the exact repository/revision, requirements, supplied diff, acceptance tests, evidence and constraints. No inference or automatic fallback occurs until consent and configured provider access.

A retained OpenAI suggestion offers **Audit this OpenAI work with Claude**. The exact saved source, its revision and the current project context are previewed locally; the owner reviews or redacts the selected text and explicitly authorizes the separate Anthropic request. The receipt retains the original suggestion identifier and digest as provenance, not a guarantee that all source content was submitted or verified. A linked audit cannot switch to OpenAI or change its audit task. Historical project revisions remain identifiable. Oversized previews fail closed without truncating the source.

An exact completed response can be saved with separate confirmation. The inference receipt binds its normalized output digest, provider, entity, source project revision and optional original audit source. The retained encrypted review is immutable and idempotent, displayed as unverified analysis (historical if the project changed). The aggregate is limited to 20 reviews and 500 KB; it never silently evicts retained history or changes milestones.

These text adapters do not execute Codex or Claude Code, read repository files, modify code, run tests, commit or deploy. For actual development use authorized OpenAI coding tools as lead and an independent Claude Code/Agent SDK environment as reviewer. Bind each run to the approved repository and exact revision; use restricted credentials, disposable worktrees, explicit budget and time limits, no production or mailbox credentials, and evidence-based diff and CI review. Do not expose a web-server shell or grant automatic merge authority. Installation, actual execution and remote session control require independent runtime acceptance.


## Audit remediation and no-drop follow-through

For a retained Claude independent audit, select **Accept a finding as a remediation milestone**. Copy an exact excerpt of the saved audit, enter the corrective work, assess its severity, and optionally assign a private responsibility label and target date. Confirm the decision. The server verifies owner, project, entity, source revision and output digest; it rejects fabricated excerpts, stale project revisions and cross-project references. An exact repeated excerpt is idempotent. Changed content cannot create a duplicate milestone for the same excerpt.

The authoritative project milestone stores its original audit provenance alongside its own state and history. Accepted high/critical findings appear in the existing deadline and exception queue even before their due date; they remain open until explicitly resolved. Project closure still requires resolved milestones. Completing a milestone requires decision evidence but never establishes that an external deployment occurred. No inference, repository write, calendar event, assignment message or mailbox action is triggered by accepting a finding. The original AI review remains unchanged. Existing source-link and milestone dependency protections continue to apply.
