---
paths:
  - "app/Infrastructure/**/*ResponseParserTrait.php"
---

# Infrastructure — Response Parser Trait Rules

- DO wrap `{DTO}::from($raw)` in try-catch and translate Spatie parse failures to `InvalidApiResponseException`; `LinnworksResponseParserTrait::mapDtosFromArray()` shows the exception class currently caught.
- DO log every parse failure; `alz.responseParserLog` checks the level and context.
- DO NOT retry on parse failure: it is a permanent API-contract violation.
