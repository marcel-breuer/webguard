# UX Baseline: Operations-First WebGuard UI

This document records the repository-grounded baseline for issue [#442](https://github.com/marcel-breuer/webguard/issues/442), which is the research prerequisite for the UI epic [#441](https://github.com/marcel-breuer/webguard/issues/441). The measurements capture the pre-change state used to choose the first #441 implementation slice; subsequent implementation PRs may reduce the friction described here.

## Scope and method

The original baseline was completed on 2026-07-17 as a scripted internal walkthrough of the authenticated WebGuard surface. It was re-audited against the current SvelteKit source for issue #1230 on 2026-12-21. The desktop reference is a viewport at least 640px wide; the mobile reference is the `<640px` responsive branch, represented by a 390px-wide viewport.

This is not user telemetry and does not claim observed behaviour from external participants. Route transitions, visible action counts, and additional disclosure steps below are repeatable source-based measurements. Real-user sessions should be added before committing to a larger visual redesign.

## Task map and baseline measurements

The counts below start on the authenticated dashboard where a dashboard path exists. A route transition means a new page load; an expand action means opening an existing disclosure control. Login and form submission are excluded.

| Task | Desktop journey and baseline | Mobile journey and baseline | Current evidence |
| --- | --- | --- | --- |
| Find the current status of a monitored service | `/dashboard` → the relevant attention item → `/monitorings/{monitoring}`: 1 transition when the item is visible; otherwise `/dashboard` → `/monitorings` → detail: 2 transitions. | The dashboard attention link is already direct. From another page, open the menu, then choose Monitoring: 1 menu action plus 1 route transition. | SvelteKit dashboard and shared application layout. |
| Identify what needs attention after a failure | `/dashboard` exposes the recommended action, attention list, health counters, and recent incidents in the first operations view. The next action is normally 1 transition. | The same dashboard links remain available in the single-column layout; the global menu is not required when starting on `/dashboard`. | Covered by `tests/Feature/DashboardOverviewTest.php`. |
| Open and update an incident | `/dashboard` → `/incidents/analytics` is 1 transition for analysis. Public incident context is managed from `/status-pages/{statusPage}`. | From a non-dashboard page, add the menu open action before entering Status Pages. | SvelteKit incident analytics and status-page workspace routes. |
| Schedule maintenance for one monitor or group | `/dashboard` → `/maintenance`: 1 transition, then submit the central maintenance form in the SvelteKit workspace. | From another page, open the menu and choose Maintenance. | SvelteKit maintenance route and first-party UI API. |
| Create a new HTTP monitoring | `/dashboard` → `/monitorings`, then open the create dialog. | The modal remains responsive and keyboard accessible. | SvelteKit monitoring list and shared dialog/form components. |
| Find and share a public status page | `/dashboard` → `/status-pages` → `/status-pages/{statusPage}`: 2 transitions; the public URL is shown on the detail page only when the page is public. | From another page, open the menu before Status Pages, then use the same two-route journey. | SvelteKit status-page routes and public status payload API. |

### Issue #1230 audit: current state and transition counts

The baseline above records the July 2026 state. The following source audit rechecked the items in scope for #1230; it is not browser or participant testing.

| Task | July 2026 count / finding | Current source audit (2026-12-21) | Result |
| --- | --- | --- | --- |
| Reach dashboard after authentication | Login and registration were reported to land on monitoring list. | Auth workspace fallback, email verification, and the dashboard link target `/dashboard`; the dashboard is a persistent top-level sidebar item and the brand links there. | Fixed; 1 transition from any authenticated page, 0 to reach the post-login landing page. |
| Open and acknowledge incident from dashboard attention item | Dashboard attention item path was not documented; incident analysis and status-page workbench were separate. | Dashboard recent incidents link directly to `/incidents/{id}`. Detail loads acknowledgement and workspace content; acknowledgement is actionable there. | Fixed; 1 route transition from dashboard item to incident detail, 0 additional transitions to acknowledge. |
| Review incident updates, review, follow-ups, timeline | Required navigating to status-page detail and expanding its per-incident disclosure. | `/incidents/{id}` includes incident documentation/updates, acknowledgement, timeline, follow-ups, review metadata, and diagnosis. Incident analytics/list remains `/incidents/analytics`; status-page detail is no longer needed for private work. | Fixed as a single incident detail workspace. |
| Public/internal separation | Status-page context and internal work shared a detail surface. | Public status payloads remain separate. Incident workspace API and management page expose internal review and follow-up data; `docs/features.md` states private notes/diagnostics are never public. | Preserved in current source; no public route changes in this audit. |

### View-level measurements

- The desktop primary navigation exposes Dashboard and Notifications at top level, followed by Monitoring, Incidents, and Status Pages. Maintenance, monitoring groups, and teams are behind the **More** dropdown. The brand links to `/dashboard`.
- The mobile navigation is closed by default. Operations, collaboration, and administration destinations are only rendered in the expanded menu; the notification bell and language switch remain outside it.
- The monitoring index offers four preset filters before the advanced filter disclosure, followed by search and type, lifecycle, group, team, ownership, health, maintenance, and sort controls.
- The monitoring form keeps type-dependent controls in one long form. Advanced request settings are disclosed separately, while sharing, notification, and operational settings remain further down the page.
- Incident review, acknowledgement, status-page update context, follow-ups, and timeline are available on `/incidents/{id}`. The status-page detail remains the public page management surface.

## Findings: repository evidence

1. **Dashboard discoverability is fixed in current source.** `/dashboard` is the authenticated fallback and a top-level sidebar item; the brand links there.
2. **Incident workspace discovery is fixed in current source.** A dashboard recent-incident item links directly to `/incidents/{id}` (1 transition). Acknowledge is available on that detail page (0 further route transitions). `/incidents/analytics` remains the list/analytics entry and the detail includes documentation, updates, review metadata, follow-ups, timeline, and diagnosis.
3. **Incident terminology remains mixed in German.** Existing strings use “Incident” consistently for the record, while surrounding UI also uses German “Vorfall” in a few areas. A UI sweep is still needed before claiming one term per concept.
4. **The monitoring list has a powerful but dense filter surface.** Presets help with common states, but the advanced disclosure contains many independent dimensions. This is useful for experienced operators and likely costly for first-time task completion, especially on mobile.
5. **Monitoring creation is complete but vertically expensive.** The form supports many monitoring types and operational controls in one route. The shared form test verifies consistent section order and action placement, but the baseline does not yet show which fields users expect to configure first.

## Findings: hypotheses to validate with participants

- Users will look for Dashboard or Overview in the primary navigation before opening Monitoring.
- “Incident” and “Status page incident update” may be understood as one workflow rather than two destinations.
- First-time users will prefer a small set of status presets over opening advanced filters.
- HTTP monitoring creation can likely be shortened by showing only the fields required for the selected type and moving the rest behind progressive disclosure.
- On mobile, a persistent or contextual next action may outperform a menu-first workflow for failure response and maintenance scheduling.

These are hypotheses, not observations. They must be tested with participants rather than treated as design requirements.

## Terminology recommendations

| Concept | English recommendation | German recommendation | Current observation |
| --- | --- | --- | --- |
| Monitoring resource | Monitoring | Monitoring | The German UI already uses both “Monitoring” and “Überwachung”; the mix is visible across form and navigation copy. |
| Service disruption record | Incident | Incident | “Incident” is already used in the dashboard, analytics, and status-page workbench. |
| Customer-facing surface | Status page | Statusseite | The current German navigation and status-page screens use “Statusseite”. |
| Planned suppression window | Maintenance | Wartung | The current dashboard, navigation, and maintenance screens use “Maintenance” / “Wartung”. |
| Main daily entry | Overview | Übersicht | The current `/dashboard` is an overview in behaviour, but its label is not exposed in the main navigation. |

Recommended terminology should be confirmed during participant sessions, with one term per concept across navigation, headings, filters, and primary actions.

## Recommendation for #1230

The requested dashboard entry and one-transition incident path are already implemented in current source, so no additional navigation or workspace redesign is justified by this audit. Remaining work is terminology cleanup and participant validation; the counts above are source-based route counts, not observed task completion.

The follow-up study should recruit representative operators, evaluate at least five tasks on desktop and three on mobile, record success, wrong turns, time to first meaningful action, and terminology, and attach annotated screenshots or session links to #442 before the navigation or detail-page redesign is finalized.

## Repository references

- Dashboard: [`frontend/src/routes/(app)/dashboard`](../frontend/src/routes/(app)/dashboard)
- Shared navigation: [`frontend/src/lib/components/AppSidebar.svelte`](../frontend/src/lib/components/AppSidebar.svelte)
- Monitoring list and filters: [`frontend/src/routes/(app)/monitorings`](../frontend/src/routes/(app)/monitorings)
- Status pages: [`frontend/src/routes/(app)/status-pages`](../frontend/src/routes/(app)/status-pages)
