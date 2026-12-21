# Features

WebGuard helps teams observe public websites, operational tasks, certificates, domains, and customer-facing availability from one management interface.

## Monitoring

- **Global monitoring search:** open search from any authenticated page with Option (⌥) + K on macOS or Alt + K on Windows/Linux, or use the sidebar/mobile search button. Enter at least two characters of a name or target URL to see up to ten accessible private/team monitorings. Click a result or use the arrow keys and Enter to open its details; Escape closes the dialog and restores focus. Searches load on demand and cancel outdated requests.

- **Uptime monitoring:** keep a close eye on website availability with asynchronous uptime checks.
- **Heartbeat and cron monitoring:** detect stalled cron jobs, workers, and background tasks with private heartbeat ping URLs.
- **Server health monitoring:** accept pushed CPU, RAM, storage, load, uptime, and custom metric reports with configurable per-monitor usage thresholds.
- **Response time tracking:** monitor website performance by recording response times, set an absolute threshold, or alert when successful HTTP or keyword checks exceed a percentage above their same-location median from the previous seven days. Historical alerts require at least 20 baseline checks and two consecutive slow checks by default. Performance alerts are separate from availability incidents.
- **Expected HTTP status ranges:** define accepted HTTP status codes or ranges per HTTP or keyword monitoring, such as `200-299, 301, 302`.
- **DNS record monitoring:** track expected `A`, `AAAA`, `CNAME`, `MX`, `TXT`, `NS`, `SOA`, or `CAA` records and alert through the normal incident flow when a monitoring instance reports a mismatch.
- **SSL certificate monitoring:** receive warnings before certificates expire.
- **Domain expiration monitoring:** track domain registration expiry and receive proactive renewal warnings before critical domains lapse.
- **Customizable checks:** configure HTTP method, body, and headers for monitoring checks.
- **Consecutive failure confirmation:** require multiple failed checks in a row before an incident opens, reducing noise from transient outages.
- **Recurring maintenance windows:** schedule weekly or monthly maintenance for individual monitorings or monitoring groups with timezone-aware occurrence handling.
- **Regional consensus incidents:** combine fresh results from every selected monitoring location before declaring an outage. A single failed location is shown as a localized degradation without paging users, a strict majority opens a regional incident, and unanimous failures classify the incident as global. Authenticated monitoring details explain the current classification and preserve each incident's event-time decision evidence, including the failure threshold and fresh, stale, or missing location results, so operators can distinguish service outages from regional DNS, routing, CDN, or probe problems.
- **Automatic incident diagnosis:** when an incident opens, WebGuard correlates the evidence it already holds and stores a ranked, explainable probable-cause analysis on the incident, with no external service or model involved. Rules cover regional consensus (localized, regional, global, and stale or missing locations), HTTP status and transport errors, timeouts, response time against the previous seven-day baseline, expired or invalid certificates, expired domains, DNS record mismatches on the same host, maintenance windows, recent monitoring configuration changes (field names only, never values), and other incidents of the same owner or team starting at the same time (shared dependency hint). Each hypothesis lists its category, confidence, a localized summary, and supporting evidence. The monitoring detail page shows the diagnosis for each incident and can recompute it, and the same data is available through the first-party API, the mobile API, and the MCP tools `list_open_incidents` and `diagnose_incident`.

## Product Surface

- **Guided first-run setup:** help new users create their first active website check, understand when its first result is expected, and verify a notification channel with a successful test.
- **Real-time dashboard:** visualize monitoring data with statistics and charts.
- **Monitoring management:** create and edit monitorings through structured forms, assign them to monitoring groups, and manage ownership with team-admin controls.
- **Monitoring as code:** validate, plan, apply, and export monitoring configuration from versioned files. See [Monitoring as code](monitoring-as-code.md).
- **Team collaboration:** create teams, invite registered or new users by email, assign admin/member roles, and share team-owned monitorings with read-only members.
- **SLA reporting:** set a monthly uptime target for a monitoring group, download its previous calendar month's CSV report, and optionally email the report to the verified group owner on the first of each month. Unknown monitoring time is excluded from the measured uptime denominator; planned maintenance is excluded from reported totals.
- **Admin panel:** manage users, subscription packages, and API usage logs.
- **REST API:** everything the management UI can do is available through a token-authenticated REST API with scoped `management:read` / `management:write` keys, rate limiting, and a checked-in OpenAPI contract. See the [REST API guide](api/rest-api.md).
- **Prometheus and Grafana:** pull account-scoped monitoring metrics using a `management:read` token. See the [Prometheus and Grafana guide](integrations/prometheus-grafana.md).
- **MCP server:** connect clients to WebGuard over the Model Context Protocol with REST-authorized read and write tools, including partial monitoring updates, pause/resume, status overview, and check history. See the [MCP guide](mcp.md).
- **Mobile app:** use the implemented WebGuard mobile app from the separate [WebGuard App Repository](https://github.com/marcel-breuer/webguard-app).
- **SLA badge:** display website monitoring status on external sites with a compact SLA badge that shows live status, uptime proof, and public trust context.
- **Public status pages:** publish monitoring status, uptime, a calculated 30-day aggregate uptime calendar for multi-monitoring pages, recent incidents, active or upcoming maintenance windows, and operator-managed announcements for users and customers. Components can select individual monitorings or dynamically use an existing monitoring group. Verified subscribers receive proactive notices when affected planned maintenance is scheduled or an operator elects to notify them about an announcement. New public status page URLs use ULIDs, while legacy slug URLs remain available through compatibility routes.
- **Automatic incident updates:** opt in per public status page to publish neutral investigating and resolved messages for incidents affecting mapped components. Operators can review, edit, or suppress automatic messages from the incident workspace. Verified subscribers receive email updates; private incident notes and diagnostics are never included.
- **Private incident reviews:** record the problem and resolution for each status-page incident in the management interface without exposing internal notes on public status pages.
- **Incident follow-ups and timelines:** track private preventive actions, owners, due dates, and custom timeline events alongside automatically collected incident activity.
- **Incident analytics:** classify incidents by type, severity, customer impact, and affected service, then review recurrence and average recovery time for the selected period.
- **Incident acknowledgement and repeat alerts:** authorized recipients can acknowledge incidents from signed alert links, voice calls, the incident workspace, and monitoring detail. Open unacknowledged incidents can repeat alerts at an optional per-monitoring interval; repeat attempts stop after five sends, acknowledgement, recovery, or disabling the interval. REST and MCP acknowledgement actions follow in #1167.
- **Team on-call schedules:** admins can configure timezone-aware daily, weekly, or custom rotations, overrides, and coverage layers; members can view current and upcoming shifts and subscribe to a signed calendar feed. Calendar links expire after six months and can be regenerated by a team member.
- **Incident escalation engine:** persisted team policies support ordered user, on-call, admin, and team-channel targets, delayed steps, and bounded full-policy repeats. Team admins manage and preview policies in the team workspace; monitoring and private groups can select policies owned by an accessible team. Monitoring overrides take precedence over team defaults. Acknowledgement, recovery, maintenance, or policy removal stop pending escalation.
- **Global language switch:** switch between supported languages from both public and authenticated top navigation.

## Notifications

- **Flexible notifications:** receive notifications for status changes, SSL expiry, and domain expiry through in-app notifications and configurable email, Slack, Telegram, Discord, Microsoft Teams, webhook, and mobile push channels. Multi-location incident messages include the classification, failed and reporting counts, required threshold, and structured event-time evidence.
- **SMS and voice alerts:** verify an E.164 phone number in profile notification settings, then enable SMS or voice delivery. Voice alerts accept a DTMF acknowledgement only from a signed Twilio callback for the verified recipient. Package limits cap monthly SMS and calls; verification messages count toward SMS usage. Configure `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, and `TWILIO_FROM_NUMBER` to enable delivery. Phone numbers are encrypted at rest and phone-channel delivery payloads are redacted.
- **Email alerts:** send incident, recovery, performance, SSL, and domain expiry alerts for your own and team monitorings as queued, localized emails to your verified account email address. The channel cannot be enabled or tested until the account email is verified, the recipient always follows the current account email, alerts include multi-location classification and per-location evidence, and every attempt is tracked as a channel delivery.
- **Per-user team notifications:** each team member keeps their own notification channel choices and read state for shared team monitorings.
- **Weekly monitoring digest:** email weekly uptime, incident, downtime, SSL, and domain expiry summaries to active users.
