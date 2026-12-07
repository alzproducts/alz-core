---
paths:
  - "app/Domain/**/*ValueObject*.php"
  - "app/Domain/**/ValueObjects/*.php"
---

# Domain — Value Object Rules

- DO validate on every construction path; `Guid`, `Uuid` and `IntId` always validate (`new Guid($id)`, `IntId::from($id)`).
- EXCEPTION: `Sku::fromTrusted()` and `Gtin::fromTrusted()` take values already validated upstream.
- DO NOT add a `toArray()` that commits to a wire format (snake_case keys, `->value`, `->format(...)`); Presentation resources own wire format.
- EXCEPTION: a structural `toArray()` of native types only, used internally, with a comment saying why.
