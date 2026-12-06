---
paths:
  - "app/Presentation/Http/**/Middleware/**/*Middleware.php"
---

# Presentation — HTTP Middleware Rules

- DO use `final readonly class` when the middleware holds only injected dependencies. Canonical: `DetectRefreshMiddleware`.
- DO state ordering constraints in the class docblock (`MUST run AFTER ValidateSupabaseJwtMiddleware`). **Why:** ordering is otherwise silent until a 500 in production.
- DO stash cross-middleware data on `$request->attributes`.
- DO return `new ApiErrorResponseDTO(...)->toJsonResponse()` for rejections, not a raw `JsonResponse(['error' => ...])`, to keep the shared error envelope.
- DO use `hash_equals` for every HMAC, signature and bypass-secret comparison, never `===` or `strcmp` (timing attacks).
- DO emit security events via `Log::channel('security')` with `event`, `path`, `ip` and, where known, `user_id` / `email`.
