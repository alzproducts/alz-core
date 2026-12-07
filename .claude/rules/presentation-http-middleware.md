---
paths:
  - "app/Presentation/Http/**/Middleware/**/*Middleware.php"
---

# Presentation — HTTP Middleware Rules

- DO state ordering constraints in the class docblock (`MUST run AFTER ValidateSupabaseJwtMiddleware`). **Why:** ordering is otherwise silent until a 500 in production.
- DO stash cross-middleware data on `$request->attributes`.
- DO use `hash_equals` for a secret held in a variable whose name does not say secret, signature, hmac, token, password or bypass; the lint catches only those names (timing attacks).
