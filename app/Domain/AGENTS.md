# Domain Layer

## Exceptions

- Name domain exceptions for business concepts (insufficient stock, authentication expired, invalid state), never technical details.
- Report a failed external service as `ExternalServiceUnavailableException` with `retryAfter`; add no `RateLimitException` or `HttpTimeoutException`.
- Report an API contract violation as `InvalidApiResponseException`; it is never retried, since it stays broken until the code changes.
- Add no generic wrappers such as `SyncFailedException` or `ApiErrorException`; name the specific business state.

## Assertions vs Exceptions

- `webmozart/assert` is for programming errors and internal contract violations.
- Exceptions are for business rule violations and runtime conditions.
- Domain throws rather than catches; it catches only PHP built-in exceptions (`\InvalidArgumentException`, `\DateMalformedStringException`) to rethrow them as domain exceptions.

## Native Domain Types

- New domain code uses the domain value objects (`IntId`, `Guid`, `Money`, `Sku`, `Gtin`, `Weight`, `Dimensions`, `TaxType`, `TaxRate`, `DateRange`) instead of primitives.
- Existing value objects are not retrofitted unless the task scopes it.
- QuickBooks sync money uses `DecimalMoney`; all other code keeps `Money` until the planned money unification.
- QuickBooks sync arithmetic uses `SupportedVatRate`'s decimal-string `VatMultiplier`, never the float `TaxRate`.

## Money Tax Type

- Customer-facing (VAT-inclusive) amounts use `Money::inclusive()`; trade, cost and net amounts use `Money::exclusive()`.
- Tax amounts themselves and VAT-exempt goods use `Money::zeroRated()`.
- Optional amounts that may be unset use `Money::nonZeroOrNull()`.
