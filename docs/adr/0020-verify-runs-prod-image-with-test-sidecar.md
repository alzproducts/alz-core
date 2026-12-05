# Verify runs the prod image from the commit, with a test sidecar

Each verify run boots its own compose project, one per worktree, from an image built from `git archive HEAD`, with no code bind-mounted, so uncommitted files and `.env*` never reach it. A run may hold one base run, built from an ancestor commit, with the same env file. The app and the worker run the `runtime` image exactly as Railway builds it; the worker is Horizon with the production supervisor block. Pest, Faker, the dev providers and `tests/` live only in `Dockerfile.verify`, a **sidecar** built `FROM` the run's runtime image. `Dockerfile` gains no stage, because Railway deploys its last stage. The sidecar's build context is an allowlist (`Dockerfile.verify.dockerignore`), and a `class_exists` guard in `bootstrap/providers.php` lets the runtime image boot under `APP_ENV=local` without Telescope.

The seed one-shot shares the Postgres service's network namespace, so the seeder's loopback-only guard stays as it is. The `test` sidecar never gets the env file, because `phpunit.xml`'s values are not forced and a loaded env would override them; it bypasses the runtime entrypoint, which would refuse a blank `APP_KEY` and cache the config.

Every run loads the main checkout's `.env`, except a run on a caller-supplied Supabase, whose Postgres it shares with the caller; the stack owns every key that reaches its own services (`STACK_KEYS` in `verify`). A vendor whose sandbox cannot match the seed's ids is served by a vendor fake in the run, with placeholder keys the stack owns, because the seed's ids exist in no vendor account. For alz-core booted as a dependency, an override file swaps the stack's Postgres for a **relay** to the caller's Supabase.

## Considered Options

- **Host PHP plus a private Postgres and Redis:** rejected. It drifts from prod's Swoole and extensions, and a container gives the isolation for free.
- **A `dev` stage in `Dockerfile`, or Faker in the runtime image:** rejected. Either changes what production deploys or the app under test.
- **Bind-mounting the worktree:** rejected. The run would no longer prove a commit, and `.env*` returns.
- **Blank env by default:** rejected. Agent runs would not pass the flag, so sandbox ACs could not be proven.
- **Owning only the hosts, ports and DB name:** rejected. The env file's credentials and `DB_URL`/`REDIS_URL` would break or override the stack's own services.
- **Widening the seeder's guard:** rejected. Any `.env` could set the key, and a name or range admits non-loopback databases.
- **Two copies of each service under profiles:** rejected in favour of the override file.
- **`queue:work` as the worker:** rejected. It leaves a gap with prod's Horizon.
- **An internal network:** rejected. It blocks sandbox calls and protects nothing.

## Consequences

- `doctor` fails when `QUEUE_CONNECTION` or `CACHE_STORE` is not `redis`; `phpunit.xml` and CI keep `sync` and `array`.
- `test` runs only in the sidecar and excludes `repo-static`, which needs `.git` and `*.md`. On a caller-supplied Supabase it exits 69.
- App and worker run the entrypoint's DB check: the stack owns `SKIP_DB_CHECK` and sets it to `false`. The seed's exit 0 still gates their start.
- On a Linux Docker host, `up` must create each logs directory writable by uid 33 (`www-data`), because bind mounts keep numeric uids.
