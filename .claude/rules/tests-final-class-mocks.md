---
paths:
  - "tests/**/*Test.php"
---

# Tests — Mocking Final Classes

- DO tag a test class `#[Group('bypass-finals')]` when it mocks a final or readonly class, directly or through a setUp helper or shared trait. **Why:** BypassFinals turns opcache off, so only that group's run (`BYPASS_FINALS=1`) has it; elsewhere the mock fails as final.

Canonical: `tests/Unit/Infrastructure/QuickBooks/QuickBooksTransportTest.php`
