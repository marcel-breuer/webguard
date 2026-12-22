# Automated accessibility baseline

Recorded on 2026-12-22 against the seeded screenshot demo workspace with axe-core
(tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`). The suite scans 12 routes
(login, register, dashboard, monitorings list and creation, incidents, status pages,
maintenance, teams, profile, admin and a public status page) at 1280 px and 390 px width in
light and dark color scheme: 48 scans. Transitions and animations are disabled during the
scan so that mid-transition colors are not measured.

The first scan found 21 route/viewport/theme/rule combinations (`label-content-name-mismatch`
on the search button, notifications link, profile menu and monitoring list links, and
`color-contrast` on the register form and on the framework health page that the earlier
`/status` route pointed at). They are fixed, and `frontend/tests/a11y/baseline.json` is now
empty: any new violation fails the suite.

Automated checks do not replace keyboard, screen reader (VoiceOver is not yet tested), zoom,
reflow or text-spacing review.

To regenerate the allowlist after changes, run the suite with `A11Y_UPDATE_BASELINE=1` and
review the diff; it must only shrink.
