---
paths:
  - "app/Domain/**/Exceptions/**/*.php"
---

# Domain — Exception Class Rules

- DO extend `\LogicException` for programming errors (impossible states, coded mismatches). **Why:** it signals the code is wrong, not the runtime.
