---
paths:
  - "database/migrations/**/*.php"
---

# Migration Rules

- DO put the schema right after the action in the file name (`{action}_{schema}_{table}`). **Why:** schema resets clear migration records by matching `%schema_name%`, so unprefixed files are skipped on re-run and cause missing-column errors.
- EXCEPTION: framework and package migrations (jobs, telescope, horizon, vendor-published) stay in `public` without a prefix; do not rewrite.
- DO qualify every table in `Schema::create` / `Schema::table` with its schema (`'shopwired.orders'`).
- DO guard `CREATE SCHEMA` with a `pg_namespace` check (migrations re-run on `make db-reset-full`), and revoke permissions before `DROP SCHEMA CASCADE` in `down()`.
- DO shorten names explicitly near Postgres's 63-character identifier limit. **Why:** a truncated `->unique()` and `->foreign()` can collide (`SQLSTATE 42710`) and the rollback erases the evidence.
- DO, when recreating a materialized view, find every dependent index in prior migrations (`CREATE [UNIQUE] INDEX ... ON <schema>.<view>`) and recreate each after the view, with the original expression exactly. **Why:** `DROP MATERIALIZED VIEW` destroys them, and a missing expression index (GIN on `to_tsvector(...)`) only slows queries, with no error.
