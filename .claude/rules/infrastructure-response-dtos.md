---
paths:
  - "app/Infrastructure/**/Responses/**/*Response.php"
---

# Infrastructure — Response DTO Rules

- DO declare the class `final` (not `final readonly`) extending `Spatie\LaravelData\Data`.
- DO implement `DomainConvertibleInterface::toDomain()` when the response maps to a Domain VO. **Why:** the `*ResponseParserTrait` calls it on every parsed item; omitting it breaks the parser silently.
- DO implement `DtoConvertibleInterface::toDto()` when the target is an Application DTO (data the Domain does not model); the client invokes it manually.
- DO NOT return an Application DTO from `toDomain()`.
- DO use class-level `#[MapInputName(...)]` with a mapper fitting the wire shape (see neighbouring DTOs).
- DO let parse failures propagate from `::from(...)`; the parser trait translates them.
