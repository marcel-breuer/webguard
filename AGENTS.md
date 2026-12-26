# Repository Agent Instructions

These instructions apply to every human or AI coding agent working in this repository, regardless of the tool, model, IDE, extension, CLI, automation platform, or execution environment.

## Scope and Applicability

- This root `AGENTS.md` is the canonical source for repository-wide rules.
- Local `AGENTS.md` files MAY add directory-specific implementation rules. The nearest applicable `AGENTS.md` takes precedence for local details.
- Local rules MUST NOT weaken security, privacy, compliance, or reviewability requirements in this file.
- Agent-specific files, prompts, IDE rules, and automation adapters MUST be thin references to this file, local `AGENTS.md` files, and `.agent/skills/`.
- Shared skills in `.agent/skills/` supplement these rules and MUST NOT contradict them.

## Instruction Priority

Apply instructions in this order:

1. Explicit task requirements and acceptance criteria.
2. Security, privacy, legal, and compliance requirements.
3. Nearest applicable local `AGENTS.md`.
4. This root `AGENTS.md`.
5. Existing architecture and established repository patterns.
6. Repository configuration.
7. Tests and technical documentation.
8. Official language and framework documentation.
9. Established community standards.
10. Explicitly documented assumptions.

Agents MUST NOT invent business requirements. When instructions conflict, report the conflict and apply the stricter or safer rule.

## Project Overview

WebGuard Core is the Laravel Management Core & API for WebGuard. It owns the dashboard, admin panel, public status pages, REST API, monitoring orchestration, notification workflows, and package administration. Distributed scanning nodes live in the separate `webguard-instance` repository; do not implement scanning-node behavior here unless the core API contract or integration surface requires it.

Primary stack:

- Backend: PHP 8.5+, Laravel 13, Laravel Sanctum, Socialite, Scribe, and Spatie activity log.
- Frontend: SvelteKit, Tailwind CSS, TypeScript, and Chart.js.
- Runtime services: MySQL-compatible database, Redis cache and queues, SMTP mail.
- Tests: Pest, PHPUnit config, SQLite in-memory defaults.
- Tooling: Composer, Bun, Larastan/PHPStan, Laravel Pint, Docker Compose.

Important areas:

- `app/`: Laravel controllers, requests, models, services, jobs, mail, observers, support classes, DTO-style data classes, enums, and console commands.
- `routes/`: web, auth, console, and API route definitions, including internal and external API segments.
- `frontend/`: SvelteKit routes, shared UI components, Tailwind CSS, and browser assets.
- `resources/`: Laravel translations and server-rendered mail templates.
- `database/`: migrations, factories, and seeders.
- `tests/`: unit and feature tests.
- `docker/`, `Dockerfile`, `docker-compose.yml`, `docker-compose.override.yml`, `start-dev.sh`: container build and runtime configuration.
- `.github/workflows/`: CI, tag release notes, and dependency update workflows.
- `docs/`: installation, architecture, testing, features, and contribution documentation.

## Source of Truth

Use this technical priority:

1. Existing implementation and established patterns.
2. Project configuration.
3. Tests.
4. Repository documentation.
5. Official Laravel, PHP, Pest, SvelteKit, Tailwind, TypeScript, and related package documentation.
6. Established standards.

Agents MUST NOT replace existing conventions with personal preferences without a concrete technical reason.

## Token-Efficient Work

- Read only files relevant to the current task.
- Do not scan the full repository when targeted inspection is sufficient.
- Prefer precise searches over broad file reads.
- Avoid repeatedly reading unchanged files.
- Do not restate the complete task before starting.
- Do not repeat rules already defined here.
- Keep plans concise and focused on execution-critical steps.
- Do not narrate routine tool usage.
- Report only findings that affect implementation, validation, risk, or review.
- Prefer diffs and targeted edits over rewriting complete files.
- Avoid creating abstractions, documentation, comments, tests, or files that are not required.
- Do not produce large code excerpts in final responses when file references are sufficient.
- Do not duplicate the same information across summaries, findings, and completion reports.
- Use concise tables or short lists when they reduce repetition.
- Preserve correctness, security, and completeness; token efficiency MUST NOT justify skipping required analysis or validation.

Final output SHOULD normally contain only what changed, changed files, validations executed, and unresolved issues, assumptions, or risks.

## Language and Framework Standards

- PHP code MUST follow Laravel conventions and the configured Pint rules in `pint.json`.
- PHP files SHOULD use `declare(strict_types=1);`; Pint enforces strict types.
- Use typed properties, parameters, and return types for public interfaces where practical.
- Keep controllers thin. Put reusable business logic in services, support classes, jobs, requests, policies, or DTO-style data classes that match existing patterns.
- Use Form Request classes for reusable validation and authorization logic.
- Use Eloquent models, relationships, casts, scopes, factories, and migrations consistently with existing code.
- Prefer named routes over hard-coded application URLs.
- Use Laravel fakes for mail, notifications, queues, events, cache, and HTTP boundaries in tests.
- Keep TypeScript strict and small. Put reusable frontend behavior in `frontend/src/lib`.
- Keep SvelteKit routes accessible, localized, and consistent with shared components in `frontend/src/lib/components`.
- Do not add external network calls in tests.
- Log operationally useful context without secrets, tokens, credentials, or personal data.

## Architecture Rules

- The core owns management UI, API contracts, orchestration, notifications, aggregation, user/team/package administration, legal pages, and public status output.
- Distributed probe/scanner behavior belongs in `webguard-instance`; this repository may expose or adapt core API contracts for instances.
- Business logic SHOULD live in services, jobs, commands, requests, support classes, enums, or data classes instead of Svelte components or controllers.
- API controllers MUST validate request input, authorize access, and return stable response shapes.
- External providers such as SMTP, Slack, Discord, Teams, Telegram, FCM, APNS, Socialite, and webhooks MUST stay behind existing Laravel configuration or service boundaries.
- Queue and scheduler changes MUST account for the default and `heartbeat` queues.
- New abstractions require a concrete reduction in duplication, complexity, or risk.

## Code Quality

- Run configured formatting, static analysis, tests, and builds relevant to the change.
- Keep functions and methods focused; avoid speculative abstractions.
- Remove dead code, commented-out code, unused imports, and unused variables.
- Use meaningful constants or enums instead of unexplained literals when values represent business rules.
- Comments SHOULD explain why, not restate what the code says.
- Do not introduce unintended public API, route, schema, or behavior changes.
- Identify breaking changes explicitly.
- Do not add broad disable comments, ignore rules, unsafe casts, or weakened checks only to bypass tooling.
- Do not weaken existing quality gates, validation, authentication, authorization, or tests.

## Naming Conventions

- Use existing Laravel naming conventions for controllers, models, requests, jobs, mailables, commands, observers, services, factories, seeders, migrations, routes, and tests.
- PHP classes use PascalCase; methods and variables use camelCase; database tables and columns use snake_case.
- Enums, DTO-style data classes, services, jobs, and commands MUST have domain-specific names.
- Test names and filenames SHOULD describe observable behavior.
- API endpoint names, route names, and translation keys MUST be stable, descriptive, and consistent with surrounding files.
- Frontend component and utility filenames SHOULD follow the existing descriptive TypeScript naming in `frontend/src`.

## Testing Rules

- Follow `docs/test-concept.md`.
- Use `tests/Unit` for services, support classes, DTO-style payload logic, enum helpers, and deterministic calculations.
- Use `tests/Feature` for routes, controllers, requests, middleware, commands, jobs, mail, notifications, database behavior, API contracts, and authorization.
- New or changed business logic MUST have tests unless the change is documentation-only or a justified exception is reported.
- Bug fixes SHOULD include a regression test that fails before the fix where feasible.
- Tests MUST be deterministic, isolated, and use factories or fakes instead of broad fixtures or live services.
- Do not remove, weaken, skip, or rewrite tests merely to make changes pass.
- Do not update snapshots or generated outputs without verifying the behavioral reason.

## Validation Commands

Run commands inside Docker when technically possible, using:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml ...
```

Project commands (there is no `node` compose service; frontend commands use plain Docker):

| Purpose | Command |
| --- | --- |
| Start local Docker stack | `./start-dev.sh` |
| Backend tests | `docker compose -f docker-compose.yml -f docker-compose.override.yml exec php composer test` |
| Targeted Pest test | `docker compose -f docker-compose.yml -f docker-compose.override.yml exec php ./vendor/bin/pest tests/Feature/<TestFile>.php` |
| Static analysis | `docker compose -f docker-compose.yml -f docker-compose.override.yml exec php composer analyse` |
| Migrations | `docker compose -f docker-compose.yml -f docker-compose.override.yml exec php php artisan migrate` |
| Frontend install | `docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/app" -w /app oven/bun:1 bun install --cwd frontend` |
| Frontend unit tests | `docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/app" -w /app oven/bun:1.4.5 bun run --cwd frontend test` |
| Frontend image build | `docker build --target sveltekit_build .` |
| One queue job | `docker compose -f docker-compose.yml -f docker-compose.override.yml exec queue-default php artisan queue:work redis --once` |

Database migrations MUST always be executed with Laravel's `php artisan migrate` command inside the Docker `php` service. Agents MUST NOT run migrations with host PHP or a host-side `php artisan` command while Docker is available.

Host commands MAY be used only when Docker is unavailable or a task explicitly requires host execution. State the exception and remaining risk.

Validation matrix:

| Change type | Required validation |
| --- | --- |
| Documentation | Relevant docs review; run documentation structure tests when links or required topics change |
| Backend service/support logic | Targeted unit tests; PHPStan when type or shared logic risk exists |
| Route/controller/request/SvelteKit gateway contract | Targeted feature tests |
| API contract | Targeted API feature tests and compatibility review |
| Job/command/scheduler/notification | Targeted feature tests for scheduling and side effects |
| Database/migration | Migration or compatibility test; use MySQL when SQLite cannot model the risk |
| Frontend/asset/TypeScript | `bun run --cwd frontend test`, `bun run --cwd frontend check`, `bun run --cwd frontend build`, and `bun run --cwd frontend budget`; topology smoke test for interaction or responsive behavior |
| Docker/infrastructure/CI | Syntax/configuration review and the narrowest runnable build or workflow-equivalent check |
| Dependencies | Clean install or update command, lockfile review, relevant tests, and build |

If a command cannot be executed, agents MUST state why.

## Dependency Management

- Composer and `composer.lock` are authoritative for PHP dependencies.
- Bun and `bun.lock` are authoritative for frontend dependencies.
- Add dependencies only when existing framework or repository code cannot reasonably solve the problem.
- Consider security, maintenance, license, package size, runtime impact, and overlap with existing libraries.
- Do not change lockfiles without a corresponding dependency operation.
- Do not perform unrelated upgrades or unrequested major-version updates.
- Keep dependency updates focused and review lockfile changes.

## Security, Privacy, and Compliance

- Do not commit secrets, credentials, tokens, production personal data, logs, or machine-specific files.
- Use `.env` and existing Laravel configuration for secrets and environment-specific values.
- Validate input at trust boundaries and escape output in the correct context.
- Do not bypass authentication, authorization, signed URLs, CSRF, Sanctum, role checks, or ownership checks.
- Use Eloquent/query builder parameter binding; avoid SQL injection and shell injection risks.
- Keep default access restrictive and errors safe for public output.
- Do not log sensitive values, internal tokens, authorization headers, push credentials, webhook secrets, or private keys.
- Do not disable security controls or add telemetry/external services without approval.
- Do not upload repository content or data to external systems without authorization.
- Legal, GDPR, imprint, terms, and privacy pages MUST remain accurate and configuration-driven where existing code requires environment values.

## Database and Migration Rules

- Use Laravel migrations, Eloquent models, casts, factories, and seeders.
- Previously shared or executed migrations MUST NOT be edited unless the repository explicitly requires a corrective migration strategy.
- Prefer new migrations for schema changes.
- Add indexes, constraints, defaults, and backfills deliberately; account for MySQL compatibility and SQLite test limitations.
- Use transactions where the database and migration operation support them.
- Keep seed data non-sensitive and deterministic.
- Update factories and tests when schema changes require it.

## API and Integration Rules

- API changes MUST validate requests, enforce authentication/authorization, and preserve stable response formats unless a breaking change is explicit.
- Internal instance APIs under `routes/api/instance.php` are compatibility-sensitive for `webguard-instance`; see `docs/architecture/api-boundaries.md` and `docs/integrations/webguard-instance-api.md`.
- Public badge/card/status endpoints MUST avoid leaking private monitoring data.
- Use appropriate status codes, pagination, error messages, rate limits, and idempotency patterns consistent with existing API code.
- External notification channels and push integrations MUST handle failures without exposing secrets or blocking unrelated delivery paths.
- Scribe documentation generation exists; update generated API documentation only when intentionally requested or part of the release process.

## Frontend Rules

- UI is built with the latest shadcn (shadcn-svelte). Use shadcn components for all new and changed UI, add them via the shadcn CLI (`bunx shadcn-svelte@latest add <name>` from `frontend/`), use the graphite surface tokens and shared variants (`frontend/src/app.css` tokens and `frontend/src/lib/components/ui`), and keep purple for primary actions, selections, active navigation, and the main chart line. Use green, yellow, and red only for status. Do not introduce another component library or hand-rolled replacements for components shadcn provides.
- Use `wg-panel` for raised content panels, `wg-inset` for muted nested surfaces, and `wg-bar` or `wg-navigation` for shared chrome. Keep panel, dialog, inset, and control radii at their shared 18px, 22px, 12px, and 10px tokens. Form fields use `--wg-control-border` for a 3:1 boundary; buttons with a visible label use the quiet `--wg-border` plus the shared button shadow. Navigation translucency must fall back to solid surfaces for reduced transparency, increased contrast, forced colors, print, and browsers without backdrop filters.
- Reuse shared Svelte components in `frontend/src/lib/components` before adding new structures.
- Use `$ui-polish` from `.agent/skills/ui-polish/SKILL.md` for new UI views, UI redesigns, and focused UI reviews. Audit the current UI before proposing changes; preserve existing branding, design tokens, component libraries, reusable components, and these repository rules. When an audited screen is already good, report only evidence-backed issues and avoid speculative redesigns.
- Keep UI text localized where surrounding views use `resources/lang`.
- Preserve accessible labels, focus states, form errors, responsive behavior, and dark/theme behavior where present.
- Use Tailwind classes consistently with existing Svelte markup.
- Keep Svelte and TypeScript behavior small, typed, and bound to clear component ownership.
- Include loading, empty, validation, and error states for changed user workflows when relevant.
- Do not introduce unnecessary bundle weight.

## Documentation Rules

- Update documentation when setup, Docker operations, deployment, testing expectations, public behavior, API usage, or configuration changes.
- Keep root `README.md` concise and link expanded docs from `docs/`.
- Put setup and Docker operations in `docs/installation.md`.
- Put testing strategy in `docs/test-concept.md`.
- Put contribution workflow in `docs/contributing.md`.
- Do not make unverified claims or manually edit generated documentation.

## Git and Change Scope

- Use GitHub tools (MCP or `gh`) for issues, pull requests, reviews, and labels. Use local `git` for working-tree and branch operations.
- Record concrete current or future work as a GitHub issue before implementation. Implementation pull requests MUST reference the relevant issue and SHOULD use a closing keyword such as `Closes #123` when merging the pull request completes that issue.
- For every new feature and every user-facing, API, or MCP change, a tracking issue MUST be opened in `marcel-breuer/webguard-landingpage` before implementation, so its pages and feature copy are updated and the change is always logged there. Group related issues into one landing page issue and link the core issues. Update the landing page copy only after the change has shipped. Routine fixes, refactors, and dependency-only changes with no user-visible effect do not qualify.
- Check the repositories that depend on or mirror this one for every such change: `webguard-instance` (instance API contract and check payloads), `webguard-app` (external API and mobile behavior), `webguard-server-agent` (server health report API), and `portfolio` (project representation). Open a scoped issue in each affected repository before implementation, or note in the core issue that no change is needed. Do not silently assume sibling repositories are current.
- Keep changes limited to the task.
- Do not perform unrelated refactors or formatting of untouched files.
- Do not overwrite local changes you did not make.
- Do not use destructive Git commands unless explicitly requested.
- Deliver every implementation task through a branch and a pull request: commit, push, and open the pull request without waiting for further instruction. After the local pipeline steps pass and CI is green, enable auto-merge with `gh pr merge --auto --squash`. Do not tag or release without explicit instruction.
- Do not modify CI/CD, infrastructure, deployment, or security configuration unless required by the task.
- Keep changes small, reviewable, and easy to revert.
- Do not include AI-assistant, automation-tool, or code-generation branding in code comments, documentation, commit messages, PR text, or branch names unless explicitly required.

## Shared Skills

- Shared skills live under `.agent/skills/<skill-name>/SKILL.md`.
- Agents MUST read only the skills relevant to the current task.
- Skills are tool-independent and repository-specific.
- Skills MUST NOT override this file.
- Agents MUST NOT modify skills unless explicitly requested.
- Skill output must remain concise and token-efficient.

Start with `.agent/skills/README.md` when selecting skills.

## Agent Workflow

1. Read the task and acceptance criteria.
2. Read this file and any nearest local `AGENTS.md`.
3. Identify and read only relevant skills.
4. Inspect relevant files and existing patterns.
5. Evaluate architecture, dependencies, security, and validation risk.
6. Plan the smallest viable change.
7. Implement the change.
8. Add or update tests and documentation when required.
9. Run relevant validation commands.
10. Review the diff for unintended changes.
11. Report changes, validation, assumptions, and remaining risks concisely.

Agents MUST NOT begin implementation before checking applicable rules and skills.

## Definition of Done

A task is complete only when:

- Acceptance criteria are met.
- Architecture rules are followed.
- Relevant tests exist or a justified exception is reported.
- Required validation succeeds or skipped checks are disclosed with risk.
- Security and privacy requirements are met.
- Documentation is updated where required.
- No unintended files changed.
- Assumptions and remaining risks are stated.

## CI/CD Pipeline

CI runs tests, PHPStan, changed-file Pint, scoped frontend checks, the applicable topology smoke test, releases and tags.

Workflows:

| Workflow / job | Purpose |
| --- | --- |
| `ci.yml` / `changes` | Decides whether the topology smoke test or frontend checks are needed. Frontend scope uses `.github/scripts/should-run-frontend-checks.sh`; topology scope uses `.github/scripts/should-run-topology-smoke.sh`. |
| `ci.yml` / `tests` | Checks changed PHP files with Pint on pull requests, then runs PHPStan using the committed baseline and the full Pest unit and feature suite (`composer test`) in one CI Docker image. Pull requests may remove PHPStan baseline entries or lower their counts; new entries and increased counts fail CI. |
| `ci.yml` / `frontend` | For relevant pull requests and pushes to `main`, installs frontend dependencies from the frozen lockfile, runs `bun run test`, `bun run check`, `bun run build`, and `bun run budget`. Manual runs also execute these checks. |
| `ci.yml` / `topology` | SvelteKit container topology smoke test on every push to `main` and on pull requests that change runtime or infrastructure files. |
| `dependabot-auto-merge.yml` | Auto-merge for Dependabot pull requests (`pull_request_target`). Not a test or release step. |
| `tag.yml` | After a successful `CI` run on `main`, creates the next tag and publishes the GitHub release notes. Also supports manual backfill. |

Removed workflows and jobs:

| Removed | Reason |
| --- | --- |
| `ci.yml` / `quality` job | The previous combined quality job remains removed. Rector and the OpenAPI (Scribe) freshness check remain local checks; changed-file Pint and scoped frontend checks run through the `tests` and `frontend` jobs. |
| `coverage.yml` | Coverage report (Pest coverage, patch-coverage gate) and a nightly scheduled run. Report-only. |

Dependency notes: `tag.yml` depends on the `CI` workflow name and the `main` branch through `workflow_run`. Keep the name `CI`, existing job names, and the `main` branch trigger stable. Only `topology` and `frontend` depend on `changes`; the tests job remains independent. Frontend checks run on relevant pushes to `main`; Pint runs only on pull requests. If branch protection requires removed checks (`Quality`, `Coverage`), update the protection rules in GitHub settings. `.github/scripts/check-coverage.php` is unused by any workflow.

Rule: **Vor jedem PR lokal alle Pipeline-Schritte ausführen.** Run every remaining applicable pipeline step locally before opening a pull request: the `tests` job (`composer test`, `composer analyse`, and `bun install --frozen-lockfile` plus Pint on changed PHP files), the frontend job (`bun install --frozen-lockfile`, `bun run test`, `bun run check`, `bun run build`, and `bun run budget`) when frontend scope applies, the `topology` smoke test when its scope applies, and a syntax check of `tag.yml` and `ci.yml`. Report any step that cannot run locally and why.
