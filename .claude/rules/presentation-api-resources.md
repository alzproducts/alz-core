---
paths:
  - "app/Presentation/Http/Api/Resources/**/*Resource.php"
---

# Presentation — API Resource Rules

- DO add `@mixin {DomainValueObject}` to the class docblock so `$this->resource` autocompletes.
- DO expose `public static function baseFields({VO} $vo): array` on the list resource, and compose the detail resource as `baseFields(...) + conditionalIncludes(...) + ['meta' => ...]`, for top-level entities with list and detail endpoints.
- EXCEPTION: nested resources used via `::collection(...)` are single-tier, with no `baseFields()` or detail variant. Canonical: `ProductVariationResource`.
- DO guard optional fields with `$result->hasInclude({EntityInclude}::Foo)`, never inline null-checks; the include enum is the contract.
- DO wrap the detail resource around a use-case Result when it carries the domain object and the includes list; wrap the raw VO only when there are no conditional includes.
