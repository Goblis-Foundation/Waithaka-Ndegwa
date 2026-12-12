# Rolling release health convergence — 12 December 2026

## Observed failure

Production run 48940516514 for merged #416 completed application validation successfully but stopped before the version-only rolling deployment: the existing environment was initially reported Ready/Green on the existing version; the later preflight guard failed. The public continuity monitor recorded zero faulty samples. The log does not establish whether later health, version, or both changed. Do not infer an outage or a root cause beyond the recorded failed precondition.

The preceding guard used a single later health/version observation and did not require the status field in that final comparison. Earlier wait_environment_ready checked Ready without Green. This candidate improves the routine-release precondition without weakening the post-deployment exact-version gate.

## Proposed change

- Before reading or changing deployment policy, and again immediately before the version-only release, pin the existing environment name and version and require two consecutive Ready/Green samples.
- At most 20 samples per check, separated by 15 seconds. Updating or non-Green resets consecutive readiness. Unexpected state, unknown health, missing identity or changed application version stops immediately. Persistent non-readiness fails closed. Never adopt a different version or retry a deployment automatically.
- Keep the existing RollingWithAdditionalBatch policy, batch size 1, existing minimum/maximum capacity, protected public-route monitor, exact release version, mail and worker configuration and all other reviewed safeguards. No new infrastructure, IAM grants, configuration overrides, DNS writes or policy changes beyond the existing deployment path.
- A successful preflight is not a successful release. Retain independent post-deployment acceptance, actual health and public availability evidence.

## Validation and operational acceptance

Offline shell-fixture regression tests exercise transient Yellow/Updating, two consecutive exact-version Ready/Green samples, unexpected version/environment, terminated/unavailable state and persistent non-ready health. They also verify both preflight call sites bracket the policy check and precede the release. Exact-head CI, protected deployment, live public-route and exact revision checks remain required.

Related issue #287 (operational recovery, alert delivery, expiry and cost assurance). No production repair, restore or capacity change is certified by this candidate. The previous release failure remains in the historical register until a successor's exact live acceptance is verified.
