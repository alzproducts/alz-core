---
paths:
  - "app/Domain/**/*ValueObject*.php"
  - "app/Domain/**/ValueObjects/*.php"
---

# Domain — Value Object Rules

- DO declare the class `final readonly`; if it has a property hook, mark each non-hooked property `readonly` individually.
- DO route named constructors and `from*` factories through the private `__construct` that holds the `Assert::*` guards.
- EXCEPTION: `fromTrusted()` (`Guid`, `IntId`, `Uuid`, `Sku`, `Gtin`) is the sanctioned path for values already validated upstream. DO NOT add any other trusted or raw construction path.
- DO NOT add instance methods implying unsafe state (`isValid()`, `isUsable()`, `check()`): a constructed VO is always safe.
- DO use domain types over primitives in constructor parameters when a VO exists for the concept.
- DO NOT add `toArray()` / `toJson()` that commit to a wire format (snake_case keys, `->value`, `->format(...)`); Presentation resources own wire format.
- DO return native types, other VOs or Domain enums from Domain methods, and add typed accessors (`name()`, `label()`, `rawValue()`) so consumers format.
- EXCEPTION: a structural `toArray()` of native types only, used internally, with a comment saying why.
