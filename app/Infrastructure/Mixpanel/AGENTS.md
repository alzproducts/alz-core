# Mixpanel API Client

- New endpoint: add a `MixpanelClient` method that calls `$this->transport->request()`; pass `retry: false` for fail-fast calls such as auth checks.
