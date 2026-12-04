# Providers Layer

- Every `.env`-backed value a provider resolves throws `InvalidConfigurationException` when missing or invalid; never return `null` for a value that should be set, because that defers the failure to runtime.
- EXCEPTION ([ADR-0015](../../docs/adr/0015-blank-credentials-switch-integrations-off.md)): an integration that reads `IntegrationCredentials` binds a stand-in when its secret is blank outside production, and still throws in production. Add no new stand-in without that ADR's approval.
- Use `RuntimeException` for runtime contract violations (RLS context not set) and `LogicException` for programming errors (missing middleware).
