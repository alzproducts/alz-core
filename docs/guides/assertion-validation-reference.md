# Assertion & Validation Reference

- Runtime assertions (`assert()`, `webmozart/assert`) are for internal contracts, private-method preconditions, class invariants and logical impossibilities. Never for user input, API parameters, security checks or business validation.
- `@phpstan-assert` annotations are for type narrowing and custom validation function contracts.
- Validation of user input, API requests and responses, external data and security boundaries uses the Laravel Validator, or Spatie Data attributes in Presentation.

## Layer rules

| Layer | Validation approach |
|-------|---------------------|
| Domain | `webmozart/assert` for invariants, domain exceptions for business rules |
| Application | Let exceptions bubble, validate orchestration contracts |
| Infrastructure | Laravel Validator for external data, translate to domain exceptions |
| Presentation | Spatie Data DTOs for HTTP input, validate command arguments |
