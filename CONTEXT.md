# alz-core

The project glossary: what each term **is**. Values, thresholds, mechanics and the decisions behind them live in the code.

## Language

### System surfaces

**Admin Dashboard**:
The Next.js staff application that consumes alz-core's JWT-protected API.
_Avoid_: staff dashboard, frontend application, internal dashboard; "dashboard" for a widget within it

**Public endpoints**:
The unauthenticated, per-IP rate-limited API routes the storefront calls cross-origin.
_Avoid_: storefront endpoints, public API

### Access

**Service caller**:
A named non-human system that calls alz-core with its own credential, which opens only that system's routes.
_Avoid_: service account, API client, machine user

**Role**:
The single access level an approved **Admin Dashboard** user holds.
_Avoid_: "staff" as a role name (it is a **Role tier**), permission, group

**Role tier**:
A named, explicit set of **Roles** that may call a set of API routes: the **Staff tier** or the **Admin-area tier**.
_Avoid_: role hierarchy, "manager and up" (tiers are explicit sets, not a ranking)

**Admin-only field**:
A custom field whose values and definition only the **Admin-area tier** may see or write.
_Avoid_: "admin" meaning the `admin` **Role** alone — managers see admin-only fields too

**Agent database login**:
The dedicated production database login agents use for read-only SQL; it can read only the **Read allowlist**.
_Avoid_: "role" alone (that is the Admin Dashboard **Role**), read replica, service account

**Read allowlist**:
The committed list of tables and columns the **Agent database login** may read; anything not on it, including anything added later, stays unreadable.
_Avoid_: whitelist, column blacklist, exclusion list

### Catalog & ShopWired sync

**ShopWired custom_label_N**:
One of ShopWired's single-select string custom fields on products, each written by exactly one **drift sync**.
_Avoid_: treating these as value-list fields — the confusion once produced a silent-write bug; "label" for both the field and the value written to it (say "the `custom_label_1` field" vs "the label value")

**Margin tier**:
The mutually exclusive margin label a product carries on `custom_label_1`.

**Margin midpoint**:
The midpoint of a product's **net margin (single unit)** range, compared against the margin-tier thresholds.

**Credit tier**:
The credit-popularity label a product carries on `custom_label_0`; a product with no credit sales in the latest snapshot has none.

**Best Sellers label**:
The label on `custom_label_4` marking the most popular products.

**Drift**:
A product whose synced label or filter value differs from what the owning sync would compute now.

**Drift sync**:
A scheduled sync that detects **drift** with one SQL query and corrects it with one update job per drifted product.

**On sale**:
A single SKU whose sale price is above zero and below its price, where a variation with no price or sale price of its own inherits its product's.
_Avoid_: reading the product-level `is_on_sale` as "anything on sale" — it covers the master SKU only.

**Has any sale**:
A product whose master SKU or any of its variation SKUs is **on sale** (`has_any_sale`).

**Variation SKU**:
The identifier that tracks a ShopWired variation over time, since its numeric variation ID may change when ShopWired regenerates the product's options (unconfirmed with ShopWired).
_Avoid_: keying long-lived records on the variation ID

**Raw payment method**:
The exact processor string ShopWired gives an order, stored only when alz-core recognises it; any other value is rejected at ingest.
_Avoid_: "payment method" alone — it means the grouped **Payment method**

**Payment method**:
The business grouping of a **Raw payment method**.

**Payment type**:
Whether an order came in through the storefront checkout or was entered without it, however the customer later pays.
_Avoid_: "payment method", which is the grouped **Payment method**; "credit", which is how an account customer pays, not how the order came in.

**Major edit**:
A ShopWired order edit that creates a new order with a new `external_id` and the same **reference**, cancelling the original.

**Linnworks order relation**:
A Linnworks record pairing a parent order with a child order under a link type (merge, split, resend, exchange or any other type).
_Avoid_: "linked order", which is a **ShopWired order link**, not a relation between two Linnworks orders.

**Resend or exchange row**:
A Linnworks return record, typed resend or exchange, that names the new order it created.
_Avoid_: "return" alone, which covers plain returns that create no order.

**ShopWired order link**:
The pairing of a surviving ShopWired order with a **related Linnworks order**, labelled with how they relate and its relation depth from the order the sale created.
_Avoid_: "source order", which suggests the original order a **major edit** cancelled.

**Related Linnworks order**:
A Linnworks order reached from a ShopWired order by reference, **Linnworks order relations**, **resend or exchange rows** or non-deleted return records of an unknown type, not proven to hold any of that order's lines.
_Avoid_: "the order's Linnworks orders" or "orders holding its items", which claim line ownership the link does not prove.

**Candidate Linnworks order**:
A **related Linnworks order** linked in a way that may hold the ShopWired order's despatched lines; only its lines matching the ShopWired order's lines count.
_Avoid_: "fulfilling Linnworks order", which claims the order despatched the sale; "linked order" alone, which hides whether merged-away, resend or exchange orders count.

**Actioned refund**:
A refund Linnworks records as completed: money returned to the customer.
_Avoid_: bare "refund", which can also mean a ShopWired order-level refund or a pending Linnworks refund.

### Pricing & margin

**Absorbed delivery estimate**:
Our estimated carrier cost for an order the customer paid no shipping on.
_Avoid_: "delivery cost", which suggests an actual carrier charge; "shipping cost" or "shipping total", which is what the customer was charged.

**Net margin (single unit)**:
Worst-case gross margin % when a single unit absorbs the full free-delivery shipping cost.
_Avoid_: `profit_margin`, which excludes shipping.

**Despatch cost**:
The stock unit cost Linnworks recorded when it despatched an order line; a composite parent's comes from its child lines.
_Avoid_: "unit cost" for the Linnworks `unit_cost` column, which is zero on almost every line.

**Default supplier cost**:
The VAT-exclusive purchase price of a stock item's default Linnworks supplier, counted only when above zero and in GBP.
_Avoid_: the stock item's own `purchase_price`, which is not the supplier's current price; "cost price" alone, which `catalog.products_view` also uses for a zero price.

**Substitute line**:
A Linnworks order line despatched in place of a different ordered SKU, such as another colour or a replacement product.

### Local data

**Seed slice**:
A domain-bounded group of tables the synthetic local seed generates together, consistent across their joins: the **products slice** and the **orders slice**.
_Avoid_: "seed tier", which suggests a size setting rather than a domain boundary.

**Edge-case order**:
An **orders slice** order with fixed values, independent of the **seed profile**, that exercises one QuickBooks sync rule.
_Avoid_: "test order", which suggests a Pest-only factory row.

**Fixture SKU**:
A SKU in the fixed pool the **orders slice** draws its order lines from, each with a QBO sandbox Item.

**Seed profile**:
The aggregate-only description of production's shape (never rows, names or references) that a **seed slice** is generated from.
_Avoid_: "prod snapshot", "prod export", which imply copied rows.

**Stand-in**:
The class an integration binds in place of its real client when a secret credential is blank outside production; it logs one line per call and does nothing else.
_Avoid_: "fake", "mock", which name test doubles; a stand-in runs in the app.

**Supabase baseline**:
The production-matched database every environment outside production migrates on.
_Avoid_: "Supabase stack", which names the full Supabase CLI stack in local development.

**Supabase look-alike**:
An object a migration creates in a non-Supabase database to imitate one Supabase owns.
_Avoid_: "stand-in", which names the class an integration binds when its secret is blank.

**Vendor fake**:
An HTTP service inside a verify run that answers in place of a vendor's API.
_Avoid_: "stand-in", which runs in the app; "mock", which names a Pest test double.

**Response parity**:
A PR's head and its merge base answering the same GET requests identically, on the same seed, setup and persona, in every field the criterion does not name as ignored.
_Avoid_: "matches the capture", which names a reference the PR's author made.

### Conversions & call tracking

**Qualified Lead** (`lead_received`):
A staff action marking a contact submission as a genuine sales lead, uploaded to every eligible ad platform.
_Avoid_: **Quote Issued** (`quote_issued`), which carries a monetary value and a staff-supplied timestamp.

**Ad platform adapter**:
The single seam (`AdPlatformConversionAdapterInterface`) one ad platform's conversion uploads go through.

**Attribution window**:
The single duration governing both visit deduplication and call-to-visit merging.
_Avoid_: "merge window", "dedup window" (both are facets of the one attribution window)

**Call-attributed conversion**:
An offline conversion whose click ID comes from a call-tracking visit rather than a contact submission.

**Collision**:
More than one visit for the same tracking number within the **attribution window**; the row is excluded, never best-guessed.

**Contact submission action**:
One side effect owed for a contact submission, tracked as a row holding everything needed to perform it again.
_Avoid_: "job" (the queued job is only a delivery attempt; the action is the obligation)

**Action claim**:
A worker's time-limited hold on a **contact submission action**; only the claim holder may complete or fail it.
_Avoid_: "processing" for an action that is waiting out a retry delay

**Retry-due action**:
A **contact submission action** returned to `pending` after a transient failure, with the time its next attempt is due.

**Stale action sweep**:
The scheduled recovery that re-dispatches each **contact submission action** whose **action claim** expired or that is overdue in `pending`.

### Checkout

**Basket snapshot**:
A server-side capture of a customer's checkout intent, taken on checkout-link click, to recover what ShopWired drops from the order.

**Basket recovery match**:
A best-effort match between a **basket snapshot** and a ShopWired order; no shared key exists.
_Avoid_: treating a match as deterministic — ambiguous matches are flagged for human review.

### QuickBooks Online

**QBO connection**:
alz-core's consented, revocable access to one QuickBooks Online company, held per **QBO environment**.
_Avoid_: QBO integration (the connection is auth only, not any sync built on it)

**QBO environment**:
The Intuit company alz-core reaches: a sandbox test company, the only one non-production may reach, or the real one.

**Order sync**:
The obligation to post one ShopWired order **reference** to one QBO company exactly once, tracked as one row.
_Avoid_: sync job, sync run (a run is one trigger that processes many order syncs)

**Sync outcome**:
What one trigger did for one **reference**.
_Avoid_: status (the row's stored state; some outcomes, `skipped` among them, are never stored)

**Sync run**:
One accepted trigger and every chunk job it dispatches, recorded with the **sync outcome** counts of its **references**; a retry is a forced run by reference, not a trigger of its own.
_Avoid_: batch (a QBO batch call is one chunk's create request), retry run

**Catch-up run**:
The scheduled **sync run** over recent live orders that have no settled **order sync**.
_Avoid_: nightly sync, auto-retry

**Retry mark**:
A time-limited mark on a failed **order sync** that a forced retry is queued for, hiding it from the failed list.
_Avoid_: retrying status (the row's status stays `failed`)

**Changed after sync**:
A warning on a posted **order sync** whose reference now has a different live ShopWired `external_id`.

**Backfill floor date**:
The earliest ShopWired order date the order sync accepts.

**Run labels**:
The DocNumber prefix and customer-name suffix that keep one verify run's sandbox documents apart from another's.

**Mapping key**:
A semantic name the document builder emits that a company-scoped mapping row resolves to a QBO ref.
_Avoid_: calling a mapping key a QBO ID (committed text never holds one)

**Resolved mapping key**:
A **mapping key** whose row holds a QBO ref for the connected company's realm.
_Avoid_: treating "mapped" and "resolved" as different states

**Mapping candidate**:
An active entity of a **mapping key**'s QBO entity type in the connected company, read live; a key resolves only to one of its candidates.
_Avoid_: offering an inactive entity as a candidate

## Relationships

- A product belongs in the ShopWired sale category exactly when it **has any sale**
- A merged Linnworks order links to every ShopWired order whose original orders it merged; both halves of a split link to the same ShopWired order
- A ShopWired order line takes the quantity-weighted **despatch cost** of its matched lines across all its **candidate Linnworks orders**; a **substitute line** matches no ShopWired line
- Each **seed slice** is generated from exactly one **seed profile**; a slice's tables are seeded together or not at all
- A database on the **Supabase baseline** already holds every Supabase-owned object, so no migration needs a **Supabase look-alike**
- A tracking number is shown to at most one visitor within the **attribution window**
- A contact submission has at most one **contact submission action** per action type (and per ad platform for conversions)
- A **contact submission action** has at most one **action claim** at a time; a re-dispatched job that finds it claimed or terminal does nothing
- The attempt limit belongs to the **contact submission action**, not to any single queued job
- A **basket snapshot** is the latest write per IP within its scope window; recovery is flagged per field
- A ShopWired order **reference** has at most one **order sync** per QBO company
- A **catch-up run** waits out an unfinished earlier **catch-up run**, but runs alongside staff runs
- An **order sync** records at most one posted document (an unrecorded post can repeat)
- One trigger yields exactly one **sync outcome** per **reference** it was asked about, an unknown reference included
