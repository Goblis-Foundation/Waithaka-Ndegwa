# Personal-domain legacy SPF repair — issue #209

The existing Google mail-DNS setup preserved the legacy HostGator include and added Google Workspace. The website's configured SMTP route is Google Workspace relay; Microsoft domain verification is additive and does not itself establish Microsoft mail delivery. Neither source-code inspection nor Google MX proves that every other service or mailbox owner has stopped using the legacy outbound sender.

This release prepares an exact, **read-only by default** repair for the recorded legacy SPF:
`v=spf1 a mx include:websitewelcome.com include:_spf.google.com ~all`
to
`v=spf1 include:_spf.google.com ~all`.

The main-branch workflow performs an authenticated read-only plan and compares every authoritative DNS server with the actual public hosted zone. An unexpected SPF, MX, authority, routed record or concurrent change fails closed. The mutation uses an exact DELETE/CREATE compare-and-swap and preserves the apex TXT TTL, other TXT values, MX, DKIM and unrelated records. It then verifies the exact result in Route 53 and at each authoritative server.

**No live SPF change is authorized by merging this preparation.** Apply only after the owner confirms all domain-wide outbound senders and that Google Workspace is the only authorized sender, using the manual Waithaka legacy SPF review workflow, mode `apply`, with the exact confirmation phrase. If any other service sends directly, retain the issue and prepare an appropriately reviewed SPF policy instead. The legacy setup script fails closed against unexpected SPF rather than downgrading a repaired record; review its future compatibility separately before running it again.

No message, SMTP activation, mailbox write, DKIM activation or delivery is performed. Post-change mail authentication and inbox delivery must be verified independently through a separately approved controlled test.
