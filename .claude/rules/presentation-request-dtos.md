---
paths:
  - "app/Presentation/Http/**/DTOs/**/*RequestDTO.php"
---

# Presentation — Request DTO Rules

- DO extend `Spatie\LaravelData\Data` and declare the class `final` (not `final readonly`; the convention is per-property `public readonly`).
- DO give properties defaults where the endpoint accepts omission.
- DO use attribute-form validation on scalar properties and `public static function rules()` for array-keyed payloads.
- DO use `RejectsUnknownFieldKeysTrait` with `allowedFieldKeys()` for a closed-set `fields` map.
- DO use `ValidatesIncludesTrait` with `allowedIncludes()` and `public readonly ?string $include = null` for endpoints accepting `include=`.
- DO declare query-string boolean filters as `#[Nullable, BooleanType] public readonly ?bool $flag = null`; clients send `1`/`0`. **Why:** Laravel's `boolean` rule rejects `true`/`false` strings with a 422. Canonical: `ListProductsRequestDTO`.
- DO expose `toCommand()` on DTOs mapping 1:1 to a command; hold wire types on the DTO and build VOs, enums and Money inside it. Canonical: `CostPriceItemDTO`.
- DO follow the merge-patch shape for partial-update DTOs (`application-commands.md`).
