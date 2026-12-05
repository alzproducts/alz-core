---
paths:
  - "app/Domain/**/*ValueObject*.php"
  - "app/Domain/**/ValueObjects/*.php"
---

# Domain — Value Object Rules

- `fromTrusted()` (`Sku`, `Gtin`) is the sanctioned path for values already validated upstream. DO NOT add any other trusted or raw construction path; `Guid`, `Uuid` and `IntId` always validate (`new Guid($id)`, `IntId::from($id)`).
- DO NOT add `toArray()` / `toJson()` that commit to a wire format (snake_case keys, `->value`, `->format(...)`); Presentation resources own wire format.
- EXCEPTION: a structural `toArray()` of native types only, used internally, with a comment saying why.
