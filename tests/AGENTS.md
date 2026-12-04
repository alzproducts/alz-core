# Testing Guide

Read `tests/TestingStrategy.md` before writing tests; it holds the per-layer policy and the "should I write a test?" framework.

`make test-integration` needs this checkout's database seeded by `make db-reset-full` (which runs `dev:seed-fake`); in an unpaired worktree, run `make db-up` first.

## Assertions and mutation testing

- Mutation testing (Pest Mutate) exists to catch the weak assertions AI-generated tests tend to carry, such as a lone `assertNotNull($result)`. Assert the actual value.
- Run `make mutate-domain` and `make mutate-app` after writing tests, and fix escaped mutants until the target's minimum score passes. `make help` lists the mutation and coverage targets.
- EqualIdentical mutants: use `assertSame()`, not `assertEquals()`.
- After writing tests for a feature, run `make test-coverage` before opening a PR.

## Coverage

- Test runtime business logic, error paths, transformations and API interactions; exclude boot-time validation, framework boilerplate and deployment config.
- Data containers with no logic (events, simple Results, delegating UseCases) are excluded; anything with validation, branching or transformation is tested.
- Add an exclusion to the layer config (`phpunit-domain.xml` or `phpunit-app.xml`), to `phpunit.xml` and to `codecov.yml`; use `@codeCoverageIgnore` in source only for one-offs.

## ShouldBeUnique jobs

- Never assert `Queue::assertPushed` or `Bus::assertDispatched` on a `ShouldBeUnique` job: cache lock contention and `PendingDispatch::__destruct()` timing make it fail intermittently in parallel workers.
- Use `Queue::fake()` and verify the happy path with a Mockery expectation (such as a logger mock) on the line after the dispatch.

## Debugging test failures

When the pre-push hook reports "Tests failed!" but every test looks to pass:

- Check Redis first (`make redis`); with it down, cache tests fail silently under `--parallel`.
- `--parallel` hides warnings, and `failOnWarning="true"` in `phpunit.xml` turns any PHPUnit warning into exit code 1. Rerun sequentially (`php vendor/bin/pest --no-progress`) with output redirected to a file under `tmp/`, strip colour codes, and read the tail.
- A "not a valid target for code coverage" warning means `#[CoversClass]` names a class that `phpunit.xml` excludes; use `#[CoversNothing]`.
- A skipped test (`markTestSkipped()`) under `--parallel` may exit 1; investigate the skip or exclude the test from parallel runs.
- `make test-changed` reproduces the pre-push run.
- `GITHOOKS_DEBUG_OUTPUT`, `GITHOOKS_DEBUG_COMMANDS` and `GITHOOKS_OUTPUT_ERRORS` in `.env` debug the `igorsgm/laravel-git-hooks` package's own analyzers only; the custom `AbstractProcessHook` hooks (Pest, Deptrac, TLint pre-push) ignore them.

## Mocking third-party SDKs

- Mock the SDK method's declared return type exactly, with `onlyMethods()` for methods the real class has.
- Set protected properties on SDK exceptions with `ReflectionProperty`.
