---
paths:
  - "tests/Unit/Application/**"
  - "tests/Feature/Application/**"
---

# Tests — Application Suite Has No Database

- DO NOT use a database here: no `RefreshDatabase`, `DatabaseTransactions` or other database trait, inherited ones included, and no `assertDatabaseHas`-style assertion. **Why:** `ApplicationSuiteDatabaseTest` fails the whole suite on one.
- DO mock the repository or gateway interface the class depends on. Test the query itself under `tests/Feature/Infrastructure/`.

Canonical: `tests/Feature/Application/Auth/TestUserPersonaResolverTest.php`
