# alz-core API verification map

The maintained source for verifying alz-core's HTTP API. Read this index, then use the matching feature file as the recipe.

## Baseline preconditions

- A run brought up with `.agents/skills/verify/verify up` from the worktree under test; `doctor` exits 0 on its evidence dir.
- Data comes only from `dev:seed-fake` (see `SeedFakeDataCommand`), plus, in an own-Postgres run, the stack's `auth.users` row for each bypass persona ([`SKILL.md`](../SKILL.md) §Workflow, step 3).

## Driving conventions

- A journey that writes to an external API reaches it with the env file's live keys ([`SKILL.md`](../SKILL.md) §Env). Drive one only where a vendor fake answers, or where its `up` blanks those keys and a stand-in answers (contact and lead); each feature's `Gotchas` names the journeys it does not drive.

## Feature entry contract

Each feature file has an H1 title, one paragraph on the user-visible behaviour, then four H2s in order: `Sub-features`, `How to get to it (user POV)`, `Driving it with verify` (opening with `Preconditions:`), `Gotchas`.

## Features

- [Auth smoke](./auth-smoke.md): the authenticated-user endpoint resolves the bypass persona.
- [Products](./products.md): product list and product detail reads.
- [Product images](./product-images.md): the ShopWired fake's image list, add, update and delete calls.
- [Categories](./categories.md): category list and category detail reads.
- [Contact and lead](./contact-lead.md): contact submission and lead conversion against the integration stand-ins.
- [Products performance](./products-perf.md): product-list p99 under write load, and writer timings against a baseline commit.
- [ClickUp tasks](./clickup.md): saving a ClickUp key, listing the team's tasks and completing one, against the ClickUp vendor fake.
- [Response parity](./parity.md): a change's responses match those of the commit it was built on.
- [Client resolution](./client-resolution.md): no vendor client resolves to a real one with blank credentials.
- [No outbound calls](./no-outbound.md): contact and lead complete without a connection leaving the run.
- [Local set-up](./local-setup.md): the documented start, seed and test commands run to completion.
