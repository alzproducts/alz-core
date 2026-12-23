# Database Guidelines

- Laravel shares PostgreSQL with Supabase (`${FRONTEND_APP}`), which owns the `auth.*` tables.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe`: they destroy the `auth.*` tables. `.claude/settings.json` denies them to Claude Code only.
- Reset the whole local database with `make db-reset-full` only; never run its steps separately. Both steps are needed: the Supabase reset restores only the base schema, and `dev:seed-fake` creates the business tables and seeds them.
- In the main checkout the reset also wipes `${FRONTEND_APP}`'s local auth users and data, then re-seeds its types and test users.
- In a worktree the reset touches only its own compose Postgres (needs `make db-up`), or when paired the paired alz-admin worktree's stack (needs `make supabase-start`); never the shared Supabase.
- Do not use `make db-reset-full` for an incremental schema change on a feature branch; run the SQL directly or `php artisan migrate:rollback --step=1` then `php artisan migrate`.

## Connections

- alz-core has one application connection, `pgsql` (`config/database.php`), and it is the default; no other connection exists for a model or repository to pin to.
- Local, CI, the verify stack and production all connect as role `postgres`, which has BYPASSRLS. No alz-core query is RLS-scoped: restrict user-owned rows in application code, as `EloquentUserApiKeyRepository` filters on the verified JWT's user id.
- The RLS policies and grants in the migrations govern clients that connect as `authenticated` or `anon`, such as alz-admin through Supabase. Never drop or loosen them when changing alz-core code.

## Supabase baseline

- Every database alz-core migrates runs Supabase's images, migrated as role `postgres` (not a superuser, as in production): local dev uses the Supabase CLI stack in `${FRONTEND_APP}`; CI, `docker-compose.prod.yml` and the dev image use `database/baseline/compose.yaml`, which `bin/stack` bakes into one shared image; the verify skill builds its own from the same images, unless a dependent's run supplies its own Supabase (`up --supabase-url … --supabase-db-url …`).
- Caller contract for `database/baseline/compose.yaml`: `up -d --wait pgsql` → `run --rm auth-migrate` → `run --rm realtime-migrate` → `php artisan migrate --force`.
- A migration that needs a `realtime` schema object fails when it is missing. Canonical: `2026_11_30_100000_create_quickbooks_order_syncs_failed_orders_ping.php`.
- Bumping the Supabase pin in `database/baseline/versions.env`: take `SUPABASE_AUTH_VERSION` from `supabase/.temp/gotrue-version` in `${FRONTEND_APP}` after `supabase link`; a human reads production's newest `realtime.schema_migrations` version, and `SUPABASE_REALTIME_VERSION` is the newest `supabase/realtime` release tag whose newest tenant migration has that version. `bin/supabase-hosted-version <${FRONTEND_APP} root>` prints the Postgres version.

## Views and functions

- Every view and query function in the `SqlObjectFolder::SCHEMAS` schemas has one file with its current definition: `database/views/<schema>.<name>.sql` or `database/functions/<schema>.<name>.sql`. Change one by editing its file, add one by adding a file and drop one by deleting its file, never in a migration. Materialized views, trigger functions, policies and the `access`, `public` and `utils` schemas stay in migrations.
- After its migrations, `php artisan migrate` drops and re-creates each object whose file, or a file it reads, changed. All of them change in one transaction or none do, and a failure names the file.
- A file holds a plain `CREATE`, then the `COMMENT ON`, then the full access: `REVOKE ALL … FROM PUBLIC, anon, authenticated, service_role`, then each `GRANT`. `agent_readonly` access stays in `database/agent-read/grants.sql`.
- Declare each business value at the top as `-- value STANDARD_VAT_RATE = 0.20` and use it as `{STANDARD_VAT_RATE}`.
- Name every column a view reads from a table, never `*`: a re-create would add the table's new columns to the view.
- Edit the file by hand, never paste `pg_get_viewdef` or `pg_dump` output, which loses the comments, value names and layout.
- Removing a view's column or changing a function's arguments can break the previous release for the seconds it still runs: first release the code that no longer uses them.

## Data

- When a ShopWired order is edited, a new order is created with the same `reference` and a different `external_id`, and the original is cancelled. `catalog.orders_view`, built on `shopwired.orders_deduplicated` (`DISTINCT ON (reference)`), keeps one order per reference; which to read is in the root `AGENTS.md` (Canonical SQL sources).
