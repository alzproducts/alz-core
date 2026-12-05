---
paths:
  - "app/Infrastructure/**/*ClientFactory.php"
---

# Infrastructure — Client Factory Rules

- DO throw `App\Domain\Exceptions\InvalidConfigurationException($envVar)` for a required config value that is missing, empty or wrong-typed. **Why:** config gaps are bootstrap-time mistakes; the domain exception groups them for monitoring.
- DO validate config in the factory and pass a typed config VO to the transport; the transport never reads config.

Canonical: `LinnworksClientFactory`.
