---
paths:
  - "app/Application/Contracts/**/*Repository*.php"
---

# Repository Contract Interface Rules

- DO include `DatabaseOperationFailedException`, `DuplicateRecordException` and `ExternalServiceUnavailableException` in `@throws` on any interface (write or query) whose implementation calls `DatabaseGateway::transact()` / `query()`.
- DO include every translated domain exception on interfaces backed by an external-API transport.
- DO extend `RepositoryWriteInterface` on `*RepositoryInterface` and expose only write operations (`save`, `delete`, `upsert`).
- EXCEPTION: infrastructure-state repositories (sync cursors, singleton config) may omit it. Canonical: `SyncCursorRepositoryInterface`.
- DO accept the merge-patch command shape for partial-update writes (`application-commands.md`).
- DO NOT extend `RepositoryWriteInterface` or declare `save` / `update` / `delete` / `upsert` on `*QueryRepositoryInterface`; pair its implementation with a `*ViewModel`.
