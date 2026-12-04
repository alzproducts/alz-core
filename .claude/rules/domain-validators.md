---
paths:
  - "app/Domain/**/Validators/*.php"
---

# Domain — Validator + Validation-Result Rules

- DO use `AggregatesChildResultsTrait` on aggregate results that compose child results; DO NOT also use `ThrowsOnValidationFailureTrait` (the aggregate trait includes it).
