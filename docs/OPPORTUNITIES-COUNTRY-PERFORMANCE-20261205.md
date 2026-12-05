# Country directory tablet and performance correction

The expanded 5 December 2026 production browser audit (run 47515583557) passed 63/64 page/viewport combinations with zero axe rules reported. The country directory at 768 px failed with an 881 px document width and a captured screenshot showing clipped hero text. Its single child inherited the two-column hero's non-shrinking last-child rule. Make only a distinct second child non-shrinking, and allow the first/single child to fit its available width.

The same probe measured a 5732 ms tablet TTFB, and the country index previously loaded and filtered the published opportunity catalogue for every African country twice. Use one request-local current personal catalogue snapshot for both availability and indexability; retain the direct-match and two-current-listing indexability threshold. The country page and private coverage ledger also avoid redundant reads. No cross-request cache, persistent data change, new listings, external actions, or relaxed publication rules are introduced.

The existing live audit must be rerun after deployment. These are synthetic results, not physical-device accessibility certification or verified field performance improvement.
