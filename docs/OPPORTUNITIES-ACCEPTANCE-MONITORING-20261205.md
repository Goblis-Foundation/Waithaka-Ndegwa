# Restored Opportunities acceptance monitoring

The existing daily anonymous browser sentinel now covers the Opportunities landing page, African country index, Kenya applicant page, jobs and volunteering, and both intake forms across four viewport sizes (64 total page/viewport probes). It checks the exact local destination, critical navigation, public intake fields and CSRF, noindex where appropriate, responsive overflow, landmarks and automated WCAG A/AA rules. The post-deployment HTTP audit additionally checks the Kenya page and exact restored opportunity destinations.

These are read-only synthetic browser checks: no submission, login, email, charge, application or posting. Existing provider actions remain unchanged. They do not replace actual phone/tablet, assistive-technology, real-user performance or private owner acceptance. Any failed live check remains evidence, not a claim of completion.

## Initial production findings

Run 47515583557 passed 63 of 64 checks with no reported axe violations. The 768px country-directory overflow was retained as a failure; PR #230 corrects its cause and passed premerge checks. This monitor must independently pass on the deployed correction. Failures now print bounded diagnostic details in the workflow log, as well as the retained screenshots and report. No acceptance criterion is removed.

## Predeployment regression coverage

Render the actual Opportunities landing, African country index and Kenya eligibility view as isolated PHP browser fixtures. Add the exact 768px failure width to sitewide responsive tests, explicitly measure the country hero child against its container, and require HTTP 200 before any accessibility scan. The earlier accessibility list referenced an Opportunities fixture that was not emitted; a missing fixture must never be interpreted as a passing accessibility scan. All fixtures use synthetic empty or availability-only data, no live writes or submissions.
