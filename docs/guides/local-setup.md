# Local Setup

## Prerequisites

- **PHP 8.4** (Homebrew) with the extensions `composer.json` requires, including `pdo_pgsql`, `swoole`, `soap` and `pcntl`, plus `redis` for `REDIS_CLIENT=phpredis`.
- **Composer**, **Docker** (running), **pnpm**.
- **`ALZ_ADMIN`**, main checkout only: the absolute path of a local checkout of the private `alz-admin` repo, with `pnpm install` run there. It owns the shared Supabase project.

## Set-up

Run `make install`, then `make test`; a git worktree runs `make db-up` between them. `make help` and `bin/stack help` describe every target.
