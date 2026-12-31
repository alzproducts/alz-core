# AGENTS.md

Linear team: COR. `${FRONTEND_APP}` resolves from the `FRONTEND_APP` env var in `.claude/settings.local.json`.

## Project Stage

Live backend that holds the business's data and feeds alz-admin. Internal code can change boldly; database and API changes need care.

## Important Rules

- **SQL business rules at the top** — put every business rule (thresholds, status and type values, time zones, ids, lists) at the top of the migration, or of the view or function's file (`database/views`, `database/functions`), as named values, so the names and values alone say what it does; the SQL body refers only to those names.
- **Canonical SQL sources** — in migrations, views, functions and repository queries read these, never the raw tables `shopwired.orders`, `shopwired.order_products`, `shopwired.products` and `shopwired.product_variations` (lint: `alz.rawShopwiredTableRead`). A valid raw read (a migration defining one of these sources, a sync reading its own tables, an audit query) needs an entry naming its file, with the reason: in `phpstan/exceptions/`, or for a `.sql` file in `SqlFileRawTableReadCheck::REASONS`:
  - Orders: `catalog.orders_view`, or `shopwired.orders_deduplicated` when only the order's own columns are needed. Raw `shopwired.orders` is for audit and history queries.
  - Order lines: `shopwired.order_products_resolved` (applies SKU overrides). Never use its `cost_price` for profit.
  - Sale lines with profit inputs: `catalog.product_profit_sale_lines`.
  - Profit per sale line: `catalog.product_profit_lines_between`. Ad spend per live SKU: `catalog.product_ad_spend_between`.
  - SKU matching: `catalog.sku_aliases` (old SKU to live SKU), never a join on raw SKUs.
  - Products and variations: `catalog.products_view` and `catalog.product_variations_view`.
  - Line costs: `catalog.order_line_costs` or `catalog.order_line_costs_between`, which keep a row for every line and fall back to the default supplier cost.
  - Returns and refunds: `catalog.product_profit_line_adjustments_between`, never custom Linnworks matching.
  - What was actually despatched: `catalog.shopwired_linnworks_order_lines`. An unmatched line has a NULL despatch cost: keep it, never filter it out.
- **Code comments** — none by default (except doc tags, type annotations, tool directives and comments a `.claude/rules/` rule requires). Put the reason in a type, constant or test where possible; otherwise write a one-line `intentional:` comment, only for something a reader would get wrong without it. A clean-up never deletes an `intentional:` comment unless its fact is now covered elsewhere or no longer true.

## Production

- Production operations (commands, shells, deploys, variables, data) are human-only, except reads the Read allowlist (`database/agent-read/grants.sql`) permits; Railway CLI and MCP are denied.
- Hand the user a production command as the bare command (`php artisan …`) to paste into the named service's Railway web terminal, never wrapped in `railway ssh` or `railway run`.
- Production logs are in Grafana: `{app="alz-core",env="production"}`, labels `service` and `level` (`debug`, `info`, `warn`, `error`). Application log records only, `info` and above by default, sensitive context keys redacted. Boot, Swoole and crash output stays in Railway: ask the user for it.
- Prod database reads the Read allowlist permits: run `bin/agent-db -c '<SQL>'` yourself, naming columns (`SELECT *` is denied; `bin/agent-db help`).
- Every other prod database query: hand over paste-ready SQL for the Supabase dashboard SQL editor, never a `psql` or connection-string command, unless the user agrees another route for that query.
- Every value in a local `.env`, the trunk checkout's included, is non-production: copying it into any worktree, test or verify run is safe. A blank vendor secret switches that integration off.

## Local environment

- Native PHP 8.4 or 8.5 for host tooling (`make test`, `make lint`) and Redis in Docker. The main checkout uses the local Supabase PostgreSQL shared with the frontend repo.
- A worktree runs its own compose Postgres (`make db-up`, or `make serve`), or with `make pair WITH=<alz-admin worktree>` that worktree's own Supabase stack. Serve, run queued jobs and call the API (`bin/stack curl`, which sends `X-Local-Bypass`) through the worktree's `bin/stack` (`bin/stack help`).
- Prove an alz-core HTTP API runtime criterion with the verify skill ([`.agents/skills/verify/SKILL.md`](.agents/skills/verify/SKILL.md)), never `bin/stack`, `make test` or the developer's Supabase. Dev-stack and tooling criteria run on `bin/stack`, `repo-static` and `docker` group tests through their `make` targets, and QuickBooks connect or alz-admin UI journeys on the paired `bin/stack`.
- In a worktree, every host DB route (Pest, the pre-push hook, `make migrate`, seeds, raw `php artisan`) uses the worktree's own or paired database or refuses (raw `php artisan` reaches no database; the rest name `make db-up`). The `supabase-*` targets need `make pair`.
- Fresh worktree: `make install` first, never `composer install` or an `APP_ENV` override by hand.
- Start a needed service without asking: `make db-up`, `make redis`, `make supabase-start` (including the `make db-reset-full` it runs on a stopped stack). A manual `make db-reset-full` (wipes local data, reseeds via `dev:seed-fake`; in a worktree, only its own or paired database) still needs the user's go-ahead until COR-377, as do `make supabase-reset` and seeds.
- Auth rejections log to `storage/logs/security-*.log`, not `laravel.log`. Only the stack app and the product-list bench write `octane.log`.

## Decisions

- Resolve forks by the nearest sibling pattern and flag any new or deviating pattern in the PR. Stop only for irreversible actions, live data or external mutation, or a fork with no precedent and no sensible default.
- A cross-layer contract lives with its consumer, normally `Application/Contracts`, not with the implementation.
- Cache synced data only when the cache's validity is recomputed from live data in the reading request's own snapshot (canonical: the `GET /api/products` fragment cache); otherwise cache only where an external contract demands it.
- Schemas: `shopwired`, `linnworks`, `quickbooks` and `reviews_io` hold synced source data; `catalog` holds views that combine systems for products and orders, plus alz-core's own catalog config and ranking tables; a planned `reporting` schema will hold final sums, totals and calculations.
- Webhooks respond immediately and process on the queue.
- Presentation dates (CLI and dev command output, human-readable messages and reports) use British `d/m/Y` (`DD/MM/YYYY`) through the `DateFormat` constants; machine formats stay ISO 8601.
- Security controls enforce (fail fast), never only warn.
- Rate limits use Laravel's `Redis::throttle` / `RateLimiter` wherever they cover the need.
- A merged feature runs in production once deployed. Env vars for real configuration (credentials, endpoints, tuning) are fine; add none whose job is to switch a feature off or hold back its start, such as an off-by-default flag or a go-live date, and put a one-time value in code. An exception needs the user's own words in chat: a Captain or agent decision, or "safer off by default", never counts.
- Add no artisan command whose only use is a one-off or ad hoc run of a job: dispatching the job from `php artisan tinker` does the same.

## Testing and linting

- Pre-commit, pre-push and CI cover every test and lint this repo needs and spread their load across concurrent sessions: never run the lint suite by hand (fix what the hooks report; `make fix` auto-formats), and run tests only as the narrowest selection you are iterating on (one test file or one test), never a folder or suite. EXCEPTION: when the work is clearing a lint's violations, run that one tool by its `make` target (`make analyse` for PHPStan, `make phparkitect`) to find them.
- Run tools through `make` (`make help`).
- Before any suppression work through `docs/guides/common-linting-errors.md`. If one is still needed, make it a scoped entry in its own `phpstan/exceptions/<identifier>.<subject>.neon`, under a comment that says why, rather than an inline ignore, and flag it in the PR for review.
- `phpstan-complexity-baseline.neon`: adjust existing entries only; new code is decomposed to fit.
- Never add an assertion to satisfy PHPStan.

## Git

- **Never skip git hooks or merge a PR yourself.** No `--no-verify` or its `-n` short form, no `core.hooksPath` override: fix what a hook refuses. The user has decided: when merge-gate prints `action: dispatch` for a PR, start the agent-merge judge for it without asking. Exception: a PR the user queued with `~/.agents/bin/merge-queue add` has their approval to merge; land it with `~/.agents/bin/merge-queue run`.
- A PR that passes every check and the merge judge merges into `develop` without a human review, by design. The user merges the rest: PRs the gate refuses (`~/.agents/bin/agent-merge rules` lists the rules), PRs the judge declines, and every release PR into `main`.
