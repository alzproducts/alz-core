# Bing Ads API Client

- Build new Bing calls on the REST SDK (`microsoft/msads`), in `BingAdsTransport`, `BingAdsClientFactory` and `BingAdsCsvTransformer` too: PHPArkitect exempts those three from its ban on the SOAP SDK (`microsoft/bingads`, end of life January 2027).
- Spend is in account currency (GBP), not micros.
- The REST SDK does not refresh tokens, so `BingAdsSessionManager` keeps Microsoft's rotated refresh token in `public.bing_ads_connections`; `BING_ADS_REFRESH_TOKEN` only seeds that chain.
