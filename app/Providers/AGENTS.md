# Providers Layer

- Every `.env`-backed value a provider resolves throws `InvalidConfigurationException` when missing or invalid; never return `null` for a value that should be set, because that defers the failure to runtime.
- EXCEPTION ([ADR-0015](../../docs/adr/0015-blank-credentials-switch-integrations-off.md)): HelpScout, Slack, Google Ads and Bing bind a stand-in when a secret in `IntegrationCredentials` is blank outside production, and still throw in production; keep those branches. No other integration gets one.
- Use `RuntimeException` for runtime contract violations (RLS context not set) and `LogicException` for programming errors (missing middleware).
