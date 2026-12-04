---
paths:
  - "app/Infrastructure/**/Requests/*.php"
---

# Infrastructure — Request Class Rules

- DO declare the class `final readonly` with a private constructor and a `public static` factory as the only entry point.
- DO name the factory after its input source (`fromCommand`, `fromDomain`, `fromResolved`); see neighbouring requests.
- DO accept domain types in the factory and extract scalars inside.
- DO return an API-shaped array from `toArray()` using the third party's key names.
- DO expose `public static buildBulkPayload(...)` for bulk endpoints, mirroring the bulk client method's parameters.
- DO NOT resolve anything (SKU lookups, name-to-ID, container calls) or add business logic. **Why:** orchestration is a UseCase concern; a Request is structural mapping.
- EXCEPTION: pure wire-shape options objects named `*Options.php` may skip the factory. Canonical: `OrderStatusUpdateOptions`.
