---
paths:
  - "app/Infrastructure/**/Models/*Model.php"
  - "!app/Infrastructure/**/Models/*ViewModel.php"
---

# Eloquent Write-Model Rules

Read-only `*ViewModel.php` files: `eloquent-view-models.md`.

- DO `use HasUuids` for UUID primary keys.
- DO use a `casts()` method with `#[Override]`, not `$casts`; cast timestamps as `immutable_datetime`, never `datetime`.
- DO set `protected $guarded = [];` (internal sync models take no user input).
- DO implement `EloquentDomainMappableInterface`.
- DO use `AutoDomainMappingTrait` for 1:1 snake/camel mappings, implementing only `domainClass()`.
- DO NOT use the trait with nested VOs or enum conversions; delegate to a `*ModelMapper` under `app/Infrastructure/{Integration}/Mappers/` (`MapperHelperTrait` for enum parsing with fallback logging).
- DO name the attribute method `fromDomainAttributes(object $entity): array` when implementing the interface, `attributesFromDomain(SpecificType $t): array` otherwise.
- DO NOT include the parent FK or upsert key in the mapping; the repository adds it.
- DO include `created_at` / `updated_at` when the mapper feeds `insertMany()`, since bulk insert bypasses Eloquent timestamps.
