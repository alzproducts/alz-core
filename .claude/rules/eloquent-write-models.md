---
paths:
  - "app/Infrastructure/**/Models/*Model.php"
  - "!app/Infrastructure/**/Models/*ViewModel.php"
---

# Eloquent Write-Model Rules

- DO NOT include the parent FK or upsert key in the mapping; the repository adds it.
- DO include `created_at` / `updated_at` when the mapper feeds `insertMany()`, since bulk insert bypasses Eloquent timestamps.
- DO NOT set `$connection`; models use the default `pgsql`, alz-core's only connection.
