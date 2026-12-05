# Monitoring as code

Keep monitorings and monitoring groups in a versioned `webguard.yml` next to your application and
roll them out from CI. The `webguard` CLI sends the file to the server, which computes the
difference to the current state (`plan`) and applies it in one transaction (`apply`): either every
change is saved or none.

## Install

The CLI lives in `cli/` and needs [Bun](https://bun.sh) 1.3 or newer to build. It has no runtime
dependencies.

```bash
cd cli
bun run build          # writes the single binary cli/dist/webguard
./dist/webguard --help
```

## Authentication

| Variable | Value |
| --- | --- |
| `WEBGUARD_URL` | Base URL of your WebGuard installation, for example `https://webguard.example.com` |
| `WEBGUARD_API_KEY` | API key from **Profile > API keys** |

`validate`, `plan` and `export` need `management:read`. `apply` needs `management:read` and
`management:write`. The key is read from the environment only and is never printed.

## `webguard.yml`

```yaml
version: 1
team_id: null   # null = your private monitorings, or a team id
prune: false    # true deletes monitorings managed by this file that you removed from it
default_escalation_policy_key: null # team scope only; references an item in policies below

groups:
  - key: production
    name: Production

monitorings:
  - key: website
    groups: [production]
    escalation_policy_key: null # optional key of a policy belonging to the selected team
    name: Website
    type: http
    target: https://example.com
    status: active
    preferred_location: de-1
    preferred_locations: [de-1]
    check_interval_minutes: 5
    timeout: 10
    failure_confirmation_threshold: 2
    ssl_expiry_warning_days: 14
    expected_http_statuses: "200-299"
    http_method: GET
    http_headers:
      Authorization: "Bearer ${HEALTH_CHECK_TOKEN}"

  - key: shop-keyword
    name: Shop checkout text
    type: keyword
    target: https://shop.example.com
    keyword: "Add to cart"
    status: active
    preferred_location: de-1
    preferred_locations: [de-1]
    failure_confirmation_threshold: 2
    ssl_expiry_warning_days: 14

  - key: nightly-backup
    name: Nightly backup job
    type: heartbeat
    status: active
    heartbeat_interval_minutes: 1440
    heartbeat_grace_minutes: 60
    preferred_location: de-1
    preferred_locations: [de-1]
    failure_confirmation_threshold: 1
    ssl_expiry_warning_days: 14

policies:
  - key: primary
    name: Primary escalation
    repeat_count: 1
    steps:
      - delay_minutes: 0
        target_type: on_call
        target_schedule_id: "01J..." # on-call schedule ID in this team
      - delay_minutes: 15
        target_type: team_admins
```

- `key` identifies a resource across runs. It must match `^[a-z0-9][a-z0-9_-]{0,63}$` and be unique
  per resource type. Renaming a key means delete and create.
- Monitoring fields are the same as for `POST /api/monitorings` in the
  [REST API guide](api/rest-api.md), except `team_id` and `group_ids`: use the top-level `team_id`
  and the `groups` list of group keys instead. Valid fields depend on the monitoring `type`; the
  location codes come from `GET /api/monitorings/form-options`; `de-1` is the default seeded code.
- `groups`, `monitorings`, and each monitoring's `groups` are optional and default to empty lists;
  `prune` defaults to `false` and `team_id` to `null`. Exported group entries include `id`, `key`,
  and `name`, and exported monitoring entries include `id`, `key`, their applicable request fields,
  and group keys. Exports omit `auth_password` and generated heartbeat or server-health target tokens,
  which the server cannot return as reusable configuration.
- Team scope is limited to monitorings administered by a team admin. Groups and monitoring group
  assignments are unsupported for team monitorings. Team-scoped files can define `policies`, set
  `default_escalation_policy_key`, and reference a policy from each monitoring with
  `escalation_policy_key`. Policy keys are stored and remain stable across applies; exported IDs can
  be removed after the first apply. Each policy step may reference a team schedule with
  `target_schedule_id` or a team member with `target_user_id`; those resources must already exist
  and belong to that team. Export includes policy steps and references. The legacy
  `default_escalation_policy_id` and `escalation_policy_id` references remain accepted. `prune`
  does not delete policies, since policies with escalation history cannot safely be removed.
- `${VARIABLE}` in any string value is replaced from the environment before the file is sent, so
  tokens and passwords stay out of the repository. A missing variable stops the run and names only
  the variable.

## Commands

| Command | What it does | Exit code |
| --- | --- | --- |
| `webguard validate` | Checks the file locally, then asks the server to validate it. | `0` valid, `1` invalid |
| `webguard plan` | Shows what `apply` would create (`+`), update (`~`, with field names) and delete (`-`). Never writes. | `0` success, `1` error; with `--detailed-exitcode`: `2` when there are changes |
| `webguard apply` | Shows the plan, asks for `yes`, then applies. Refuses without a terminal unless `--auto-approve` is set. | `0` success or nothing to do, `1` error or declined |
| `webguard export` | Prints the current monitorings of a scope as `webguard.yml` with ids and suggested keys. | `0` success, `1` error |

Options: `-f, --file <path>` (default `webguard.yml`), `--json` (raw API response), `--verbose`
(also list unchanged resources), `--team-id <id>` and `-o, --output <path>` for `export`.

The plan lists field names only, never values, because headers and bodies may contain secrets.

## Adopting existing monitorings

Monitorings created in the web interface are not managed by any file. To take them over:

```bash
webguard export -o webguard.yml          # or: webguard export --team-id <team id> -o webguard.yml
webguard plan                            # shows the adopted resources as updates
webguard apply
```

The export contains each resource's `id`. On the first apply, the `id` links the existing monitoring
to its `key`; afterwards the key alone is enough and the `id` can stay or be removed.

The export writes HTTP headers and bodies as stored, including tokens. The CLI warns about every
monitoring that has them: replace secret values with `${VARIABLE}` before you commit the file.

## Pruning

With `prune: true`, `apply` deletes monitorings and groups that were created or adopted through a
config file in the same scope and are no longer listed. Resources that were never managed by a file
are never deleted, even with `prune: true`.

## GitHub Actions

Plan on pull requests, apply on pushes to `main`:

```yaml
name: WebGuard monitoring
on:
  pull_request:
    paths: [webguard.yml]
  push:
    branches: [main]
    paths: [webguard.yml]

jobs:
  webguard:
    runs-on: ubuntu-latest
    env:
      WEBGUARD_URL: ${{ vars.WEBGUARD_URL }}
      HEALTH_CHECK_TOKEN: ${{ secrets.HEALTH_CHECK_TOKEN }}
    steps:
      - uses: actions/checkout@v4
      - uses: actions/checkout@v4
        with:
          repository: marcel-breuer/webguard
          path: webguard
      - uses: oven-sh/setup-bun@v2
      - run: cd webguard/cli && bun run build
      - name: Plan
        if: github.event_name == 'pull_request'
        run: webguard/cli/dist/webguard plan
        env:
          WEBGUARD_API_KEY: ${{ secrets.WEBGUARD_READ_KEY }}
      - name: Apply
        if: github.event_name == 'push'
        run: webguard/cli/dist/webguard apply --auto-approve
        env:
          WEBGUARD_API_KEY: ${{ secrets.WEBGUARD_WRITE_KEY }}
```

Use a read-only key for pull requests so that code from a pull request can never change monitorings.
