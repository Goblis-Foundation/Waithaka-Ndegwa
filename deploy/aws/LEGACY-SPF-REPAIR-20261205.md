# Personal-domain legacy SPF repair — issue #209

## Verified on 16 December 2026

The owner confirmed that Google Workspace sends all outbound mail for the domain, including website notifications and newsletters. [Run 49756299227](https://github.com/Goblis-Foundation/Waithaka-Ndegwa/actions/runs/49756299227) checked the deployed Google relay, applied the exact change and verified `v=spf1 include:_spf.google.com ~all` at all four authoritative nameservers. The four unrelated TXT values, including Anthropic verification, the 3,600-second TTL and Google MX stayed intact. Issue #209 closed.

Scheduled and main-branch checks use `--expect-google-only`. They fail if the legacy policy reappears or the Google relay cannot be confirmed. They never write DNS or send mail. Investigate a changed sender before considering a new policy. A manual plan remains available for diagnosis. A manual repair still needs an explicit confirmation and all the original checks. The monitoring flag and apply mode are mutually exclusive.

The DNS operation sent no email. Inbox placement, message authentication and the Claude organisation dashboard require separate evidence.

## Original migration review

The existing Google mail-DNS setup preserved the legacy HostGator include and added Google Workspace. The website's configured SMTP route is Google Workspace relay; Microsoft domain verification is additive and does not itself establish Microsoft mail delivery. Neither source-code inspection nor Google MX proves that every other service or mailbox owner has stopped using the legacy outbound sender.

This release prepares an exact, **read-only by default** repair for the recorded legacy SPF:
`v=spf1 a mx include:websitewelcome.com include:_spf.google.com ~all`
to
`v=spf1 include:_spf.google.com ~all`.

The main-branch workflow performs an authenticated read-only plan and compares every authoritative DNS server with the actual public hosted zone. An unexpected SPF, MX, authority, routed record or concurrent change fails closed. The mutation uses an exact DELETE/CREATE compare-and-swap and preserves the apex TXT TTL, other TXT values, MX, DKIM and unrelated records. It then verifies the exact result in Route 53 and at each authoritative server.

**No live SPF change is authorized by merging this preparation.** Apply only after the owner confirms all domain-wide outbound senders and that Google Workspace is the only authorized sender, using the manual Waithaka legacy SPF review workflow, mode `apply`, with the exact confirmation phrase. If any other service sends directly, retain the issue and prepare an appropriately reviewed SPF policy instead. The legacy setup script fails closed against unexpected SPF rather than downgrading a repaired record; review its future compatibility separately before running it again.

No message, SMTP activation, mailbox write, DKIM activation or delivery is performed. Post-change mail authentication and inbox delivery must be verified independently through a separately approved controlled test.

## Prevent future regression in the historical setup workflow

The Google Workspace mail-DNS helper previously recognized only its historical legacy records and could recreate the 11-lookup additive policy on an old migration snapshot. The revised helper recognizes the exact corrected Google-only policy and the unresolved legacy additive policy without editing either. Old pre-Google, unknown, routed and multiple SPF records fail closed. It can propose only a CREATE for the exact reviewed DKIM record; existing differing or routed DKIM records fail closed. The main-branch push is read-only, pull requests run offline fixtures only, and a future manual DKIM-only write requires its own exact confirmation. The separate legacy SPF repair remains the exclusive owner of SPF changes, still requiring confirmed domain-wide outbound sender inventory. No live sender approval or SPF correction is inferred. A successful DKIM check is not SPF health or inbox-delivery evidence.

## 10 December 2026 — production website sender evidence

The owner authorized continued implementation. The prior authoritative read-only review 48603224832 still showed the legacy SPF and Google MX. Add an independent read-only, allowlisted Elastic Beanstalk production settings query for the website's current transport, sender domain and exact reviewed Google relay/TLS configuration. The report publishes only categorical state and a safe reason; no usernames, credentials, addresses, raw settings or message content. A successful website Google-relay observation is one sender, not proof of every domain-wide sender. The exact separate owner confirmation of the sender inventory remains mandatory; an apply with a pending change fails closed if the website transport is unknown or non-Google. No DNS or mail write occurs from the read-only scheduled run. Current implementation and source control do not establish live sender inventory until the protected mainline workflow executes.
