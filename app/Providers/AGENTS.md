# Providers Layer

- A config value that should be set throws `InvalidConfigurationException` when missing or invalid (`ProviderConfigExceptionRule` checks explicit throws only); never return `null` for it, because that defers the failure to runtime.
- EXCEPTION: HelpScout, Slack, Google Ads and Bing bind a stand-in when a secret in `IntegrationCredentials` is blank outside production, and still throw in production; keep those branches. No other integration gets one.
- Use `RuntimeException` for runtime contract violations and `LogicException` for programming errors (missing middleware).
