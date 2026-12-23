---
paths:
  - "database/migrations/**/*.php"
---

# Migration Rules

- DO NOT create or change a view or query function in a migration: edit its file (`database/AGENTS.md`, Views and functions). EXCEPTION: materialized views, trigger functions and the `access`, `public` and `utils` schemas.
- DO read tables in a migration, DO NOT read a view or function that has a file. **Why:** on a fresh build they do not exist until every migration has run.
- DO drop or retype a column that a view with a file reads one release after the view's file stops reading it. **Why:** migrations run before the changed files, so the old view still blocks the change.
- DO shorten names explicitly near Postgres's 63-character identifier limit. **Why:** a truncated `->unique()` and `->foreign()` can collide (`SQLSTATE 42710`) and the rollback erases the evidence.
- DO, when recreating a materialized view, find every dependent index in prior migrations (`CREATE [UNIQUE] INDEX ... ON <schema>.<view>`) and recreate each after the view, with the original expression exactly. **Why:** `DROP MATERIALIZED VIEW` destroys them, and a missing expression index (GIN on `to_tsvector(...)`) only slows queries, with no error.
