# SvelteKit quality gates

Every pull request that changes the SvelteKit application must satisfy the
following container-backed evidence before it can merge. The CI workflow runs
the deterministic gates; the release owner records the staged browser evidence
for the affected route family.

## Enforced CI evidence

| Gate | Evidence | Threshold |
| --- | --- | --- |
| Type safety | `bun run frontend:check` | No Svelte or TypeScript diagnostics |
| Production output | `bun run frontend:build` | Adapter-node build succeeds |
| JavaScript payload | `bun run --cwd frontend budget` | No JavaScript file above 200 KiB; at most 700 KiB of uncompressed JavaScript loaded by any route, including the client entries, layouts, page node, and their static imports |
| First-party API budget | Feature-contract tests | Dashboard projection at most 30 queries and 128 KiB response bytes |
| Laravel contracts | Pest feature tests and OpenAPI drift check | Authorization, response shape, and generated external contract remain valid |
| Runtime topology | `.github/scripts/smoke-sveltekit-topology.sh` | Gateway, SvelteKit, Laravel, queue worker, and scheduler start with MySQL and Redis; all readiness endpoints pass |

The topology smoke test runs in Docker with an isolated network, volume set,
application key, and database. It checks service health, gateway endpoints,
queue readiness, and scheduler startup, then removes all resources on exit.
It never calls external services or production data.

For pull requests, CI allocates a runner for this expensive smoke test whenever
changed paths can affect the runtime or its infrastructure. Documentation,
tests, and isolated domain changes skip the job; pushes to `main` always run
it. When the job runs, its summary records the scope decision.

## Browser, accessibility, and performance evidence

### Automated accessibility baseline

Run `A11Y_BASE_URL=http://127.0.0.1:3000 A11Y_EMAIL=demo.operator@example.test A11Y_PASSWORD=password bun run --cwd frontend a11y` with a seeded development stack available. Set `A11Y_BASE_URL` to the SvelteKit origin and credentials to a seeded account. Run the suite with `A11Y_UPDATE_BASELINE=1` to rewrite the allowlist from the current scan; review that the diff only removes entries. Use a separate compose project name and published port for the stack, never the default container names, and seed it with `php artisan webguard:seed-screenshot-demo` (the command refuses `APP_ENV=production`, so clear the config cache and run it with `APP_ENV=local`).

Keyboard and focus checks live in `frontend/tests/keyboard` and run with `bun run --cwd frontend keyboard` against the same seeded stack and environment variables (`A11Y_BASE_URL`, `A11Y_EMAIL`, `A11Y_PASSWORD`). They cover the skip link, tab order on login, the search dialog focus trap with Escape and focus return, and focus plus title after client-side navigation.

The Playwright suite scans the route matrix at 1280px and 390px in both
emulated color schemes using axe-core WCAG 2.0/2.1/2.2 A and AA tags. The
committed allowlist is `frontend/tests/a11y/baseline.json`; only findings
already listed there are tolerated. Remove entries when their underlying
issues are fixed. Never add findings to the baseline to make a run pass.

The test signs in through the UI before scanning each route. Seed demo data
with `php artisan webguard:seed-screenshot-demo` in the PHP service first.

`bun run --cwd frontend reflow` uses the same seeded stack and variables to check that the main routes need no horizontal scrolling at 320 CSS px (equivalent to 400% zoom) and that the WCAG 1.4.12 text spacing overrides neither cause horizontal scrolling nor clip text. Zoom at 200% is covered by the same layout because it resolves to a 640 px viewport, which is above the tested width.

Run `bun run --cwd frontend contrast` to evaluate the light and dark WebGuard
tokens. It prints the current token table and fails if text falls below 4.5:1,
the focus indicator below 3:1, or form field boundaries below 3:1. The
application uses a cool graphite canvas, white raised panels, muted insets, and
hairline borders; chart and ribbon status marks use the solid status tokens.
Current results:

| Pair | Light | Dark | Minimum |
| --- | ---: | ---: | ---: |
| Body text / canvas | 16.69:1 | 17.58:1 | 4.5:1 |
| Muted text / surface | 7.91:1 | 8.54:1 | 4.5:1 |
| Link / surface | 18.33:1 | 16.22:1 | 4.5:1 |
| Primary / button | 6.98:1 | 7.03:1 | 4.5:1 |
| Control boundary / surface | 3.42:1 | 4.27:1 | 3.0:1 |
| Healthy status | 6.51:1 | 8.49:1 | 4.5:1 |
| Down status | 6.13:1 | 7.02:1 | 4.5:1 |
| Degraded status | 6.20:1 | 8.89:1 | 4.5:1 |
| Maintenance status | 6.25:1 | 6.54:1 | 4.5:1 |
| Destructive confirm / button | 4.82:1 | 5.81:1 | 4.5:1 |
| Focus ring / canvas | 6.36:1 | 7.53:1 | 3.0:1 |

These deterministic token checks do not replace axe, keyboard, screen reader,
zoom, reflow, or text-spacing verification.

Before a migrated route family is released, capture the following in staging at
1280px and 390px and attach it to the release evidence:

| Measurement | Budget | Baseline | Collection method |
| --- | --- | --- | --- |
| Initial authenticated navigation | at most 1,500 ms | Capture before the first route-family cutover | Browser performance trace with a warm authenticated session |
| Public status SSR response | at most 1,000 ms | Capture before route migration | `Server-Timing` response header |
| Client-side route transition | at most 300 ms | Capture per migrated workspace | Browser performance trace after first hydration |
| First-party API response | at most 128 KiB and 30 queries for dashboard | Enforced by feature contract | `X-Response-Bytes` and `X-Query-Count` headers |
| Accessibility | No critical or serious automated violations | Capture per migrated route family | Keyboard journey and browser accessibility scan |

The release evidence must include the browser URL family, viewport, locale,
theme, commit SHA, trace or screenshot link, measured value, and reviewer. The
existing [UI quality checklist](../ui-quality-checklist.md) remains mandatory
for keyboard focus, dialogs, localization, responsiveness, and public-data
isolation.

Import `tv` from `tailwind-variants/lite`, also in components added through the
shadcn CLI, and wrap the result in `cn()`. The default entry bundles a second
class merger that `cn` already provides.

## Exception process

An exception requires a linked GitHub issue, the failing budget, the measured
value, a user impact assessment, an owner, and an expiry date. It is valid for
one release only. The release owner records the exception with the staging
evidence; the follow-up issue must restore the normal threshold before the next
route-family cutover.

## Request correlation

The gateway creates an opaque `X-Request-Id` for every proxied request and logs
it with the upstream address and status. It forwards the value to SvelteKit and
Laravel. SvelteKit forwards the validated value when server-side loads call the
first-party API, and Laravel returns it on internal and external API responses.
The identifier contains no cookie, target, token, or personal data and allows a
browser response to be correlated with gateway access logs and Laravel API
telemetry.
