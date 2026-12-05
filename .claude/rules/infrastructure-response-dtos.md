---
paths:
  - "app/Infrastructure/**/Responses/**/*Response.php"
---

# Infrastructure — Response DTO Rules

- DO implement `DomainConvertibleInterface::toDomain()` when the response maps to a Domain VO. **Why:** the `*ResponseParserTrait` calls it on every parsed item; omitting it breaks the parser silently.
