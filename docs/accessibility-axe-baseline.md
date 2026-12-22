# Automated accessibility baseline

Recorded on 2026-12-22 against the seeded screenshot demo workspace with axe-core
(tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`). The suite scans 12 routes
(login, register, dashboard, monitorings list and creation, incidents, status pages,
maintenance, teams, profile, admin, public status) at 1280 px and 390 px width in light
and dark color scheme: 48 scans.

21 route/viewport/theme/rule combinations are allowed in
`frontend/tests/a11y/baseline.json`. By rule:

| axe rule | Combinations |
| --- | ---: |
| `color-contrast` | 5 |
| `label-content-name-mismatch` | 16 |

| WCAG success criterion | Rules | Combinations |
| --- | --- | ---: |
| 1.4.3 Contrast (Minimum) | `color-contrast` | 5 |
| 2.5.3 Label in Name | `label-content-name-mismatch` | 16 |

The allowlist ratchets: any violation not listed fails the suite, and entries must be
removed as fixes land. Automated checks do not replace keyboard, screen reader (VoiceOver
is not yet tested), zoom, reflow or text-spacing review.

To regenerate the allowlist after fixing findings, run the suite with
`A11Y_UPDATE_BASELINE=1` and review the diff; it must only shrink.
