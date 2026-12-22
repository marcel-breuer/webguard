# Status page webhooks

Status page webhook deliveries use `POST` with a JSON body containing an idempotency `id`, `event`, `created_at`, `status_page`, and public `data`. Configure a HTTPS endpoint and select one or more events: `incident.created`, `incident.updated`, `incident.resolved`, or `maintenance.scheduled`. The test action sends a `ping` event.

Each delivery includes `X-WebGuard-Event`, `X-WebGuard-Delivery`, `X-WebGuard-Timestamp`, and `X-WebGuard-Signature`. The signature is HMAC-SHA256 over the exact request bytes prefixed by the timestamp and a period:

```php
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
$valid = hash_equals($expected, $signatureHeader);
```

Use the secret returned when creating the subscription; it is not shown again. Reject stale timestamps and deduplicate deliveries using `X-WebGuard-Delivery` or the JSON `id`.

## Managing webhooks in the dashboard

Open a status page in the dashboard and use the **Webhooks** card to add up to five HTTPS endpoints, choose events, enable or disable a webhook, send a test event, or delete it. The signing secret is displayed once in a dialog after creation. A webhook that was disabled after repeated delivery failures is re-enabled with **Enable**, which also resets its failure counter.
