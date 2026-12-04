# Testing Strategy

Test what matters, not what the type system already guarantees. The project is a solo-developer codebase with strict types, PHPStan at max level and enforced layer boundaries, so a test earns its place by catching what static analysis cannot: incorrect business logic, wrong calculations, edge cases, integration contract violations and regressions. A test that only verifies what PHPStan guarantees is ceremony.

Coverage and mutation gates are set in the `Makefile` and `codecov.yml`; this file holds the judgment on what to test per layer.

## Domain

- Pure business logic, where bugs are logic bugs the type system cannot see. Test thoroughly.
- Unit tests with no mocking; these are pure functions.
- Test value object validation (edge and boundary values), calculations, domain rules and exception conditions.
- Example: PHPStan knows `CampaignMetrics` returns a `float`; only a test proves the micros-to-dollars division is right.
- Mutation testing applies, strictly.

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

## Excluded from coverage

Service providers, exception classes, simple DTOs, git hooks and config files carry no testable logic.

## Should I write a test?

1. Domain logic: thorough unit tests with edge cases.
2. Application business rules: unit tests for the rules and transformations; minimal or none for pure orchestration with no branching.
3. Infrastructure: one or two integration tests at the boundary.
4. Presentation: a feature test for a critical path; skip pure delegation.
5. Would PHPStan catch this bug? If yes, probably no test; if no, probably a test.

## Test-first

Under TDD (`/tdd-php`) every layer is written test-first, and the layer sets the depth: Domain and Application get many cycles; Infrastructure and Presentation get one or two (happy path and error path at the boundary, or route, auth gate and response shape). Light means fewer cycles, not skipping the test.

## Revisit when

The team grows, churn rises in an area, bugs escape to production, or the PHPStan level drops.

The goal is a small, fast suite that catches real bugs, not a large, slow one that catches mock configuration errors.
