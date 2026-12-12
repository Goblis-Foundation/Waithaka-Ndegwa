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
