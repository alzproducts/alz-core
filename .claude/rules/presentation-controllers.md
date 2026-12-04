---
paths:
  - "app/Presentation/Http/**/Controllers/**/*Controller.php"
---

# Presentation — Controller Rules

- DO default to `final readonly class` with private promoted use-case dependencies; drop `readonly` when there are none. Canonical: `BrandController`, `QueueHealthController` (no dependencies).
- DO inject concrete use-case classes, never generic interfaces.
- DO delegate work that reaches Domain, Infrastructure or an external API to an Application use case. EXCEPTION: pure framework-facade operations with no business logic (queue depth, signed-URL redirect). Canonical: `QueueHealthController`, `FeedController`.
- DO keep one `{Feature}Controller` per feature; split reads and `{Feature}UpdateController` writes when writes pull in external-API exception surface. Canonical: `BrandController` + `BrandUpdateController`.
- DO use `__invoke(...)` for single-action controllers. Canonical: `ContactFormController`.
- DO NOT add try/catch; `bootstrap/app.php` maps domain exceptions. EXCEPTION: transaction rollback plus redirect the handler cannot replicate.
- DO list every domain exception the use case can raise in `@throws` on the class docblock (PHPStan checks method-level `@throws` only).
- DO use a `*RequestDTO` whenever the action reads body or query input; the `Request` parameter is for request meta only. Canonical: `SaveClickUpApiKeyRequestDTO` with `ClickUpAuthController::save`.
- DO convert wire types to value objects at the boundary (`IntId::from($productId)`; DTO `toCommand()`).
- DO return `new JsonResponse(null, Response::HTTP_NO_CONTENT)` for writes with no body.
- DO wrap a single domain result in `{Entity}DetailResource`; paginate via `$this->paginatedResponse($result, {Entity}Resource::class)` from `BuildsPaginatedResponseTrait`.
