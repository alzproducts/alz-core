---
paths:
  - "app/Presentation/Console/Commands/**/*.php"
---

# Presentation — Console Command Rules

- DO return `self::SUCCESS` or `self::FAILURE` from `handle()`, never `void` or integer literals.
- DO catch domain exceptions in `handle()` and render `$this->error(message)` plus a `$this->line("  Check: ...")` resolution hint; DO NOT rethrow, or catch just to log (the framework logs unhandled exceptions). **Why:** unhandled exceptions render raw stack traces instead of operator guidance.
- DO delegate to a use case; commands are thin parsers and presenters.
- DO catch the boundary `ValueError` when parsing an enum option and print the valid values.
- DO use a multi-line `$signature` and a one-line `$description`.
- DO expose `--dry-run` on commands that dispatch jobs or mutate external systems.
- DO add a "PRODUCTION ONLY — run by a human in production" block to the class docblock when the command writes to live third-party systems. **Why:** local runs with production credentials leave the audit trail in the wrong database.
