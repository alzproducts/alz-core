---
paths:
  - "app/Infrastructure/**/Mappers/*ViewAssembler.php"
---

# Infrastructure — View Assembler Rules

- DO decide in the assembler what to assemble: include checks, relation guards, factory wiring, embed selection.
- DO delegate VO construction to a model factory, a mapper or a self-constructing VO; DO NOT call `new SomeValueObject(...)` with derived fields or nest `new` calls. **Why:** that couples the assembler to every leaf VO's constructor and duplicates conversion logic.

Canonical: `ProductViewAssembler`.
