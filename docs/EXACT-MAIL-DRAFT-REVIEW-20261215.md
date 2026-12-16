# Exact private Gmail draft review — 15 December 2026

Continues #446, #393 and the owner-approved Global Seamless Experience Roadmap. The private mailbox previously accepted the compose form as the create action. It now has a separate read-only preview and an explicit exact-content confirmation before the existing Gmail draft endpoint can be called.

- Preview resolves the selected confirmed sender, validates recipient, subject, body and greeting, and displays the plain-text equivalent of the generated branded HTML without remote image retrieval. No provider request, draft creation, sending, label changes or reply.
- A short-lived HMAC receipt binds the owner, selected connection/resource, sender, recipient, subject, greeting, message, generated HTML and fresh request nonce. The server validates the same fields and exact rendering again, requires a separate confirmation, and retains the existing idempotent uncertain-result handling. No draft body or secret is stored by the new review layer.
- The two explicitly protected institutional mailboxes require a separate new-outreach declaration and reject obvious reply/forward subjects. No thread ID is sent; acknowledgements and other reply/forward content remain the owner's responsibility. The declaration is not automatic semantic classification.
- No actual mailbox write or provider test performed. Existing booking, service and newsletter flows are unchanged and their independent provider approval gates remain open. Synthetic regression only; owner UI/runtime acceptance remains pending.
