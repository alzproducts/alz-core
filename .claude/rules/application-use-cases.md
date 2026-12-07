---
paths:
  - "app/Application/**/*UseCase.php"
---

# Application — UseCase Rules

- DO close `execute()` with an `info` log right after the last side-effect, carrying only data new at that point (created IDs, resolved outcomes).
