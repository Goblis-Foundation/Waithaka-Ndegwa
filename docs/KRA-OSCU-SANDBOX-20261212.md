# Direct KRA OSCU sandbox reference-data foundation — 12 December 2026

Related to #438 and commercial release #437. Official KRA integration page: https://www.kra.go.ke/business/etims-electronic-tax-invoice-management-system/learn-about-etims/etims-system-to-system-integration . OSCU specification v2.0: https://www.kra.go.ke/images/publications/OSCU_Specification_Document_v2.0.pdf (sections 1.2, 3.3.2.1, 3.3.3.1). Official onboarding guide: https://www.kra.go.ke/images/publications/OSCU_VSCU_Step-by-Step_Guide-on-how-to-sign-up.pdf . Do not reproduce the specification or rely on its historical sample values as current fiscal classifications.

This is a separately reviewed, CLI-only reference-data probe for an isolated, already-provisioned OSCU sandbox. The API specification and onboarding guide differ on the path prefix. Require an explicit KRA-confirmed endpoint profile (spec-v2 or onboarding-guide); never try alternative routes automatically. Exactly two reference-data operations are permitted, on the fixed sandbox host. No production host, customer lookup, device initialization, sale, credit note, fiscal receipt, payment, tax filing, automatic worker or browser login is enabled. Transport requires HTTPS verification, bounded response, bounded time, no redirects or retries. The receipt is structural metadata only and omits raw response, messages and secrets. A successful probe does not establish classification completeness, taxpayer certification or production activation.

## Restricted operator acceptance

Use an isolated sandbox runtime, not the public application or the production worker. Obtain the actual KRA-approved test taxpayer, branch and communication key through the official onboarding route. Inject secrets privately through the approved secrets facility; do not put them in GitHub, shell arguments, history, logs or public PHP. Confirm the exact route prefix with KRA and isolate access from production credentials.

Required environment names: WN_KRA_OSCU_SANDBOX_ENABLED=1, WN_KRA_OSCU_SANDBOX_SCOPE_CONFIRMED=1, WN_KRA_OSCU_SANDBOX_ENDPOINT_PROFILE (spec-v2 or onboarding-guide), WN_KRA_OSCU_SANDBOX_PIN, WN_KRA_OSCU_SANDBOX_BRANCH, WN_KRA_OSCU_SANDBOX_KEY. Run only after the exact sandbox scope is authorized:

    php bin/kra-oscu-sandbox.php --confirm-sandbox-reference-only codes YYYYMMDDhhmmss
    php bin/kra-oscu-sandbox.php --confirm-sandbox-reference-only classifications YYYYMMDDhhmmss

Use an appropriate confirmed cursor; sample commands contain placeholders. Test synthetic behavior via php tests/kra_oscu_sandbox_unit.php; mock transport does not contact KRA. Actual sandbox execution, private receipt recording, validated reference-catalog retention, tax/unit/item mapping, fiscal-intent ledger, idempotency, uncertain-response recovery, fiscal signature verification, certification and production acceptance remain separately gated in #438. No actual request or credentials have been supplied by this change. Do not add a production fallback or interpret the old example tax rates as current rates.
