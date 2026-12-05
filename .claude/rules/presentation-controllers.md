---
paths:
  - "app/Presentation/Http/**/Controllers/**/*Controller.php"
---

# Presentation — Controller Rules

- DO list every domain exception the use case can raise in `@throws` on the class docblock (PHPStan checks method-level `@throws` only).
