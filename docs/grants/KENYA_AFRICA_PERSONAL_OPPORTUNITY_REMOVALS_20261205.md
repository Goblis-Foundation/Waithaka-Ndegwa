# Removal audit — Kenya/Africa-eligible individual opportunities only

Reviewed: 5 December 2026. Scope: merged Waithaka Ndegwa research sources, not an application or new outreach. **No European-only, ineligible-citizenship, inactive self-funded alternative, domestic business grant or duplicated regional Erasmus scholarship should be selected as a Kenyan individual opportunity.** Retained records may be closed, but must remain *research-only* until official reopening and financial eligibility are confirmed.

| Research batch | Before | Retained | Dropped |
|---|---:|---:|---:|
| Serbia | 8 | 2 | 6 |
| Bosnia and Herzegovina | 11 | 3 | 8 |
| Montenegro | 14 | 1 | 13 |
| North Macedonia | 11 | 1 | 10 |
| Slovenia | 11 | 2 | 9 |
| Croatia | 10 | 2 | 8 |
| Bulgaria | 6 | 0 | 6 |
| Romania | 8 | 5 | 3 |
| Slovakia | 7 | 6 | 1 |
| Czechia | 8 | 5 | 3 |
| Poland | 3 | 2 | 1 |
| Malta | 4 | 1 | 3 |
| Cyprus | 7 | 5 | 2 |
| Hungary | 7 | 5 | 2 |
| Initial European transfer | 18 | 11 | 7 |
| European transfer extension | 45 | 31 | 14 |
| Portugal transfer | 9 | 4 | 5 |
| Greece | 2 | 2 | 0 |
| **Total** | **189** | **88** | **101** |

## Applied controls

- Edited sources now contain only research records with verified candidate scope including Kenya or an applicable African applicant route. 101 nonqualifying or repeated source rows were removed, including the entire Bulgaria personal-screening file, while maintaining research provenance and selected public Kenya-eligible scholarships.
- `app/opportunity_editorial_research.php` now only selects items with explicit `africa_benefit_verified: true`. Absent or false means no editorial selection; it is not an implicit invitation to infer eligibility from host geography.
- The existing nine programme entries in `europe-scholarship-publication-20261205.json` were not automatically deleted: they were already screened for eligible international including Kenyan candidates, subject to current student terms. No live site database readback has been performed yet.
- Closed calls, open-to-Europe-only, ancestry/heritage-only, Kosovo/WB6 citizen-only, region-bound student mobility without an actual Kenya route and non-scholarship self-funded admissions do not belong to Kenya/Africa publication.
- Application forms, Gmail accounts, member data, payment systems, publishing approval state and sponsored content were not altered. No successful deployment or removal from an independent live database is implied by this code change.

## Publication provenance safeguard

Four removed alternate or restricted award routes remain in the separate `publication_provenance_only` arrays of the original Slovenia, Bosnia and Montenegro source files. They are not items or selectable leads, are explicitly marked unverified for Africa benefit and non-selectable, and preserve the original source evidence for already reviewed FloodRISK, i-MESC, EU4M and WINTOUR publications. The scholarship importer reads these only when checking the exact known related identity and still requires the same canonical programme. No alternative award is published separately. This keeps the 88 eligible source rows distinct from historical evidence and prevents the deployment hook from failing after research pruning.
