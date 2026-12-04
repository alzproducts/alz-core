---
paths:
  - "app/Application/**/*UseCase.php"
---

# Application — UseCase Rules

- DO open `execute()` with an `info` log as its first statement, before guard clauses and early returns. **Why:** a silent early return is otherwise indistinguishable from the use case never running.
- DO close `execute()` with an `info` log right after the last side-effect, carrying only data new at that point (created IDs, resolved outcomes).
- DO return a typed `{Feature}Result` when reporting per-item outcomes; DO NOT return array shapes like `['failed' => ..., 'skipped' => ...]`.
- Feature subdirectory: keep `execute()` pipeline, pre-flight validation and side-effects in the UseCase.
- DO make Transformers pure static functions (no dependencies, no side effects).
- DO give Resolvers only the dependency they need; place shared ones in `{Integration}/Resolvers/`.
- DO NOT add Services except for stateful logic or cross-concern coordination.
