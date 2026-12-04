---
paths:
  - "app/Infrastructure/**/Models/*ViewModel.php"
---

# Eloquent View-Model Rules

ViewModels are read-only Eloquent models over PostgreSQL views.

- DO set `$table` schema-qualified to the view (`'catalog.orders_view'`); the schema rule does not flag a missing `$table`.
- DO set `$incrementing = false` and `$keyType = 'string'` for UUID-keyed views.
- DO document each view column with `@property`.
- DO NOT implement `EloquentDomainMappableInterface`.
- DO NOT call `save()`, `update()`, `insert()` or `delete()`; use the paired write model.
