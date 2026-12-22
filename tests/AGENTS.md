# Testing Guide

Read `tests/TestingStrategy.md` before writing tests; it holds the per-layer policy.

`make test-integration` needs this checkout's database seeded by `make db-reset-full` (which runs `dev:seed-fake`); in an unpaired worktree, run `make db-up` first.

## Running one test file

- `php vendor/bin/pest --no-progress --no-coverage <test file>`, with `BYPASS_FINALS=1` in front for a `bypass-finals` group test. Without `--no-coverage`, a machine with no coverage driver (every cloud session) prints only a warning and exits 1.
- A database test in a worktree: put `bin/worktree-db` in front of `php`.
- A test that needs no database or Redis runs as soon as `vendor/autoload.php` exists, before `make install` finishes.

## Assertions and mutation testing

- Never use `Queue::assertPushed` or `Bus::assertDispatched` (or their `On` and `Times` forms) on a `ShouldBeUnique` job: lock contention makes them flaky. Set `cache.default` to `array` and count `Queue::pushed(...)` (canonical: `SyncShopwiredOrderJobTest`), or expect the call on a mocked dispatcher contract.
- Mutation testing (Pest Mutate) exists to catch the weak assertions AI-generated tests tend to carry, such as a lone `assertNotNull($result)`. Assert the actual value.
- Run `make mutate-domain` and `make mutate-app` after writing tests, and fix the escaped mutants in the classes you changed. `make help` lists the mutation and coverage targets.
- After writing tests for a feature, run `make test-coverage` before opening a PR.

## Advanced tests

- `bin/advanced-tests` runs the CPU-heavy tests in `tests/Advanced/`, which no normal gate runs: a bug they find also gets an ordinary regression test with its fix.
- Add one as a `*Properties.php` class extending `AbstractPropertyTestCase`, listed in `tests/Advanced/suites.json`. Work out expected values independently of the code under test.
- Generate numbers with `WholeNumber::between()`, not Eris's `choose()`, which barely shrinks. Never use `Generators::regex()`: it needs a package this repo does not install.

## Coverage

- Exclude files in the coverage configs; use `@codeCoverageIgnore` in source only for one-offs.

## Debugging test failures

When the pre-push hook reports "Tests failed!" but every test looks to pass:

- Check Redis first (`make redis`); with it down, cache tests fail silently under `--parallel`.
- `--parallel` hides warnings, and `failOnWarning="true"` in `phpunit.xml` turns any PHPUnit warning into exit code 1. Rerun each file the hook listed on its own (§Running one test file) with output redirected to a file under `tmp/`, strip colour codes, and read the tail.
- A "not a valid target for code coverage" warning means `#[CoversClass]` names a class that `phpunit.xml` excludes; use `#[CoversNothing]`.
- A skipped test (`markTestSkipped()`) under `--parallel` may exit 1; investigate the skip or exclude the test from parallel runs.
- `make test-changed` reproduces the pre-push run.
- `GITHOOKS_DEBUG_OUTPUT`, `GITHOOKS_DEBUG_COMMANDS` and `GITHOOKS_OUTPUT_ERRORS` in `.env` debug the `igorsgm/laravel-git-hooks` package's own analyzers only; the custom `AbstractProcessHook` hooks (Pest, PHPStan, Deptrac, TLint pre-push) ignore them.

## Mocking third-party SDKs

- Mock the SDK method's declared return type exactly, with `onlyMethods()` for methods the real class has.
- Set protected properties on SDK exceptions with `ReflectionProperty`.
