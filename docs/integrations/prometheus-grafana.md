# Prometheus and Grafana

WebGuard exposes the monitorings visible to a user at `GET /api/metrics`, ready to be scraped by
Prometheus and visualised in Grafana.

## Endpoint

| Property | Value |
| --- | --- |
| Authentication | `Authorization: Bearer <token>`; API keys need the `management:read` ability |
| Scope | Your own monitorings and the monitorings of teams you belong to |
| Default format | `text/plain; version=0.0.4` (Prometheus text format) |
| OpenMetrics | `application/openmetrics-text; version=1.0.0` when the `Accept` header ranks it at least as high as `text/plain`; the response ends with `# EOF` |
| Rate limit | The standard per-user API limit (`EXTERNAL_API_RATE_LIMIT_PER_MINUTE`, default 60 requests per minute) |
| Freshness | Each account and format is rendered at most every 15 seconds |

Create a dedicated API key with only `management:read` for scraping, store it in a secret file, and
never commit it.

## Prometheus scrape configuration

```yaml
scrape_configs:
  - job_name: webguard
    scrape_interval: 60s
    scrape_timeout: 30s
    scheme: https
    metrics_path: /api/metrics
    authorization:
      type: Bearer
      credentials_file: /etc/prometheus/secrets/webguard-token
    static_configs:
      - targets: ['webguard.example.com']
```

A 60-second interval is recommended: monitoring checks run at most once per minute, and several
Prometheus servers scraping the same account share the per-user rate limit. Prometheus negotiates
OpenMetrics by default; set `scrape_protocols: [PrometheusText0.0.4]` on the job to force the
classic text format.

## Metrics

All series carry `monitoring_id`. Join other series with `webguard_monitoring_info` to show names,
for example `webguard_monitoring_up * on(monitoring_id) group_left(name) webguard_monitoring_info`.

| Metric | Labels | Description |
| --- | --- | --- |
| `webguard_monitoring_info` | `name`, `type`, `target_host`, `group` | Always `1`. `group` is the alphabetically first monitoring group, `target_host` is empty for heartbeat and server health monitorings. Type `info` in OpenMetrics, `gauge` in the text format. |
| `webguard_monitoring_up` | `location` | `1` or `0` for the latest fresh result per location. |
| `webguard_monitoring_status` | `status` | One-hot derived status: `up`, `down`, `unknown`, `maintenance`, `paused`. Multi-location monitorings follow the regional consensus. |
| `webguard_monitoring_response_time_seconds` | `location` | Response time of the latest fresh result. |
| `webguard_monitoring_last_check_timestamp_seconds` | `location` | Unix time of the latest fresh result. |
| `webguard_monitoring_uptime_ratio` | `window` (`24h`, `7d`, `30d`) | Uptime share of tracked time, `0` to `1`. |
| `webguard_monitoring_ssl_expiry_timestamp_seconds` | | Unix time the TLS certificate expires. |
| `webguard_monitoring_domain_expiry_timestamp_seconds` | | Unix time the domain registration expires. |
| `webguard_monitoring_open_incidents` | | Number of unresolved incidents. |
| `webguard_monitoring_regional_consensus` | `classification` | One-hot consensus (`healthy`, `localized`, `regional`, `global`, `unknown`); only for monitorings with two or more locations. |

Heartbeat and server health monitorings have no checking location, so their `up`, response time and
last check series omit the `location` label. Credentials, paths, query strings, custom headers,
request bodies, heartbeat and report URLs, and tokens are never exported.

Example alert rules:

```yaml
groups:
  - name: webguard
    rules:
      - alert: WebGuardMonitoringDown
        expr: webguard_monitoring_status{status="down"} == 1
        for: 2m
      - alert: WebGuardCertificateExpiresSoon
        expr: webguard_monitoring_ssl_expiry_timestamp_seconds - time() < 14 * 86400
```

## Grafana

Provision the Prometheus data source that scrapes WebGuard:

```yaml
apiVersion: 1
datasources:
  - name: Prometheus
    uid: prometheus
    type: prometheus
    access: proxy
    url: http://prometheus:9090
    isDefault: true
```

Then import [the WebGuard dashboard](grafana/webguard-dashboard.json) through **Dashboards > New >
Import**, or provision it from a dashboard provider directory. Select the Prometheus source in its
`datasource` variable. The dashboard shows current status, 24-hour and 30-day uptime, response time
per location, certificate and domain expiry, open incidents, and regional consensus, filterable by
monitoring.

## Troubleshooting

- `401`: the bearer token is missing, invalid, or revoked.
- `403`: the API key lacks `management:read`, or the account email address is not verified.
- `429`: the per-user rate limit was reached; increase `scrape_interval` or respect `Retry-After`.
- A monitoring is missing: the token owner neither owns it nor belongs to its team.
- Per-location series are missing: the latest result for that location is older than three check
  intervals (at least 10 minutes). The derived status then reports `unknown`.
- An uptime ratio is missing: WebGuard has no tracked availability for that window yet.
- Prometheus reports a parse error with OpenMetrics: force the text format with
  `scrape_protocols: [PrometheusText0.0.4]` and report the payload.
