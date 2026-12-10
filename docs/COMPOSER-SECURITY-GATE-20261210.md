# Composer security release gate — 10 December 2026

Production run [48578967898](https://github.com/Goblis-Foundation/Waithaka-Ndegwa/actions/runs/48578967898) blocked the new implementation-register release at the locked-dependency audit. Existing locked Guzzle 8.3.0 was reported against five advisories, including GHSA-q8xj-qg45-4pvq (the highest affected 8.x upper bound is below 8.6.4). This is not an application test failure.

The candidate resolves Guzzle 8.6.4 and its required Guzzle Promises 3.2.0 using Composer, pins its upstream [release tag](https://github.com/guzzle/guzzle/tree/8.6.4) commit f2ac974d8335478af49fe4a1dc201e5a338b990d, checks unchanged package inventory and unrelated lock records, and requires a clean Composer audit. The dependency constraint in composer.json and the AWS SDK dependency remain unchanged. No advisory exclusion, disabled audit, forced deployment or new paid service. Full application/browser/security CI and protected production deployment remain required; the previously verified production revision stays live until the fix is accepted.

The temporary branch-specific resolver workflow must be removed from the candidate before merging; its immutable run remains evidence of the Composer-generated lock.
 
The initial resolver run 48579493170 correctly refused the single-package update because Guzzle 8.6.4 requires Promises ^3.2. The revised resolver pins only Promises 3.2.0 at upstream commit a201cc78db93065f891278f86eaeaa1c97c5a158 alongside the reviewed Guzzle patch; all unrelated packages remain locked. No unrestricted dependency update is allowed.

The second resolver 48579724943 correctly refused the partial update because Guzzle 8.6.4 also requires PSR-7 ^3.6.1. The exact upstream composer.json for Guzzle 8.6.4, Promises 3.2.0 and PSR-7 3.6.1 was independently read. All other runtime requirements are satisfied by the existing lock. Pin PSR-7 3.6.1 to its official tag commit 6f23394b2526b93712bd77d2036243304c90beaa. The sole allowed package changes are now Guzzle, Promises and PSR-7; unchanged unrelated packages, clean audit and final CI remain mandatory.
