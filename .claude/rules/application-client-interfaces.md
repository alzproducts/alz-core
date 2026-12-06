---
paths:
  - "app/Application/Contracts/**/*ClientInterface.php"
---

# Application — Client Interface Rules

- DO declare parameters as pre-resolved domain values (`Guid $supplierGuid`, `array<string, Money> $prices`); DO NOT accept raw names that need a lookup (`string $supplierName`).
- DO resolve in the UseCase via Resolver classes before calling the client. **Why:** resolution involves business decisions (batch vs single, caching, error handling); clients are structural mappers, not orchestrators.
