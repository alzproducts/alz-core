# Float money paths outside the QuickBooks sync path

Inventory of float-backed money code, input to the migration to decimal money ([ADR-0022](../adr/0022-decimal-money-value-object.md)), and how to run the VAT replay.

## 4. Float money paths outside the sync path (COR-308 input)

These counts come from keyword greps and are lower bounds. None of these paths changes here.

- **`Money` (float-backed) importers, 57 files:**
  - Catalog Domain: 13
  - Catalog, other layers: 7
  - Inventory/Linnworks: 14
  - Contact submission and checkout recovery: 11
  - Quote conversion: 4
  - Sales: 1
  - Shared validators: 4
  - Dev console: 3
- **`TaxRate` (float percentage) importers, 15 files:**
  - Catalog pricing: 3
  - `Money`: 1
  - Inventory: 3
  - Linnworks purchase orders: 8
- **Arithmetic on unwrapped floats:**
  - Catalog margins: `ProductViewPricing`, `ResolvedVariationPrices`, `ProductPricingUpdatedNotification`.
  - Supplier costs: a float `===` comparison in `CostPriceBySupplierTransformer`.
  - Pricing commands: a VAT round-trip check, `Money::isVatRoundTripSafe` via `PriceCommandsVatRoundTripValidator`.
  - Google Ads: micros to currency, `cost_micros / 1_000_000`, in `GoogleAdsRowTransformer`.
- **Outbound float payloads:**
  - ShopWired price and product clients
  - Linnworks requests
  - Google and Bing conversion uploads
  - Mixpanel DTOs
- **Float holders:**
  - Products and pricing: 25 or more files
  - Price history: 3
  - Linnworks: 26 or more
  - Ad spend: 7
  - Mixpanel: 3
- **Numeric money columns, read back as floats:**
  - ShopWired orders: 22 or more
  - Products and pricing: 17, plus 2 percentages
  - Operations price periods: 3
  - Linnworks: 39 or more, at mixed scales `(10,2)`, `(10,4)` and `(12,4)`
  - Checkout and contact: 2

  Scales across these tables range from `(8,2)` to `(14,6)`.

## Running the VAT replay

`database/reports/vat-replay.sql` is one read-only `SELECT` returning a single `jsonb` of aggregates. A human runs it against prod with a read-only service (credentials from `PGSERVICE` or `~/.pgpass`):

```bash
mkdir -p examples/vat-replay
PGOPTIONS='-c default_transaction_read_only=on -c statement_timeout=120s' PGSERVICE=<prod read-only service> psql -X -v ON_ERROR_STOP=1 -v sql_sha256="$(shasum -a 256 database/reports/vat-replay.sql | cut -c1-64)" -At -f database/reports/vat-replay.sql > examples/vat-replay/vat-replay.json
jq -e -f database/reports/vat-replay-output-check.jq examples/vat-replay/vat-replay.json
```

Or paste the SQL, with `:'sql_sha256'` replaced by the file's sha256 literal, into the Supabase SQL editor for prod and save the single result cell. The editor copies it CSV-escaped, so unwrap it before the `jq` check:

```bash
jq -R 'ltrimstr("\"") | rtrimstr("\"") | gsub("\"\""; "\"") | fromjson' examples/vat-replay/vat-replay.json > examples/vat-replay/vat-replay.unwrapped.json && mv examples/vat-replay/vat-replay.unwrapped.json examples/vat-replay/vat-replay.json
```
