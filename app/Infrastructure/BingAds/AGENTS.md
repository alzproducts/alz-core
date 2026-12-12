# Bing Ads API Client

- Both transports take auth from `BingAdsSessionManager`, because the REST SDK does not refresh tokens.
- Microsoft rotates and expires refresh tokens, so `BingAdsSessionManager` stores each rotated one (`public.bing_ads_connections`) and sends `BING_ADS_REFRESH_TOKEN` only to start a chain or, once the env value changes (a re-consent), to restart it.
- Build new Bing calls on the REST SDK (`microsoft/msads`); the SOAP SDK (`microsoft/bingads`) is deprecated, end of life January 2027.
- `microsoft/bingads` has no report manager helpers, so async reporting is manual SOAP in `BingAdsTransport`.
- Spend is in account currency (GBP), not micros.
