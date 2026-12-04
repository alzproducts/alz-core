# Validation System Guide

Contracts and traits live in `app/Domain/Shared/Validation/`; validators sit beside their concept in `Validators/` subdirectories. Copy an existing validator and its result as the template.

## Design decisions

- `validate()` takes no parameters: domain objects arrive through the constructor, so aggregates call `validate()` on children generically. Validators are short-lived objects, never singletons.
- Every result implements `DescribableValidationResultInterface`; aggregates treat all children uniformly.
- `ValidationFailedException` is a dumb carrier of the pre-formatted `reason` and `context` from the result.
- `reason()` is for developers (logs, Sentry, exception messages), never user-facing. Presentation builds its own messages from `context()`.
- `context()` holds serialisable data (strings, not objects).
- Aggregate results use `AggregatesChildResultsTrait`: `childResults()` keys become `context()` keys.
- Name aggregate validators `*AggregateValidator`.

## Consumption

- Soft path: `$result = (new XValidator(...))->validate(); if ($result->failed()) { ... }`, reading domain-specific accessors on the result.
- Strict path: `(new XValidator(...))->validate()->orFail();` throws `ValidationFailedException` on failure.

## Domain and Application validators

- Domain validators take pure domain objects only and are built with `new` in the use case (`Domain/*/Validators/`).
- Application validators (`Application/*/Validators/`) also take services: the use case passes DI-resolved services through the constructor. Same contracts otherwise.

## Tests

Place in `tests/Unit/Domain/{Concept}/Validators/`. Cover pass, fail with the domain-specific data, empty input, `orFail()` on both outcomes, and `reason()` and `context()` content.
