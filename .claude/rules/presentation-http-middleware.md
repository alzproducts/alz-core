---
paths:
  - "app/Presentation/Http/**/Middleware/**/*Middleware.php"
---

# Presentation — HTTP Middleware Rules

- DO state ordering constraints in the class docblock (`MUST run AFTER ValidateSupabaseJwtMiddleware`). **Why:** ordering is otherwise silent until a 500 in production.
- DO stash cross-middleware data on `$request->attributes`.
- DO compare every secret with `hash_equals`, whatever its variable is named (timing attacks).
