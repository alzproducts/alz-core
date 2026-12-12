# Bing Ads API Client

- Both transports take auth from `BingAdsSessionManager`, because the REST SDK does not refresh tokens.
- `BingAdsSessionManager` stores each rotated refresh token in `public.bing_ads_connections`; `BING_ADS_REFRESH_TOKEN` only seeds that chain, and a new env value restarts it.
- Re-consent with `php artisan bingads:connect`: the `bingads/callback` route stores the consented token keyed to the current env value's fingerprint, so a stale env value never overrides it. Its redirect URI is `APP_URL` + `/bingads/callback`, registered on the Bing Ads app in Azure.
- Build new Bing calls on the REST SDK (`microsoft/msads`); the SOAP SDK (`microsoft/bingads`) is deprecated, end of life January 2027.
- `microsoft/bingads` has no report manager helpers, so async reporting is manual SOAP in `BingAdsTransport`.
- Spend is in account currency (GBP), not micros.
