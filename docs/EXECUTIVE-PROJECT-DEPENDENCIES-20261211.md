# Executive projects and dependency tracking — 11 December 2026

This release extends the private commitment register (#404) without replacing the source records.

## Implemented
- Owner-private encrypted project aggregates, organisation context, objective, responsible-person label, target date and captured timezone. Limits: 50 retained projects, 60 milestones per project, 1,000 milestones per owner and 750 KB per aggregate.
- Versioned milestone titles, responsible-person labels, due dates, existing same-owner/same-organisation commitment and programme links, and explicit prerequisites. Duplicate creation requests retain the original record.
- Dependency cycle, self-reference and missing-prerequisite rejection. Completion/start require the complete prerequisite chain. Cancelled prerequisites do not satisfy dependencies. Reopening an ancestor exposes blocked downstream work while retaining previous evidence.
- Explicit completion, cancellation, reopening and project hold decisions. Project closure requires every milestone explicitly resolved; completion requires at least one completed milestone and satisfied chains for all completed milestones. Changes preserve previous values and evidence. No auto-deletion or inferred completion.
- Exact commitment deep links, project/portfolio navigation, and read-only exception projection for blocked, overdue, due soon, undated and changed-source milestones. The existing bounded follow-up scan includes these exceptions; no new polling or external provider dependency.
- Source revisions remain visible. Editing a link records the current source revision only; changing a project does not change its linked source and source completion does not complete project milestones. Existing mail rules and calendar protections remain unchanged.
- Synthetic isolated database and HTTP tests cover idempotency, owner and entity isolation, stale writes, cycles, transitive blocking, cancellation, reopening, completion evidence, source independence and route access.

## Remaining boundaries
A responsibility label is not a shared account grant or a delegated notification. Cross-entity sharing, team assignment permissions, recurring project templates, workload balancing, dependency-aware automatic scheduling, AI project proposals and institutional source adapters remain outstanding. Actual production deployment and real device briefing acceptance are separate from synthetic CI. No provider call, mailbox write, actual notification, project assignment to a third party or source-system mutation is made by this candidate. Do not claim the historical source records are exhaustive.
