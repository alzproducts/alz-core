---
paths:
  - "app/Presentation/Console/Commands/**/*.php"
---

# Presentation — Console Command Rules

- DO expose `--dry-run` on commands that write to external systems without dispatching a job.
- DO add a "PRODUCTION ONLY — run by a human in production" block to the class docblock when the command writes to live third-party systems. **Why:** local runs with production credentials leave the audit trail in the wrong database.
