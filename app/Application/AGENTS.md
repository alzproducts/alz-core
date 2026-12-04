# Application Layer

- `Services/` holds caching decorators and stateful business logic; a UseCase stays thin and orchestrates Services.
- Put interfaces in `Application/Contracts/{Integration}/` when an integration has two or more; a single one stays flat in `Application/Contracts/`.
- Log business events only (workflow milestones, coordination), never technical details.

## Exception Handling

Default is not to catch: Infrastructure has already logged the technical detail and Presentation decides the response, so a catch only duplicates logging. Catch only to:

- Process a batch: catch per item, continue, and return a success/failure summary.
- Coordinate a transaction: catch the specific exceptions, roll back and clean up per exception type, then rethrow.
- Add context: catch an infrastructure exception and throw a more specific business exception.

Never catch just to log.

## Reference

`Shopwired/PricingUpdate/` is the reference for multi-phase batch orchestration: phase-scoped results merged by `PriceUpdateResult::fromPhases()`, and single-item validation extracted with a union return type sorted by `match(true)` on `instanceof`.
