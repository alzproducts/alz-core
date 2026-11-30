# Database Guidelines

## CRITICAL: Shared Database with Supabase

This Laravel project shares PostgreSQL with Supabase (`${FRONTEND_APP}`). Supabase owns `auth.*` tables.

### Forbidden Commands

**NEVER run** - destroys Supabase auth tables:
- `php artisan migrate:fresh`
- `php artisan migrate:refresh`
- `php artisan migrate:reset`
- `php artisan db:wipe`

Blocked via `.claude/settings.json`.

### Full Database Reset

**Always use `make db-reset-full`** — never run the two steps in the wrong order or separately without understanding what each does.

```bash
make db-reset-full
```

This runs a preflight and two steps in sequence:

**Preflight — `php artisan dev:seed-fake --dry-run`**: checks the seed guard and generates the seed with no writes, so a guard failure stops the reset before anything is wiped.

**Step 1 — `make supabase-reset`** (runs `pnpm db:setup-local` in `${FRONTEND_APP}`):
- Recreates the PostgreSQL database from scratch
- Applies all Supabase schema migrations (`supabase/migrations/`)
- Generates TypeScript types
- Seeds test users

**Step 2 — `php artisan dev:seed-fake`**:
- Applies all Laravel migrations (business tables, indexes, schemas)
- Runs the synthetic, production-shaped seed (`SeedFakeDataCommand` defines its contents; no sync jobs, no external calls)

> Both steps are required. `pnpm db:setup-local` only restores the base Supabase schema; step 2 creates the business tables (linnworks, shopwired, etc.) and the seed fills them.

**`make supabase-start` runs this same reset whenever it starts a stopped stack**; on a running stack it resets nothing. A failed start-triggered reset fails `make supabase-start`; recover with `make db-reset-full`.

**In a paired git worktree (`make pair`), `make db-reset-full` resets the paired alz-admin worktree's Supabase stack**, never alz-admin main's. It needs that stack running (`make supabase-start`). Every step resolves the paired stack through `bin/supabase-pair`, and the preflight and step 2 also run through `bin/worktree-db --destructive`; both refuse the main stack's ports 54321/54322 and its committed `project_id`. A running dev stack is recreated afterwards.

**In an unpaired git worktree, `make db-reset-full` resets only the worktree's own compose Postgres**, never the shared Supabase. It needs that Postgres up (`make db-up` or `make serve`). The preflight and step 2 run through `bin/worktree-db --destructive`, which refuses any connection but that Postgres. Step 1 is `bin/stack db-reset`, which recreates the Postgres empty, re-applies the auth and Realtime schemas, and recreates a running app and worker. Nothing is wiped through `db:wipe`, which would leave the `shopwired` and other app schemas behind.

### What Gets Wiped

`make db-reset-full` destroys **all local data**: the seeded data, any synced Linnworks/ShopWired data, orders, purchase orders, suppliers — everything — and reruns the synthetic seed.

**Information only — in the main checkout, the reset also covers alz-admin (`${FRONTEND_APP}`).** Running `make db-reset-full` is fine; this note just explains its full scope. Both projects use the same local Supabase project, and step 1 runs alz-admin's `supabase db reset`, so alz-admin's local auth users and data are reset as well. Afterwards, only these are re-seeded:
- alz-admin's `database.types.ts` (regenerated)
- alz-admin's test users (`seed-test-users`)
- alz-core's synthetic seed (`dev:seed-fake`)

**Do NOT use for incremental schema changes.** For a column change on a feature branch table, use a direct SQL statement or rollback just that migration:

```bash
# Add/drop a column directly (safe, fast, no data loss)
php artisan db:execute "ALTER TABLE linnworks.purchase_order_items ALTER COLUMN bin_rack DROP NOT NULL"

# Or rollback only the affected migration(s)
php artisan migrate:rollback --step=1
php artisan migrate
```

## Supabase Baseline (ADR-0016)

Every database alz-core migrates runs Supabase's images, with migrations run as database `postgres`, role `postgres` (not a superuser, as in production):

| Environment | Database source |
|-------------|-----------------|
| Local dev | Supabase CLI stack in `${FRONTEND_APP}` (images from its re-linked `supabase/.temp/`) |
| CI `tests` job | `database/baseline/compose.yaml`, project `baseline` |
| Verify skill | `.agents/skills/verify/compose.yaml`: the baseline images with `roles.sql` baked in, one private project per worktree; a run may hold one base run, built from an ancestor commit, with the same env file. EXCEPTION: a dependent's run may supply its own Supabase (`up --supabase-url … --supabase-db-url …`) |
| Dev image (`Dockerfile.dev`) | the baseline images, migrated at build time; the entrypoint re-runs Realtime's tenant set-up at each start, so a `realtime.messages` partition covers the run's date |
| `docker-compose.prod.yml` | `include` of `database/baseline/compose.yaml` |

- Caller contract: `up -d --wait pgsql` → `run --rm auth-migrate` → `run --rm realtime-migrate` → `php artisan migrate --force`.
- DO NOT create Supabase-owned objects (`auth` or `realtime` schema objects, `anon`/`authenticated`/`service_role`/`supabase_*` roles) in a migration; a missing one must fail the migration. `SupabaseLookAlikeTest` enforces this for `auth` and the roles.
- `database/baseline/versions.env` is the only file naming the Postgres, Auth and Realtime image versions; `SupabaseImagePinTest` enforces this.

**Bumping the pin** (after the hosted project upgrades):
1. `bin/supabase-hosted-version <${FRONTEND_APP} root>` prints the hosted Postgres version → `SUPABASE_POSTGRES_VERSION`.
2. Re-link in `${FRONTEND_APP}` (`supabase link`); `supabase/.temp/gotrue-version` → `SUPABASE_AUTH_VERSION`.
3. A human reads production's newest `realtime.schema_migrations` version; the newest `supabase/realtime` release tag whose newest tenant migration has that version → `SUPABASE_REALTIME_VERSION`.
4. Edit `versions.env`; CI rebuilds the dev image from it.

## Seeded Faker

- DO take a seeded Faker from the container (`make(Generator::class, ['locale' => ...])`), never `Faker\Factory::create()`: a discarded generator's `__destruct()` reseeds the global MT whenever the cycle collector frees it, silently breaking any seeded run in flight. Canonical: `OrderSliceGenerator`.

## Octane Safety

**Never use `static` variables in connection callbacks** - they persist across Octane requests, causing security issues. Use Laravel Context or just run the operation every time.

## Connections

- `pgsql` - Migrations/seeders (no RLS)
- `pgsql_rls` - Default, user-scoped queries
- `pgsql_admin` - Admin ops, clears stale claims

Connection name determines callback behavior, not config.

## Multi-Schema Tables

> Eloquent `protected $table` schema-qualification rules → `.claude/rules/eloquent-write-models.md` (auto-loads on `*Model.php`)

## Migration Naming Convention

> Migration filename + schema-qualification rules → `.claude/rules/migrations.md` (auto-loads on `database/migrations/**/*.php`)

## Order Deduplication

When orders are "edited" in ShopWired, a new order is created with the same `reference` but different `external_id`. The original is cancelled.

**For queries needing one order per reference:**
- Use `shopwired.orders_deduplicated` view (preferred)
- This view applies `DISTINCT ON (reference)` with proper ordering

**For audit/history queries needing all orders:**
- Use `shopwired.orders` table directly