---
paths:
  - "database/migrations/**/*_shopwired_*.php"
  - "database/migrations/**/*_linnworks_*.php"
  - "database/migrations/**/*_quickbooks_*.php"
  - "database/migrations/**/*_reviews_io_*.php"
  - "app/Application/**/UseCases/Sync*UseCase.php"
  - "app/Infrastructure/*/Queries/*.php"
  - "database/agent-read/grants.sql"
---

# Source Sync Storage

- DO store every row and column a sync from an external source can read; filter (by status, kind or date) in our own queries, never in the sync.
- DO store sensitive columns and leave them out of `database/agent-read/grants.sql`: the agent read role never decides what is stored. Canonical: `linnworks.orders` name and email columns.
