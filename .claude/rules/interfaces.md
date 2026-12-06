---
paths:
  - "app/**/*Interface.php"
  - "app/Infrastructure/**/*.php"
---

# @throws Documentation

- DO declare `@throws` on each interface method for every checked exception any implementation may throw, and DO copy the interface `@throws` onto implementations (an implementation's `@throws` stays a subset of the interface's). **Why:** PHPStan cannot verify `@throws` on interface methods, so gaps silently propagate up the call chain.
