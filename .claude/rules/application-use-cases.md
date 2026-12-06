---
paths:
  - "app/Application/**/*UseCase.php"
---

# Application — UseCase Rules

- DO open `execute()` with an `info` log as its first statement, before guard clauses and early returns. **Why:** a silent early return is otherwise indistinguishable from the use case never running.
- DO close `execute()` with an `info` log right after the last side-effect, carrying only data new at that point (created IDs, resolved outcomes).
