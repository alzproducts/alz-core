---
paths:
  - "app/Presentation/Http/**/DTOs/**/*RequestDTO.php"
---

# Presentation — Request DTO Rules

- DO declare query-string boolean filters as `#[Nullable, BooleanType] public readonly ?bool $flag = null`; clients send `1`/`0`. **Why:** Laravel's `boolean` rule rejects `true`/`false` strings with a 422. Canonical: `ListProductsRequestDTO`.
