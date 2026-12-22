---
paths:
  - "tests/Unit/Application/**"
  - "tests/Feature/Application/**"
---

# Tests — Application Suite Has No Database

- DO NOT use a database here: no database trait (`RefreshDatabase` and the like, inherited ones included) or database assertion. **Why:** `ApplicationSuiteDatabaseTest` fails on one.
- DO mock the repository or gateway interface the class depends on. Test the query itself under `tests/Feature/Infrastructure/`.

Canonical: `tests/Unit/Application/Shopwired/UseCases/Webhooks/DeleteBrandUseCaseTest.php`
