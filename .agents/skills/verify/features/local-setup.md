# Local set-up

A developer sets up a fresh worktree with the documented commands, and each one works: install, start the stack, seed it and run the tests.

## Sub-features

- Install: `make install`.
- Start: `make serve`, the worktree's own app, worker, Redis and Postgres.
- Seed: `make seed-fake ARGS=--fresh`, against that Postgres.
- Test: `make test`, against that Postgres.

## How to get to it (user POV)

- A terminal in a new git worktree, following the root `README.md` and `make help`.

## Driving it with verify

Preconditions: Docker, and the host tools `make install` needs. No `up`: this journey starts the dev stack, not a verify run.

```bash
.agents/skills/verify/features/local-setup.sh --evidence <dir>
```

- It runs `HEAD` in a throwaway worktree under the evidence dir and removes that worktree and its stack afterwards. Commit first.
- Start it in the background: it runs the whole test suite.
- Pass: exit 0, with `exit=0` on the `install`, `start`, `seed` and `test` lines of `<dir>/local-setup/result.txt`. It stops at the first command that fails; that command's output is in `<dir>/local-setup/<name>.log`.

## Gotchas

- `make install` copies the main checkout's `.env`, so a run also tests whatever that file sets.
- `FAIL clean-up` names the worktree left behind: run `make stack-down` in it, then `git worktree remove` it.
