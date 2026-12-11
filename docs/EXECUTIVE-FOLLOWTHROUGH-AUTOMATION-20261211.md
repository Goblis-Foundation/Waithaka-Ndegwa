# Executive follow-through and no-loss automation — 11 December 2026

## Implemented
- Private Commitments & deadlines workspace at /write/followups. Organisation-filtered manual obligations and reviewed agreed meeting actions. New agreed actions and previously reviewed records being replaced are captured in the same local database transaction as the meeting review, with encrypted durable records and stable source identity. Historical current reviewed records can be backfilled through reconciliation. No claim that deleted or overwritten historical source revisions can be reconstructed.
- Preserve original deadlines and captured timezones, source revision and semantic action digest. Changed or removed actions remain open with a source-change warning. Reviewed proposals stay decision exceptions, not automatic promises. Date-only commitments are due through the local calendar date; overdue status is not completion. Explicit completion, supersession, cancellation or reopening requires current version and recorded reason. No guessed dates or recipients.
- Existing programme activity, uncertain calendar export, booking decision, calendar freshness, document interpretation and meeting review exceptions are linked to the authoritative source. Other source workspaces remain linked but not yet scanned. Read errors and incomplete coverage are exposed, not represented as successful zero counts.
- Existing enabled planner worker runs bounded local reconciliation and exception scan every 15 minutes. Optional daily generic device briefing defaults off; owner may enable it in the workspace. Default time 07:00 in selected planner timezone. Uses existing notification opt-in, devices and quiet hours. Persist a daily receipt before sending; do not blindly replay ambiguous signals. Provider acceptance is not confirmed human receipt. Dashboard remains the persistent record. No new email, invitations, provider writes or automatic AI calls.
- Existing 20/10 minute activity reminders remain unchanged. No paid external scheduler or workflow SaaS introduced.

## Research-backed future orchestration
- Use atomic source/outbox writes, idempotent event consumers and a durable operation state machine. Record source version, actor, destination grant, attempt, provider receipt and verified outcome. Never treat elapsed time or job submission as success.
- Combine provider webhooks/change notifications with persisted incremental sync cursors and periodic reconciliation; renew subscriptions; detect missing notifications, expired cursors, throttling, revocations, deletions and partial pages. Do not assume a notification means data is current.
- Schedule recurring local rules independently of provider availability; use bounded retries with backoff, visible exception queues, manual reconciliation for ambiguous external writes, and durable completion evidence. Separate reminder policy from business due date.
- Next source adapters: enquiries and correspondence follow-up, opportunity/application deadlines, publishing and payment exceptions, verified institutional milestones and project dependencies. Maintain source-owned entity permissions and an explicit separate review for any institutional mailbox write; replies, forwards and acknowledgements remain manual. No auto-email.
- Next UX: daily/weekly executive briefs from authorised sources, workload and priority management, per-project recurrence/dependencies, general source-linked action proposals and approved local action execution, unified search, conversational AI. Keep actual production, worker, device and provider acceptance independent.

## References
- https://docs.aws.amazon.com/prescriptive-guidance/latest/cloud-design-patterns/transactional-outbox.html
- https://developers.google.com/workspace/calendar/api/guides/sync
- https://learn.microsoft.com/en-us/graph/delta-query-overview
- https://learn.microsoft.com/en-us/graph/change-notifications-lifecycle-events
- https://learn.microsoft.com/en-us/graph/change-notifications-delivery-webhooks

All 14 existing open historical workstreams remain in their source issues. No source-system data, mailbox, external calendar, provider grant, actual notification or payment is changed by the release candidate fixtures. Exact-head CI, production deployment and real worker/device acceptance are mandatory.
