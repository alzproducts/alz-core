---
paths:
  - "app/Domain/**/Exceptions/**/*.php"
---

# Domain — Exception Class Rules

- DO make concrete exceptions `final` with `readonly` constructor-promoted properties carrying business context; abstract bases are not final.
- DO keep messages static strings, with no interpolated IDs or names. **Why:** Sentry groups by message; interpolated values explode the group count.
- DO surface dynamic data via readonly properties returned from `context(): array`.
- DO extend `\LogicException` for programming errors (impossible states, coded mismatches). **Why:** it signals the code is wrong, not the runtime.
