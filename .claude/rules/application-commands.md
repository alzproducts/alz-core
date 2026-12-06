---
paths:
  - "app/Application/**/Commands/*Command.php"
---

# Application — Command Rules

- DO type every property with the domain value types in `app/Domain/AGENTS.md`, never primitives. **Why:** primitives leak down the dispatch chain and are hard to retrofit.
- DO update callers and callees when introducing domain types; wrapping at the boundary (`new Guid($id)` in the use case, `->value` in the dispatcher) is expected.

## Merge-patch commands (RFC 7396: fields individually optional, `null` clears the column)

- DO model the change set with `array<value-of<{Field}Enum>, scalar> $valuesToSet` and `list<{Field}Enum> $columnsToClear`; DO NOT use nullable per-property fields plus a `$touchedKeys` list. **Why:** that shape overloads `null` and leaks column names across layers.
- DO add one field enum per write-target table, backed by DB column names, implementing `ClearableColumnInterface`.
- DO assert in the constructor, via `AssertsMergePatchColumnsTrait`, that no column is in both maps and every cleared column is clearable.

Canonical: `SaveCustomFieldGeneralSettingsCommand`.
