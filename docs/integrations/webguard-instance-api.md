# WebGuard Instance API contract

**Status:** Current instance contract.  
**Core tracking:** [WebGuard Core #593](https://github.com/marcel-breuer/webguard/issues/593)  
**Instance tracking:** [webguard-instance #35](https://github.com/marcel-breuer/webguard-instance/issues/35)

The derived-health migration is additionally tracked by [WebGuard Core #632](https://github.com/marcel-breuer/webguard/issues/632) and [webguard-instance #42](https://github.com/marcel-breuer/webguard-instance/issues/42).

This document is the implementation contract for the separate
[`webguard-instance`](https://github.com/marcel-breuer/webguard-instance)
repository. It is the only Core document that describes scanner-instance API
changes. Browser UI routes are not part of this contract.

The website-check cadence is tracked by [WebGuard Core #716](https://github.com/marcel-breuer/webguard/issues/716) and [webguard-instance #46](https://github.com/marcel-breuer/webguard-instance/issues/46).

## Compatibility and base URL

Core exposes one instance base URL. The instance adapter must keep the Core base
URL configurable:

```text
https://core.example/api/instances
```

For local Docker setup, see [installation](../installation.md#webguard-instance-integration-with-local-docker).

## Authentication and transport

Every scanner request sends these headers:

| Header | Required | Description |
| --- | --- | --- |
| `X-INSTANCE-CODE` | yes | Active `server_instances.code` identifying the scanner location. |
| `X-API-KEY` | yes | Instance secret verified by Core; never log, persist in output, or include in retry diagnostics. |
| `Accept: application/json` | recommended | Requests JSON responses. |
| `Content-Type: application/json` | required for writes | Encodes callback payloads. |
| `Idempotency-Key` | recommended for result callbacks | UUID v4 identifying one monitoring execution; reuse it for every retry of that execution. |

Core rejects missing, inactive, unknown, or invalid credentials with `401` and
`{"message":"Unauthorized"}`. A scanner may access only monitorings assigned to
its authenticated instance code. It must use HTTPS outside trusted local Docker
networks.

Core stores instance keys as one-way hashes. An administrator can rotate a key
through server-instance management; the previous key stops working as soon as
the update succeeds, and the key is never included in the response. To avoid
running the slow password hash on every call, Core remembers the outcome as a
keyed digest (HMAC under `APP_KEY`): a valid key until it is rotated, a rejected
one for one minute. Rotation, deactivation, and deletion apply on the next
request. Instance routes have no request quota. At most two password hashes run
at once per instance code; a key Core has not seen yet waits about a second
for a turn and then gets `503` with `Retry-After`. Verified keys never wait. Any
future quota must be coordinated with the instance client because `429` and
`Retry-After` behavior affects callback retry handling.

## Endpoints

Prefix every path with `https://core.example/api/instances`.

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/monitorings` | Fetch active monitorings assigned to the instance. |
| `POST` | `/monitoring-responses` | Submit a monitoring result. |
| `POST` | `/incidents` | Open an incident for a single-location monitoring. |
| `PUT` | `/incidents/{monitoring}` | Close an open incident. |
| `POST` | `/ssl-results` | Submit SSL result data. |
| `POST` | `/domain-results` | Submit domain-expiration result data. |

## Monitoring retrieval

`GET /monitorings` requires the following query parameter:

| Parameter | Required | Rules |
| --- | --- | --- |
| `location` | yes | Active instance code; must equal `X-INSTANCE-CODE`. |
| `type` | no | One supported monitoring type. Without it, Core excludes heartbeat and server-health monitorings. |

The successful response is a JSON array. Each monitoring item contains its stable
`id`, `name`, `type`, `target`, network and HTTP settings, expected statuses,
maintenance state, preferred locations, heartbeat settings, and type-specific
domain or server-health fields. The exact current projection is implemented by
`App\\Http\\Resources\\Instance\\MonitoringResource`.

Every active monitoring item includes `check_interval_seconds` and nullable
`last_response_at`. `last_response_at` is the newest response timestamp for the
requesting location, not a result from another location. HTTP and keyword
monitorings use their saved 1, 5, 10, 15, 30, or 60-minute selection; existing
and newly created monitorings default to 15 minutes. Other active polling types
retain the configured default cadence. Instances poll this endpoint every
minute and run a regular response check when the location has no result yet or
the selected interval has elapsed since `last_response_at`. Queue pressure and
maintenance may delay a due check. Heartbeat and server-health monitorings
continue to use their dedicated report fields and are not redefined by this
value. Roll out Core's migration and API together with the updated Instance
workers; until every worker understands these additive fields, older workers
may continue using their legacy cadence and will not honor the selected
intervals.

The projection can include `auth_username`, `auth_password`, `http_headers`, and
`http_body` when a monitoring needs them. Treat these as secrets: hold them only
in memory for execution, redact them from logs, and never relay them to another
service.

An instance requesting another location receives `403` with
`{"message":"Unauthorized location"}`.

## Callback payloads

All callbacks require a `monitoring_id` assigned to the authenticated instance.
An unassigned monitoring returns `403` with
`{"message":"Unauthorized monitoring"}`.

| Endpoint | Required fields | Optional fields | Success response |
| --- | --- | --- | --- |
| `POST /monitoring-responses` | `monitoring_id` plus legacy `status` or sufficient raw evidence | `http_status_code` (100-599), `response_time` (>= 0), `vital_values`, `check_interval_seconds` (60-65535), `observation.observed_at`, `observation.keyword_matched` (keyword only), `reported_at` | `{"message":"Monitoring response stored successfully."}` |
| `POST /incidents` | `monitoring_id`, `down_at` | — | `{"message":"Incident stored successfully."}` |
| `PUT /incidents/{monitoring}` | `up_at` | — | `{"message":"Incident updated successfully."}` |
| `POST /ssl-results` | `monitoring_id`, `is_valid` | `expires_at`, `issuer`, `issued_at`, `reported_at` | `{"message":"SSL result stored successfully."}` |
| `POST /domain-results` | `monitoring_id`, `is_valid` | `expires_at`, `registrar`, `checked_at`, `reported_at` | `{"message":"Domain expiration result stored successfully."}` |

`observation.observed_at` is the instance's time for the monitoring observation;
`reported_at` is the instance's callback send time. Both are optional for older
instances. Core uses a reported timestamp to correct clock skew only when it is
over five minutes, clamps future observations to receipt time, and bounds past
observations to seven days. Callback receipt remains in `created_at`.

`status` must be a valid Core monitoring-status enum when supplied. It is a
legacy compatibility fallback; new scanner versions should omit it and send raw
evidence instead. For keyword monitorings, send nullable boolean
`observation.keyword_matched`; Core stores it as `vital_values.keyword_matched`.
`false` means the request reached the server but the configured keyword was
missing. `true` means it was found, after which the configured HTTP status
ranges still determine availability. When this value is absent, Core uses the
reported status for keyword failures before applying the HTTP status rule.
`vital_values.transport_succeeded` records HTTP/keyword transport outcomes,
`connection_succeeded` records ping/port outcomes,
`observed_values` records DNS values, and heartbeat callbacks use
`heartbeat_received` or `heartbeat_overdue`. Core derives availability from the
monitoring configuration and this evidence. See [derived monitoring health](../architecture/derived-monitoring-health.md) for the full contract and rollout order.

Domain-result callbacks are valid only for domain-expiration monitorings.
Validation failures use Laravel's `422` JSON validation response.

Compatible instances should return the interval they actually used in
`check_interval_seconds`. Core persists it with the result so historical
heatmaps retain the interval used for each check. If an older instance omits
the field, Core derives the fallback from the monitoring configuration: HTTP
and keyword callbacks use that monitoring's selected interval (15 minutes for
existing monitors by default), while other response checks retain the configured
default cadence.

For monitorings with more than one preferred location, Core manages incident
state through regional consensus. Incident open/close callbacks return `200`
with `{"message":"Incident state is managed by regional consensus."}` and the
instance must not retry them as failed writes. Closing a non-existent open
incident returns `404` with `{"message":"No open incident found."}`.

## Retry and idempotency

Callbacks may include `reported_at` (RFC 3339 date/time) to identify when the
instance sent the callback. Monitoring response callbacks may also include
`observation.observed_at`, the RFC 3339 time the check began, and
`observation.keyword_matched` for keyword monitorings. The timestamps are
optional for backward compatibility.
Core ignores clock skew up to five seconds; for larger skew it adjusts the
observation time by `received_at - reported_at`. The adjusted time is capped at
receipt time and is discarded when it is more than 24 hours old. If either
timestamp is missing, `observed_at` remains empty and readers can fall back to
receipt time. SSL and domain callbacks accept `reported_at` but ignore it.

New instance versions send a UUID v4 `Idempotency-Key` header on
`/monitoring-responses`, `/ssl-results`, and `/domain-results`. The value is
created once per claimed or independently executed monitoring job and is reused
for every retry of that execution. It must not contain a target, credential, or
other monitoring data.

Core scopes a key to the authenticated instance, callback endpoint, and key. It
retains the resulting success response for 24 hours and prunes expired records
daily. A matching retry returns the original response without repeating the
database write, incident evaluation, notification, or observation side effects.
Reusing the same key with a different payload returns `409`. The same key may
be used for the response and domain-result callbacks of one execution because
the endpoint is part of the scope.

Instances must retry only transport failures or `5xx` responses with bounded
backoff. They must not retry `401`, `403`, `409`, `422`, or successful responses.
A timeout after a request was sent remains safe to retry with the same key.
Instances that omit the header remain compatible during rollout, but Core cannot
deduplicate those legacy callbacks.

## Coordinated changes

1. Core #1280 and instance #92 track this compatible contract update.
2. Update Core and instance contract tests together.
3. Deploy compatible Core and instance changes as one coordinated rollout.

No Core change may require a scanner implementation change without updating this
document and creating or linking the corresponding `webguard-instance` issue.
