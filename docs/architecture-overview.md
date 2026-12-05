# Architecture Overview

The cross-cutting decisions the code does not show. Topology, layers, queues and data flows live in the code: `app/` by layer, `config/horizon.php`, `app/Providers/Schedule`.

## Database

- **Shared database** — alz-core and the Admin Dashboard share the same Supabase PostgreSQL. Supabase manages `auth.*`; Laravel manages `shopwired.*` and `public.*`.
- **Production-matched databases** — every database alz-core migrates outside production runs the pinned Supabase baseline images, Realtime's tenant migrations included, with migrations run as the non-superuser `postgres` role; a dependent's verify run may supply its own Supabase instead ([ADR-0016](adr/0016-migrate-on-the-supabase-baseline.md)).

## Caching

No general-purpose cache sits in front of synced data. Caching is applied where an external contract demands it: OAuth session tokens (Bing Ads, Linnworks), HelpScout read responses (`CachingHelpScoutService`), and transient alert throttling. A cache over synced data is allowed only when its validity is recomputed from live data in the reading request's own snapshot; the `GET /api/products` fragment cache (`catalog.product_list_fragments`) is the one such cache. See [ADR 0011](adr/0011-no-general-cache-in-front-of-synced-data.md) and its amendment for the full rationale.
