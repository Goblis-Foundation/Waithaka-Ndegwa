# Legacy opportunity scope holds — 5 December 2026

The personal directory is limited to opportunities where a natural person has an eligible direct application route. This release adds a narrow exact-round visibility hold for nine older curated records whose source evidence instead describes organisational, venture, or group eligibility. It leaves all existing database records, provenance, source content, deadlines and private editorial workflows intact.

| Exact record | Scope evidence | Original source |
|---|---|---|
| `eu-arcx-africa-regional-centres-excellence-2026` | Institutional consortium call; no personal direct route. | [Provider](https://international-partnerships.ec.europa.eu/policies/programming/programmes/africa-regional-centres-excellence-programme-arcx_en) |
| `oceanhub-africa-accelerator-cohort-8-2027` | Revenue-generating blue-economy venture programme. | [Provider](https://oceanhub.africa/we-support/acceleration-program/) |
| `octopus-african-energy-entrepreneurship-awards-2026` | Startup-company eligibility and prizes intended for winning businesses; hold any separate concept-stage personal pathway until verified. | [Provider](https://www.octopusenergygeneration.com/african-entrepreneurship-2026-terms-and-conditions/) |
| `tanzania-ict-startup-wezesha-fund-2026-2027` | Business registration and lending eligibility required. | [Provider](https://jamiihunt.mawasiliano.go.tz/programs/7aca7f05-3132-4ca0-bd7f-cb3550c5e43e) |
| `tanzania-costech-innovation-credit-guarantee-2026` | Registered business entity and commercial credit assessment required. | [Provider](https://cgs.costech.or.tz/) |
| `kenya-uwezo-fund-enterprise-loans-2026` | Registered groups and group bank accounts required. | [Provider](https://www.uwezo.go.ke/node/213) |
| `ifad-crisis-response-farmers-organisations-2026` | The lead applicant must be a registered qualifying non-profit farmers organisation with prior IFAD grant history. | [Provider](https://www.ifad.org/ar/w/calls-for-proposal/supporting-farmers-organizations-to-deliver-rapid-crisis-response-and-strengthen-rural-resilience) |
| `global-eba-fund-medium-grants-2026` | Lead applicant is a legally recognised organisation under the original medium-grant call; the deadline passed in November 2026. | [Provider](https://globalebafund.org/medium-size-grants/) |
| `drk-foundation-social-enterprise-funding` | The grant or investment goes to an impact-first organisation or qualifying fiscally sponsored initiative rather than a personal award. | [Provider](https://www.drkfoundation.org/apply/overview/) |

The OceanHub programme and Octopus award terms were checked against their official live pages. ArcX, Tanzania Wezesha, COSTECH and Uwezo rely on the previously reviewed source-controlled records; their original provider links are retained for rechecking. On the second review, IFAD's official call confirmed the registered farmers-organisation requirement and the extended 27 November deadline. DRK's overview confirms funding of portfolio organisations and the Global EbA original source-controlled record specifies an organisation as lead applicant; the current medium-grant page confirms the November close. No live application or award is inferred. This is a classification safeguard, not a new live application verification. Octopus's terms contain a business-concept clause; do not assert a personal award route unless independently verified. Exact-round scope holds supersede legacy heuristic visibility even if a stale generic person approval exists. A later round must be reviewed separately.

## Acceptance
- Run existing opportunity country unit tests; verify all nine exclusions and continued access to genuine individual founder funding and scholarships.
- After production deployment, verify the exact held pages are not publicly discoverable in main catalogue, country pages, search, sitemap and direct routes; do not infer success from merge alone.
- Confirm corresponding enterprise/group opportunities on Ubunifu's catalogue and preserve source ownership there. OceanHub was observed in Ubunifu's current public listing; no cross-site publication or deletion is claimed here.
- A broader legacy audit remains necessary for mixed founder/team calls, including timbuktoo and business accelerators. Do not automatically suppress genuinely person-eligible programmes based solely on titles.
- No social publishing, email, provider application, payment, DNS or infrastructure actions.

