---
paths:
  - "app/Domain/**/*.php"
---

# Domain — New Class Placement Gate

A new class under `app/Domain/` must do at least one of: enforce an invariant, carry business logic (decisions, rules, derivations), or be reasoned about by callers in domain terms. Otherwise it does not belong in Domain.

- EXCEPTION: a class held by another Domain class as property, constructor parameter or `list<X>` element type stays in Domain. **Why:** moving it would make the Domain parent import Application.
- Behaviour-free classification enums go to `App\Application\{Feature}\Enums`. Canonical: `AdPlatform`.
- Layer-boundary data shapes go to `App\Application\{Feature}\DTOs`.
- `App\Domain\*\Commands` is a permitted Domain subdirectory (`phparkitect.php`); Application `Commands` is the default home for write-operation parameter objects.
