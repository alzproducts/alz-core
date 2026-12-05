---
paths:
  - "app/Infrastructure/**/Eloquent*Repository.php"
  - "app/Infrastructure/**/AbstractEloquentRepository.php"
---

# Eloquent Repository Rules

- DO check `$this->eloquentGateway` for an existing method before inlining `query()` / `transact()` or adding a helper; if none fits a compound predicate, add a primitive to `EloquentGateway`. **Why:** the gateway already encodes the read-vs-write transaction distinction.
- EXCEPTION: infrastructure-state repositories (sync cursors, singleton config) inject `EloquentGateway` directly and do not extend `AbstractEloquentRepository`. Canonical: `EloquentSyncCursorRepository`.
