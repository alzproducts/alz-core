# Bing Ads API Client

- Both transports take auth from `BingAdsSessionManager`, because the REST SDK does not refresh tokens.
- `BingAdsSessionManager` stores each rotated refresh token in `public.bing_ads_connections`; `BING_ADS_REFRESH_TOKEN` only seeds that chain, and a new env value restarts it.
- `bingads:connect` re-consents: its `bingads/callback` route stores the new token keyed to the current env value, so a stale env value never overrides it.
- Build new Bing calls on the REST SDK (`microsoft/msads`); the SOAP SDK (`microsoft/bingads`) is deprecated, end of life January 2027.
- `microsoft/bingads` has no report manager helpers, so async reporting is manual SOAP in `BingAdsTransport`.
- Spend is in account currency (GBP), not micros.
