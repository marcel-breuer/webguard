# Contributing

Contributions are welcome. Please keep changes focused, tested, and easy to review.

## Workflow

1. Fork the repository.
2. Create or select a GitHub issue for the feature or bug fix, then create a branch for it.

   ```bash
   git checkout -b feature-or-bugfix-name
   ```

3. Make the change and add tests for the behavior.
4. Follow the [test concept](test-concept.md) and run the relevant test suite.
5. Apply the [UI quality checklist](ui-quality-checklist.md) to user-facing changes.

   ```bash
   php artisan test
   ```

   Pull requests run PHPStan and the full Pest suite without coverage
   instrumentation. Pint checks only changed PHP files on pull requests.
   Frontend type checks, production builds, and JavaScript budgets run when
   frontend or check-defining files change; relevant pushes to `main` run the
   same frontend checks. The Docker topology smoke test runs for relevant
   runtime and infrastructure changes.

   Rector remains local. Pint is check-only in CI for changed PHP files; apply
   its corrections locally before pushing:

   ```bash
   ./vendor/bin/rector process
   bun install --frozen-lockfile
   ./vendor/bin/pint --parallel
   ```

   After CI pipeline changes, review the latest 20 successful pull-request
   runs in GitHub Actions. The target is a median duration of at most four
   minutes and a P95 of at most six minutes; record any deviation, its cause,
   and a follow-up issue in the related pull request.

5. Commit with a descriptive Conventional Commits message.
6. Push the branch to your fork.
7. Open a pull request against the original repository's `main` branch. Reference the issue in the pull request description and use a closing keyword such as `Closes #123` when the pull request fully resolves it.

## Expectations

- Write tests for new behavior and regressions.
- Keep existing tests passing.
- Prefer small pull requests with clear scope.
- Document user-facing behavior changes in the relevant docs file.

## Static analysis

PHPStan with Larastan runs at level 8 over `app`, `config`, and `routes` (`composer analyse`). The PHPStan step of the CI `Tests and PHPStan` job fails on any error outside the baseline.

Legacy findings that predate level 8 are recorded in `phpstan-baseline.neon`, which `phpstan.neon` includes. The baseline policy is:

- New and changed code must pass without adding baseline entries. Fix the type, docblock, or null-safety issue instead of ignoring it.
- Do not add inline `@phpstan-ignore` comments or `ignoreErrors` rules to bypass a finding.
- Regenerate the baseline after fixing findings: run `composer analyse -- --generate-baseline=phpstan-baseline.neon`. CI allows entries to be removed or counts lowered, and rejects new entries or increased counts (`.github/scripts/check-phpstan-baseline.py`; run it locally with `git show origin/main:phpstan-baseline.neon > /tmp/base.neon && python3 .github/scripts/check-phpstan-baseline.py /tmp/base.neon phpstan-baseline.neon`).
- Fixing code that is covered by baseline entries should remove those entries in the same pull request. PHPStan reports entries that no longer match.
