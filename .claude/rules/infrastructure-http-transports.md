---
paths:
  - "app/Infrastructure/**/*Transport.php"
  - "!app/Infrastructure/**/Logging*Transport.php"
---

# Infrastructure — HTTP Transport Rules

- DO log technical details (status code, message) before translating to a Domain API exception. **Why:** that context does not survive the Domain exception.
- DO reuse the existing status-to-exception translation matrix (see `LinnworksHttpTransport`, `ShopwiredHttpTransport`); DO NOT invent a Domain API exception where one exists for the condition.
- DO NOT catch just to log and rethrow the raw SDK exception.
