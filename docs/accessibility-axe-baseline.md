# Automated accessibility baseline

The first run against a seeded development stack generates the initial
baseline counts. No route scans have been run yet, so the counts are pending
and do not imply zero violations.

| Success criterion | Baseline violations |
| --- | ---: |
| WCAG 2.0 A and AA | Pending first seeded run |
| WCAG 2.1 A and AA | Pending first seeded run |
| WCAG 2.2 A and AA | Pending first seeded run |

The test allowlist is `frontend/tests/a11y/baseline.json`. Populate it only
from an actual scan, using `route|viewport-width|theme|axe-rule-id` entries.
The allowlist ratchets by failing on any violation not already present.
