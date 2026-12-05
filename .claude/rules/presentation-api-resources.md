---
paths:
  - "app/Presentation/Http/Api/Resources/**/*Resource.php"
---

# Presentation — API Resource Rules

- DO guard optional fields with `$result->hasInclude({EntityInclude}::Foo)`, never inline null-checks; the include enum is the contract.
