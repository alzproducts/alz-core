---
name: verify
description: Verify alz-core's HTTP API end to end in a private, throwaway Compose stack per worktree. Use when proving an issue's runtime acceptance criteria, smoke-testing an API journey, or running a targeted Pest file against a migrated, seeded database without touching the developer's Supabase, Redis or Octane.
---

# Verify alz-core

One run is one private Compose stack per worktree (rationale: the [`compose.yaml`](compose.yaml) header): the production runtime image, its own Postgres and Redis, and a test sidecar. It covers the HTTP API only; the dashboard and storefront live in alz-admin. Journeys live in the feature map, [`features/README.md`](features/README.md). Run every verb with cwd = the worktree under test. Nothing here runs PHP, Octane or a queue worker on the host.

Verbs, flags and exit codes: run `.agents/skills/verify/verify --help`. Every verb takes `--evidence <abs dir>`. `exec` and `test` return the wrapped command's exit code, so a 64 or 75 from them may not be verify's own; `parity` fails on any status of 400 or above unless `--expect` names it.

`up` builds the runtime image from `git archive HEAD`, so uncommitted changes are not in the run: commit first.

**Env:**
- The app, worker and seed load the main checkout's `.env`, found through `git rev-parse --git-common-dir`. A missing file gives a blank run, as does a caller-supplied Supabase.
- The stack sets its own DB, Redis and app keys, so the env file can never point the run at other services; `--env-override` refuses the keys the script's `STACK_KEYS` lists.
- The network allows outbound calls, so any integration key the env file sets is live. Blank it with `--env-override KEY=` when a journey must not reach the vendor.
- The stack always blanks `SLACK_BOT_USER_OAUTH_TOKEN` and `LOG_SLACK_WEBHOOK_URL`, so Slack calls go to its stand-in.
- ShopWired, Linnworks and ClickUp calls always go to the run's vendor fake with placeholder keys, base runs included. The stack also owns ClickUp's task list id.
- `up --no-outbound` loads the dummies in [`features/vendor-settings.txt`](features/vendor-settings.txt) instead of the env file, and refuses and counts every connection the app and worker open outside the run. `baseline` and `parity` are unsupported in it.
- Single-quote an env-file value that holds `$`, or `up` refuses it. Only a human edits that file.

## Workflow

1. **Up.** `.agents/skills/verify/verify up --evidence <abs dir> [--env-override KEY=VALUE]...`
   - Start it in the background, then run `verify wait --evidence <dir>` until it exits other than 75.
   - The evidence dir sits outside every git work tree and holds no `.verify/` from an earlier run.
   - A credential key may only be blanked (`KEY=`), never set.
   - Exit 75 with a run already up: run `down` on it; with its evidence dir lost, `down --evidence <any new dir>` still removes it by project label.
   - Exit 75 because HEAD lacks `Dockerfile.verify`, `db:ping` in `docker-entrypoint.sh` or `database/baseline/realtime-migrate.sh`: merge `develop` into the branch.
   - Exit 1: a build log under `build/` or `logs/compose-up.log` names the failure. Run `down` to clean up.

   Done when: `up` exits 0 and prints `base_url=`.

2. **Doctor.** Run `doctor` after `up` and whenever anything looks off. It writes `doctor/<stamp>-report.txt`.

   Done when: `doctor` exits 0. Exit 1: the report's `FAIL` lines name what is wrong.

3. **Drive.** `http`, `db`, `exec` and `test` against the run.
   - `http` picks its persona by `SUPABASE_LOCAL_TEST_EMAIL`, filled with `dev@alzadmin.test` (admin, approved) when the env file leaves it blank; `/api/user` returns the env file's `EMAIL_PRIMARY` as the email.
   - An own-Postgres run, base runs included, holds an `auth.users` row per persona: `00000000-0000-0000-0000-000000000001` (`dev@alzadmin.test`) and `00000000-0000-0000-0000-000000000002` (`default-guest@alzadmin.test`).
   - `db` is read-only. Run artisan commands through `exec -- php artisan <command> --no-interaction`.
   - `test` runs in the sidecar with no env file, so `phpunit.xml`'s defaults apply. `repo-static` and `docker` tests cannot run here. Never use bare Pest or `make test` for verification: they hit the developer's services.
   - Take ids from a list response, never hard-code them. Follow the matching feature file. When the seed lacks a journey's precondition, report the failure and the reason, never a weakened check.

   Done when: every journey the task names has its proof (§Evidence) or a reported failure with its reason.

4. **Down.** Run `down`, also after a failed `up` or journey. Exit 1 with `down FAIL` lines means residue remains: report it, never remove containers by name.

   Done when: `down` exits 0.

## Local set-up journeys

These prove the local set-up cannot reach production, except ClickUp once a user saves their own key. Each script exits 0 only on a pass and prints a `FAIL` line for each problem.

- [`features/client-resolution.md`](features/client-resolution.md): every vendor client resolved with blank credentials is a stand-in, a vendor fake or a missing-setting error.
- [`features/no-outbound.md`](features/no-outbound.md): contact and lead complete with no connection attempted outside the run.
- [`features/local-setup.md`](features/local-setup.md): the documented start, seed and test commands each exit 0. It needs no `up`.

## Base run

`baseline` builds an ancestor commit on its own project, `<project>-base`, with its own Postgres and Redis and the env file the head run recorded; `parity` compares GET responses of both runs. The journey and what a criterion must name: [`features/parity.md`](features/parity.md).

- Needs `jq` on the host. Start it in the background, then run `verify wait --evidence <dir>` until it exits other than 75.
- Drive the base run's other verbs through the printed `baseline.entry`, with `baseline.cwd` as cwd and `baseline.evidence` as evidence.
- `parity` ignores only the fields passed with `--ignore` (a path like `.data[].title`); there is no built-in list.
- `down` on the head run's evidence dir removes both runs; on `baseline.evidence` only the base run.

## Caller-supplied Supabase

For a dependent that boots alz-core beside its own local Supabase, so both share one Postgres and one Auth: pass `--supabase-url` and `--supabase-db-url` to `up`; the script refuses malformed values before any Docker call. `up` starts no Postgres or persona users, forwards the caller's two ports through a `relay` container, and migrates and seeds the caller's Postgres. `baseline`, `parity` and `test` are unsupported in this mode, and `down` never touches the caller's Supabase.

**The caller provides:**
- A running Supabase with its own migrations applied and its users created before `up`.
- When its journeys write a persona's user id: `auth.users` rows with ids `00000000-0000-0000-0000-000000000001` and `00000000-0000-0000-0000-000000000002`, each with `first_name` and `last_name` in `raw_user_meta_data` (the signup trigger copies `first_name` into `public.profiles`, where it is `NOT NULL`). Nothing in alz-core checks for these rows.
- A Postgres without alz-core's seed: a second `up` on the same Postgres exits 1 naming `logs/seed/seed.log`.
- aal2 tokens for its own requests to `base_url`: `GET /api/user` with an aal1 token returns 403 "MFA verification required.".

This mode never loads the main checkout's `.env`, so integrations are off; `--env-override` still applies.

## Evidence

The evidence dir survives `down`.

- `run-notes.md`: one line per verb call; add your own with `note`.
- `http/`, `exec/`, `db/`, `test/`, `doctor/`, `parity/`: one capture per call. `baseline/` holds the base run's evidence, laid out like this one.
- `logs/<service>/`: each PHP service's `storage/logs`; `logs/compose-up.log` and `logs/compose-down.log`.
- `logs/shopwired-fake/requests.log`, `logs/linnworks-fake/requests.log` and `logs/clickup-fake/requests.log`: one JSON line per vendor-fake call, the proof of a vendor write (never headers; the Linnworks auth body is not logged).
- `build/` holds the image build logs; `.verify/` the run bookkeeping, where `compose.env` and `run.env` hold run secrets, so quote nothing from them.

Proof standard: drive the real route a client calls, capture request and response, and back side effects with a `db` read.
