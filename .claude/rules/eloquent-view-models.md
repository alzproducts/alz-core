---
paths:
  - "app/Infrastructure/**/Models/*ViewModel.php"
---

# Eloquent View-Model Rules

- DO NOT call `save()`, `update()`, `insert()` or `delete()` on a view model; use the paired write model.
