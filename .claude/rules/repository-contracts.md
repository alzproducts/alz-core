---
paths:
  - "app/Application/Contracts/**/*Repository*.php"
---

# Repository Contract Interface Rules

- DO include `DatabaseOperationFailedException`, `DuplicateRecordException` and `ExternalServiceUnavailableException` in `@throws` on any interface (write or query) whose implementation calls `DatabaseGateway::transact()` / `query()`.
- DO include every translated domain exception on interfaces backed by an external-API transport.
