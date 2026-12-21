# Bing Ads API Client

- Spend is in account currency (GBP), not micros.
- The REST SDK does not refresh tokens, so `BingAdsSessionManager` keeps Microsoft's rotated refresh token in `public.bing_ads_connections`; `BING_ADS_REFRESH_TOKEN` only seeds that chain.
