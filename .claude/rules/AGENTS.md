# Rule Authoring

Files here are path-scoped rules: each auto-loads when the agent opens a file matching its `paths:` frontmatter glob (`!` negates).

## Rules vs AGENTS.md

- A scoped rule prevents a local mistake that only bites when editing that file type: wrong boilerplate, a missing interface, inlining work the gateway already handles.
- `AGENTS.md` carries what shapes the agent's mental model of the codebase or must fire on every action: production access, local-environment safety, cross-cutting decisions.
- Guidance actionable only on one file type is a scoped rule.

## Authoring

- Write every bullet as a directive: DO X, DO NOT Y, EXCEPTION Z. Prefer DO; use DO NOT only where the wrong move is a real temptation.
- Keep rules self-contained: do not restate what the file in view, autocomplete or the compiler already shows.
- Name each exception with a canonical class pointer (`Canonical: EloquentSyncCursorRepository`); a rule with none drifts.
- Keep a one-sentence why only when the rule does not explain itself: a hidden constraint, a real prior bug or a non-obvious compliance reason.

## Leave out

- Anything a linter already catches, unless omitting it cascades across layers (Domain to Presentation) and is found late.
- Inventories of gateway methods, examples for self-explanatory rules, and pairings the directory layout shows.

Trimming test: remove a bullet; if the agent still writes compliant code without it, it was noise.
