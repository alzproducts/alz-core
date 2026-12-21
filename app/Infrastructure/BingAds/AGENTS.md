# Bing Ads API Client

- Build new Bing calls on the REST SDK (`microsoft/msads`), also inside `BingAdsTransport`, `BingAdsClientFactory` and `BingAdsCsvTransformer`: PHPArkitect lets only those three use the SOAP SDK (`microsoft/bingads`, end of life January 2027), so it cannot catch a new SOAP call there.
- Spend is in account currency (GBP), not micros.
- The REST SDK does not refresh tokens, so `BingAdsSessionManager` keeps Microsoft's rotated refresh token in `public.bing_ads_connections`; `BING_ADS_REFRESH_TOKEN` only seeds that chain.
