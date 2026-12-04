---
name: debug-project
description: Debug Project
allowed-tools: Bash(git *), Bash(make *), Bash(php *), Bash(bin/stack *), Bash(.agents/skills/verify/verify *), Bash(jq *), mcp__phpstorm__*, mcp__webstorm__*, mcp__intellij__*, Read, Grep, Glob, Edit, Write, AskUserQuestion
---

# Debug Project

**BEFORE DOING ANYTHING**, read the "Local environment" section in `AGENTS.md`.

## Principles

1. **Run autonomously.** Investigate, diagnose, and fix without asking the user unless truly blocked.
2. **Don't assume — verify.** Every hypothesis must be confirmed via logs or commands before acting on it.

## Workflow

1. Send HTTP requests through `bin/stack curl <METHOD> <path>` once `bin/stack up` has run, or, against a committed HEAD, through the verify skill (`.agents/skills/verify/SKILL.md`)
2. Reproduce the issue first, then diagnose
3. Read the relevant log after reproducing, from the stack that reproduced it (`bin/stack logs [<service>]` or `verify logs`) — don't guess the cause
4. To check config resolution, run `php artisan` in a verify run (`.agents/skills/verify/verify exec --evidence <dir> -- php artisan tinker --execute=...`), started with `--env-override` for any key the reproducing run set (verify loads only the main checkout's `.env`); raw `php artisan` in a worktree reaches no database
5. Pipe the response body through `jq`, without the helpers' `status=` line (not `python3` — blocked by hook)

## Input

$ARGUMENTS
