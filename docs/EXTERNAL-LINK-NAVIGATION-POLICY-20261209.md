# External-link navigation policy — 9 December 2026

## Owner instruction

All external website links, including opportunity application links, official funding and institutional sources, research references, partner destinations and external social destinations, open in a new browser tab. The destination is preserved and the visitor's Waithaka Ndegwa page remains available in its original tab.

## Behaviour

- Absolute HTTP and HTTPS links to a different host open with `target="_blank"`.
- Every external new-tab link carries both `rel="noopener noreferrer"`. Existing relationship tokens such as `sponsored`, `nofollow` and `ugc` are retained; `opener` is removed.
- Same-site absolute links (including every hostname in the configured `allowed_hosts` list, currently the `www` and apex forms of `waithakandegwa.com` and `waithakandegwa.co.ke`), relative paths and fragment links remain in the current tab.
- Internal links are not allowed to force a new tab, even if an old content record or template included `target="_blank"`.
- `mailto:` and other non-HTTP actions are not treated as browser destinations and do not receive a new-tab target.
- A `base[target]` attribute is removed so it cannot silently force all relative links into a new context.
- Form targets and form submission behaviour are unchanged. This policy applies to anchors and image-map areas, not payment, OAuth, upload or other form targets.

## Implementation boundary

The rule is applied to final rendered HTML through the shared public renderer, authenticated Writer renderer and private article-preview renderer. It therefore covers static templates, opportunity listings and detail pages, article bodies, saved editorial content, cards, source lists and dynamically rendered external URLs without requiring client-side JavaScript.

Email HTML is outside this website-rendering policy. Existing approved editorial snapshots, source URLs, application destinations, tracking parameters and attribution records are not rewritten.

## Regression and release acceptance

- PHP security unit tests cover relative, fragment, canonical absolute, apex alias, external, protocol-relative, mailto, area-map and form-target cases; repeated processing must be idempotent.
- Isolated HTTP tests verify external links in an actual published article and the privacy-protected public forms.
- The opportunity browser suite verifies every official application destination opens in a protected new tab and that internal links stay in the current tab.
- The public browser and read-only presentation audits reject unsafe external links and internal links that force another browser context.

## Supersession

This instruction supersedes the 5 December 2026 same-tab default for **website links only**. The historical instruction and its release evidence remain preserved. Privacy headers, no-index routes, analytics suppression, forms, token workflows and private account actions are not relaxed by this navigation change.
