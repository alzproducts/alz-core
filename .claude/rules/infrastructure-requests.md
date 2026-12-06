---
paths:
  - "app/Infrastructure/**/Requests/*.php"
---

# Infrastructure — Request Class Rules

- DO NOT resolve anything (SKU lookups, name-to-ID, container calls) or add business logic. **Why:** orchestration is a UseCase concern; a Request is structural mapping.
