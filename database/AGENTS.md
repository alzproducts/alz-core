# Database Guidelines

- Laravel shares PostgreSQL with Supabase (`${FRONTEND_APP}`), which owns the `auth.*` tables.
- Reset the whole local database with `make db-reset-full` only; never run its steps separately. Both steps are needed: the Supabase reset restores only the base schema, and `dev:seed-fake` creates the business tables and seeds them.
- In the main checkout the reset also wipes `${FRONTEND_APP}`'s local auth users and data, then re-seeds its types and test users.- Do not use `make db-reset-full` for an incremental schema change on a feature branch; run the SQL directly or `php artisan migrate:rollback --step=1` then `php artisan migrate`.
- A migration never creates `realtime` schema objects; a missing one must fail the migration.
- Bumping the Supabase pin in `database/baseline/versions.env`: take `SUPABASE_AUTH_VERSION` from `supabase/.temp/gotrue-version` in `${FRONTEND_APP}` after `supabase link`; a human reads production's newest `realtime.schema_migrations` version, and `SUPABASE_REALTIME_VERSION` is the newest `supabase/realtime` release tag whose newest tenant migration has that version. `bin/supabase-hosted-version <${FRONTEND_APP} root>` prints the Postgres version.
- Take a seeded Faker from the container (`make(Generator::class, ['locale' => ...])`), never `Faker\Factory::create()`: a discarded generator's `__destruct()` reseeds the global Mersenne Twister, silently breaking any seeded run in flight. Canonical: `OrderSliceGenerator`.
- Use no `static` variables in connection callbacks: they persist across Octane requests. Use Laravel Context, or run the operation every time.
- When a ShopWired order is edited, a new order is created with the same `reference` and a different `external_id`, and the original is cancelled. Use `shopwired.orders_deduplicated` (`DISTINCT ON (reference)`) for one order per reference, and `shopwired.orders` for audit and history queries.
