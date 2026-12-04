---
paths:
  - "app/Infrastructure/**/Eloquent*Repository.php"
  - "app/Infrastructure/**/AbstractEloquentRepository.php"
---

# Eloquent Repository Rules

- DO check `$this->eloquentGateway` for an existing method before inlining `query()` / `transact()` or adding a helper; if none fits a compound predicate, add a primitive to `EloquentGateway`. **Why:** the gateway already encodes the read-vs-write transaction distinction.
- DO use `transact()` for inline writes and `query()` for inline reads.
- DO make a new repository `final`, extending `AbstractEloquentRepository` and implementing `<Thing>RepositoryInterface`.
- EXCEPTION: infrastructure-state repositories (sync cursors, singleton config) inject `EloquentGateway` directly as a `final readonly class` and do not extend the abstract. Canonical: `EloquentSyncCursorRepository`.
- DO NOT override `save()` unless the entity has child relations, or `saveMany()` unless coordinating multi-table transactions.
- DO NOT inline field-by-field domain-to-model mapping; spread the model's mapper output alongside any parent FK or upsert key the repository adds.
- DO read via `$model->toDomain()`; DO NOT define a private `fromModel()` / `toEntity()` on the repository.
- EXCEPTION: complex models with loaded relations delegate to a standalone `*ModelMapper`. Canonical: `OrderModelMapper`, `ProductModelMapper`.