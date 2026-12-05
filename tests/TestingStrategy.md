# Testing Strategy

Test what matters, not what the type system already guarantees. With strict types, PHPStan at max level and enforced layer boundaries, a test earns its place by catching what static analysis cannot: incorrect business logic, wrong calculations, edge cases, integration contract violations and regressions. A test that only verifies what PHPStan guarantees is ceremony.

Coverage and mutation gates are set in the `Makefile` and `codecov.yml`; this file holds the judgment on what to test per layer.

## Domain

- Pure business logic, where bugs are logic bugs the type system cannot see. Test thoroughly.
- Unit tests with no mocking; these are pure functions.
- Test value object validation (edge and boundary values), calculations, domain rules and exception conditions.
- Example: PHPStan knows `CampaignMetrics` returns a `float`; only a test proves the micros-to-dollars division is right.

## Application

- Unit tests that mock Domain interfaces only, never Infrastructure.
- Test transformations, workflow branches, orchestration decisions and error paths.
- Skip pure delegation and job dispatch mechanics.
- A UseCase orchestrates and a Service computes. A `SyncAdSpendUseCase` that calls fetch, transform and send in sequence has little to test; the `AdSpendTransformer` it calls has real logic.
- Mutation testing targets Services and Transformers. Do not chase mutation scores on UseCase classes.

## Infrastructure

- Mostly glue: heavy mocking verifies mock setup, not behaviour.
- Integration tests with `Http::fake()` at the external boundary only.
- One happy path, one error path, and rate limiting where it applies. `ReviewsIoClient` needs two or three tests, not fifteen on URL building and header setting.
- Do not test every internal method, parameter construction in isolation or retry details; trust the framework.
- No mutation testing: mutations in HTTP calls do not indicate test weakness.

## Presentation

- Thin: it receives input, delegates and formats output.
- Feature and smoke tests for route registration, authentication and authorisation, response shape and critical journeys.
- Skip every-controller-method tests, delegating middleware and console commands that only dispatch jobs.
- No mutation testing.

## Test-first

Under TDD every layer is written test-first, and the layer sets the depth: Domain and Application get many cycles; Infrastructure and Presentation get one or two (happy path and error path at the boundary, or route, auth gate and response shape). Light means fewer cycles, not skipping the test.

