# alz-core

The backend for ALZ — a Laravel/Octane service that syncs catalog, orders, and operational data between ShopWired (storefront), Linnworks (inventory + warehouse), and various marketing/analytics vendors. Clean Architecture: Presentation → Infrastructure → Application → Domain (outer-to-inner; dependencies point inward).

This file is a project glossary, not a how-to. Definitions describe what something **is**, not how it's implemented. For architecture, see [`docs/architecture-overview.md`](docs/architecture-overview.md). For decisions, see [`docs/adr/`](docs/adr/).

## Language

### System surfaces

**Admin Dashboard**:
The Next.js staff application that consumes alz-core's JWT-protected API.
_Avoid_: staff dashboard, frontend application, internal dashboard

**Public endpoints**:
The unauthenticated, per-IP rate-limited API routes called cross-origin from the storefront (contact form, checkout snapshot, display number).
_Avoid_: storefront endpoints, public API

### Access

**Service caller**:
A named non-human system that calls alz-core with its own credential, which opens only that system's routes.
_Avoid_: service account, API client, machine user

**Role**:
The single access level an approved **Admin Dashboard** user holds: `guest`, `standard`, `manager` or `admin`.
_Avoid_: "staff" as a role name (it is a **Role tier**), permission, group

**Role tier**:
A named set of **Roles** that may call a set of API routes: the **Staff tier** (`standard`, `manager`, `admin`) or the **Admin-area tier** (`manager`, `admin`). `guest` belongs to no tier.
_Avoid_: role hierarchy, "manager and up" (tiers are explicit sets, not a ranking)

**Admin-only field**:
A custom field whose values and definition only the **Admin-area tier** may see or write.
_Avoid_: "admin" meaning the `admin` **Role** alone — managers see admin-only fields too

**Agent database login**:
The dedicated production database login agents use for read-only SQL; it can read only the **Read allowlist**.
_Avoid_: "role" alone (that is the Admin Dashboard **Role**), read replica, service account

**Read allowlist**:
The committed list of tables and columns the **Agent database login** may read; anything not on it, including any table or column added later, stays unreadable.
_Avoid_: whitelist, column blacklist, exclusion list

### Catalog & ShopWired sync

**Margin tier**:
One of four mutually-exclusive labels (`1 - Low margin`, `2 - Standard margin`, `3 - High margin`, `4 - Unknown margin`) assigned to a ShopWired product on `custom_label_1`.

**Margin midpoint**:
The value `(net_margin_single_unit_min + net_margin_single_unit_max) / 2` compared against margin-tier thresholds. Smooths single-outlier variations without computing a true per-variation average.

**ShopWired custom_label_N**:
ShopWired's `custom_label_N` series of single-select string custom fields on products. Three known owners in this codebase: `custom_label_0` → Credit tier, `custom_label_1` → Margin tier, `custom_label_4` → Best Sellers. Design intent: each field is written by exactly one **drift sync** (see **Drift** below for why).
_Avoid_: treating these as value-list/array fields. Despite the "label" naming, they are single-select strings — the confusion previously produced a silent-write bug.

**Drift**:
The state when a product's current synced attribute — a `custom_label_N` value or a filter value set — differs from the value the owning sync would compute now. Detected by a single SQL query per sync and resolved by dispatching per-product update jobs.

**Drift sync**:
A scheduled sync that detects **drift** with one SQL query and corrects it by dispatching one update job per drifted product. Eight exist: three label syncs (credit tier, margin tier, Best Sellers) and five filter syncs (VAT relief, rating, offers, shipping offers, shipping options).

**Credit tier**:
One of three labels (`Credit - Tier 1` … `Credit - Tier 3`) assigned to a ShopWired product on `custom_label_0` from the credit product popularity snapshot. A product with no credit sales in the latest snapshot has no tier — its field is cleared.

**Best Sellers label**:
The string `"Best Sellers"` written to `custom_label_4` for products with `popularity_rank <= 2`.

**Product search**:
The free-text `search` filter on the products list API. Matches whole words of the product **title** with English stemming ("lamp" finds "lamps"); results order by relevance unless the caller requests an explicit sort.
_Avoid_: expecting substring or prefix behaviour — "lam" does not find "lamp". SKU lookup is the separate exact-match `sku` filter, not product search.

**Read-your-writes**:
A read that reflects every local commit made before it began, by any write path; an edit sent to ShopWired counts only once its webhook commits locally.
_Avoid_: "real-time", "fresh within N seconds" (a lag bound is a weaker guarantee)

**Raw payment method**:
The exact processor string ShopWired gives an order (`PayPal`, `Opayo Hosted`, `ShopWired Payments`, `Offline`, …), stored only when it is one of the values alz-core recognises; an order with any other value is rejected at ingest and never stored.
_Avoid_: "payment method" alone — it means the grouped **Payment method**

**Payment method**:
The business grouping of a **Raw payment method** (`card`, `paypal`, `credit`, `admin`, `unknown`), which merges Opayo, Sagepay and ShopWired Payments into `card`; `unknown` covers `Offline`.

**Payment type**:
Whether an order came in through the storefront checkout or was entered without it, however the customer later pays.
_Avoid_: "payment method", which is the grouped **Payment method**; "credit", which is how an account customer pays, not how the order came in.

**Major edit**:
A ShopWired order edit that creates a new order with a new `external_id` and the same **reference**, cancelling the original.

**Linnworks order relation**:
A Linnworks record pairing a parent order with a child order under a link type, of any type: `ORDER MERGE` (parent is the merged order), `SPLIT`, `Order item resend`, `Order item exchange` (parent is the original order in the last three), or a type none of these names.
_Avoid_: "linked order", which is a **ShopWired order link**, not a relation between two Linnworks orders.

**Resend or exchange row**:
A Linnworks return record, typed resend or exchange, that names the new order the resend or exchange created.
_Avoid_: "return" alone, which covers plain returns that create no order.

**ShopWired order link**:
The pairing of a surviving ShopWired order with a **related Linnworks order**, labelled with how they relate (`direct`, `split`, `merge_source`, `merged`, `resend`, `exchange`, or `unclassified` when Linnworks' records give no class or conflicting ones) and its relation depth from the order the sale created.
_Avoid_: "source order", which suggests the original order a **major edit** cancelled.

**Related Linnworks order**:
A Linnworks order reached from a ShopWired order by reference, through **Linnworks order relations**, or through **resend or exchange rows** and non-deleted return records of an unknown type, not proven to hold any of that ShopWired order's lines.
_Avoid_: "the order's Linnworks orders" or "orders holding its items", which claim line ownership the link does not prove.

**Actioned refund**:
A refund Linnworks records as completed: money returned to the customer.
_Avoid_: bare "refund", which can also mean a ShopWired order-level refund or a pending Linnworks refund.

### Pricing & margin

**Absorbed delivery estimate**:
Our estimated carrier cost for an order the customer paid no shipping on.
_Avoid_: "delivery cost", which suggests an actual carrier charge; "shipping cost" or "shipping total", which is what the customer was charged.

**Net margin (single unit)**:
Worst-case gross margin % when a single unit of a product absorbs the full free-delivery shipping cost. Distinct from `profit_margin`, which excludes shipping. Sourced from `catalog.products_view.net_margin_single_unit_min/max`.

**Effective price**:
The price a customer actually pays — `sale_price` when `is_on_sale`, otherwise `price`. Its VAT-stripped sibling `effective_price_net` is what the view uses for margin computations.

**On sale**:
A single SKU whose sale price is above zero and below its price, where a variation with no price or sale price of its own inherits its product's.
_Avoid_: reading the product-level `is_on_sale` as "anything on sale" — it covers the master SKU only.

**Has any sale**:
A product whose master SKU or any of its variation SKUs is **on sale** (`has_any_sale`).

**Candidate Linnworks order**:
A **related Linnworks order** linked as `direct`, `split` or `merged`, which may hold the ShopWired order's despatched lines; only its lines that match the ShopWired order's lines count.
_Avoid_: "fulfilling Linnworks order", which claims the order despatched the sale; "linked order" alone, which hides whether merged-away, resend or exchange orders count.

**Despatch cost**:
The stock unit cost Linnworks recorded when it despatched an order line (`despatch_stock_unit_cost`); a composite parent's comes from its child lines.
_Avoid_: "unit cost" for the Linnworks `unit_cost` column, which is zero on almost every line.

**Default supplier cost**:
The VAT-exclusive purchase price of a stock item's default Linnworks supplier, counted only when above zero and in GBP.
_Avoid_: the stock item's own `purchase_price`, which is not the supplier's current price; "cost price" alone, which `catalog.products_view` also uses for a zero price.

**Substitute line**:
A Linnworks order line despatched in place of a different ordered SKU, such as another colour or a replacement product.

### Local data

**Seed slice**:
A domain-bounded group of tables the synthetic local seed generates together, consistent across their SKU and ID joins: the **products slice** and the **orders slice**.
_Avoid_: "seed tier", which suggests a size setting rather than a domain boundary.

**Edge-case order**:
An **orders slice** order with a fixed synthetic reference and fixed values, independent of the **seed profile**, that exercises one QuickBooks sync rule; the slice's other orders are bulk orders drawn from the profile.
_Avoid_: "test order", which suggests a Pest-only factory row.

**Fixture SKU**:
A SKU in the fixed pool the **orders slice** draws its order lines from, each with a QBO sandbox Item.

**Seed profile**:
The aggregate-only description of production's shape (counts, distributions and, where a slice needs them, value tuples such as order-line prices; never rows, names or references) that a **seed slice** is generated from.
_Avoid_: "prod snapshot", "prod export", which imply copied rows.

**Stand-in**:
The class an integration binds in place of its real client when one of its secret credentials is blank outside production; it logs one line per call and does nothing else (HelpScout contact writes, Slack, Google Ads and Bing conversions; ADR-0015).
_Avoid_: "fake", "mock", which name test doubles; a stand-in runs in the app.

**Supabase baseline**:
The database every environment outside production migrates on: hosted Supabase's own Postgres and Auth images, plus Realtime's tenant migrations, at the hosted project's versions, so roles and privileges match production. The one exception is a dependent's verify run that supplies its own Supabase (ADR-0016).
_Avoid_: "Supabase stack", which names the full Supabase CLI stack in local development.

**Supabase look-alike**:
An object a migration creates in a non-Supabase database to imitate one Supabase owns (an `auth` table, type or function, a `realtime` schema object such as `realtime.messages` or `realtime.send`, or a Supabase role).
_Avoid_: "stand-in", which names the integration class of ADR-0015.

**Vendor fake**:
An HTTP service inside a verify run that answers in place of a vendor's API, so a journey that writes to that vendor finishes without reaching it.
_Avoid_: "stand-in", which runs in the app (ADR-0015); "mock", which names a Pest test double.

**Response parity**:
A PR's head and its merge base answering the same GET requests identically, on the same seed, setup and persona, in every field the criterion does not name as ignored.
_Avoid_: "matches the capture", which names a reference the PR's author made.

## Relationships

- A **drift query** computes a target **margin tier** per eligible product and returns only those whose current label differs from the target
- The design intent is for each **ShopWired custom_label_N** to be written by exactly one sync feature; multi-writer co-ownership creates clobbering risk because these are single-select string fields, not value-lists
- The **margin midpoint** is derived from the **net margin (single unit)** min/max columns in `catalog.products_view`
- A product belongs in the ShopWired sale category exactly when it **has any sale**
- A merged Linnworks order links to every ShopWired order whose original orders it merged; both halves of a split link to the same ShopWired order
- A ShopWired order line takes the quantity-weighted **despatch cost** of its matched lines across all its **candidate Linnworks orders**; a **substitute line** matches no ShopWired line
- Each **seed slice** is generated from exactly one **seed profile**; a slice's tables are seeded together or not at all
- A database on the **Supabase baseline** already holds every Supabase-owned object, so no migration needs a **Supabase look-alike**
- A **tracking number** belongs to exactly one **number pool**
- A **tracking number** is shown to at most one visitor within the **attribution window**
- A **call-attributed conversion** carries a **click ID** resolved from the visit record, not from a contact submission
- A **collision** means attribution is ambiguous — the row is excluded, not best-guessed

## Example dialogue

> **Dev:** "If we change a product's price, does its **margin tier** update right away?"
> **Domain expert:** "No. The **margin tier** is recomputed by the daily **drift query** at 04:45. The **effective price** change is reflected in `products_view.net_margin_single_unit_min/max` within about a minute, at the materialized view's next refresh, but the **drift query** only fires on the schedule — so `custom_label_1` lags by up to 24h."

> **Dev:** "Can two syncs write to the same **ShopWired custom_label_N**?"
> **Domain expert:** "By design no — we want each `custom_label_N` written by exactly one sync. We learned the hard way that these are single-select string fields; if two syncs wrote to the same field they'd clobber each other on every cycle."

### Offline conversion tracking

**Offline conversion**:
An event reported back to an ad platform (Google Ads, Bing Ads) indicating that a user who clicked an ad later performed a valuable action (qualified lead, quote issued). Uploaded via platform-specific APIs using the click ID captured at landing time. Google's upload API (`ConversionUploadService`) is in transitional mode: closed to new adopters since June 2026 in favour of the Data Manager API, while our developer token remains a grandfathered existing adopter (uploads during the Dec 2025–Jun 2026 qualifying window; confirmed 2026-08) with no announced end date.

**Click ID**:
A platform-specific identifier appended to the landing URL when a user clicks a paid ad. `gclid` (Google), `msclkid` (Bing/Microsoft), `fbclid` (Facebook). Stored on the contact submission at form-submit time. A submission may carry click IDs from multiple platforms.

**Qualified Lead** (conversion type: `lead_received`):
A staff-initiated action marking a contact submission as a genuine sales lead. Triggers async upload of the conversion to every _eligible_ ad platform — one whose **ad platform adapter** supports this conversion type and has a click ID on that submission. Distinct from **Quote Issued** (`quote_issued`), which carries a monetary value and staff-supplied timestamp, and which no Bing adapter supports (an msclkid-only submission issues zero quote uploads).

**Conversion goal name** (Bing-specific):
The exact string name of an `OfflineConversionGoal` configured in the Bing Ads UI. Must match `ConversionName` in the upload payload case-sensitively. A mismatch causes silent drop — no error returned.
_Avoid_: confusing with Google's numeric **conversion action ID**, which serves the same purpose but is an integer, not a string.

**Ad platform**:
One of the advertising networks that receives offline conversion uploads (`Google`, `Bing`). Each platform tracks its upload status independently per submission — a submission can succeed on Google and fail on Bing.

**Ad platform adapter**:
The single seam (`AdPlatformConversionAdapterInterface`) the upload pipeline goes through for a given **ad platform**. Each adapter declares which conversion types it `supports` (Bing accepts only `lead_received`), reads its own **click ID** out of the shared attribution, and validates + performs the upload. Fan-out resolves the _eligible_ adapters per conversion (supports type AND click ID present) instead of branching on platform name — so adding a platform is one new adapter, not edits across every use case and job.

### Call tracking

**Tracking number**:
A Twilio phone number from a rotating pool, shown to eligible visitors (valid click ID + marketing consent) on the Contact Us page. Links the visitor's ad click to a subsequent phone call via the number they dialled.
_Avoid_: "dynamic number", "virtual number"

**Number pool**:
The set of active Twilio tracking numbers available for rotation. Sequential assignment, modulo pool size. A number is never assigned to two different visitors within the **attribution window**.

**Attribution window**:
A single configurable duration (default: 6 hours) governing both visit deduplication (same click ID gets same number back) and call-to-visit merging (calls attributed to visits within this window). Unified to reduce operational complexity.
_Avoid_: "merge window", "dedup window" (these are both facets of the single attribution window)

**Call-attributed conversion**:
An offline conversion where the click ID originates from a `call_tracking_visits` record (via phone call) rather than a `contact_submissions` record (via web form). Submitted to ad platforms through the same upload infrastructure but via an independent use case path.

**Collision**:
The error state where >1 visit exists for the same tracking number within the attribution window. Should be architecturally impossible at current volume (pool size guarantees ~5 day reuse). If detected: Sentry alert, row excluded from dashboard (junk data, not actionable).

### Contact submission actions

**Contact submission action**:
One side effect owed for a contact submission (a HelpScout conversation, or a **Qualified Lead** / **Quote Issued** upload per **ad platform**), tracked as a row that holds everything needed to perform it again.
_Avoid_: "job" (the queued job is only a delivery attempt; the action is the obligation)

**Action claim**:
A worker's time-limited hold on a **contact submission action** (status `processing`); only the claim holder may complete or fail it.
_Avoid_: "processing" for an action that is waiting out a retry delay

**Retry-due action**:
A **contact submission action** returned to `pending` after a transient failure, with the time its next attempt is due.

**Stale action sweep**:
The scheduled recovery that re-dispatches each **contact submission action** whose **action claim** expired, or that is overdue in `pending`, through its own type's pipeline.

## Relationships (contact submission actions)

- A contact submission has at most one **contact submission action** per action type (and per **ad platform** for conversions)
- A **contact submission action** has at most one **action claim** at a time; a re-dispatched job that finds it claimed or terminal does nothing
- The attempt limit belongs to the **contact submission action**, not to any single queued job

### Checkout & basket recovery

**Basket snapshot**:
A server-side capture of a customer's checkout intent (nominated delivery date, gift note, VAT-relief form submission) fired by JavaScript on checkout-link click. Stored in `checkout.basket_snapshots`. Workaround for ShopWired's Safari bug that drops `basket_comments` from the order payload.

**Basket recovery match**:
A probabilistic match between a **basket snapshot** and a ShopWired order, keyed on IP address (exact) + order total (exact) + a short time window (order placed within 30 minutes after the snapshot). No shared key exists between the two systems; this is the best-effort heuristic.
_Avoid_: treating a match as deterministic — multiple orders from the same IP/total within the window produce a `multiple_orders_placed_within_timeframe` flag for human review.

## Relationships (checkout)

- A **basket snapshot** captures the customer's FINAL pre-checkout intent per IP (latest write wins, one snapshot per IP within the scope window)
- A **basket recovery match** flags per-field recovery needs: "snapshot captured X AND no matched order carries X" for delivery date, gift note, and VAT relief independently
- The **basket recovery match** reuses `shopwired.orders_deduplicated` for order dedup (one row per reference), extracting the IP downstream

### QuickBooks Online

**QBO connection**:
alz-core's consented, revocable access to one QuickBooks Online company, held per **QBO environment**.
_Avoid_: QBO integration (the connection is auth only, not any sync built on it)

**QBO environment**:
`sandbox` (an Intuit test company, the only one non-production alz-core may reach) or `production` (the real company).

**Order sync**:
The obligation to post one ShopWired order **reference** to one QBO company exactly once, as an invoice or a sales receipt, tracked as one row.
_Avoid_: sync job, sync run (a run is one trigger that processes many order syncs)

**Sync outcome**:
What one trigger did for one **reference**: `synced`, `already_synced`, `skipped`, `failed` or `not_attempted`.
_Avoid_: status (the row's stored state; `already_synced`, `skipped` and `not_attempted` are outcomes only)

**Sync run**:
One accepted trigger (a range, a set of references, or a scheduled catch-up) and every chunk job it dispatches, recorded with the **sync outcome** counts of its **references**; a retry is a forced run by reference, not a trigger of its own.
_Avoid_: batch (a QBO batch call is one chunk's create request), retry run

**Retry mark**:
A time-limited mark on a failed **order sync** that a forced retry is queued for, hiding it from the failed list until the retry ends or the mark expires.
_Avoid_: retrying status (the row's status stays `failed`)

**Changed after sync**:
A warning on a posted **order sync** whose reference now has a different live ShopWired `external_id`.

**Mapping key**:
A semantic name the document builder emits (a tax treatment, payment route, fixed ref or custom field) that a company-scoped mapping row resolves to a QBO ref: an entity ID, or a definition ID for the two custom-field keys.
_Avoid_: calling a mapping key a QBO ID (committed text never holds one)

**Resolved mapping key**:
A **mapping key** whose row holds a QBO ref for the connected company's realm; a null ref or another realm's ref leaves it unresolved.
_Avoid_: treating "mapped" and "resolved" as different states

**Mapping candidate**:
An active entity of a **mapping key**'s QBO entity type in the connected company, read live from QBO; a key can be resolved only to one of its candidates.
_Avoid_: offering an inactive entity as a candidate

**Backfill floor date**:
The earliest ShopWired order date the sync accepts: a date-range sync may not start before it, a sync by **reference** rejects any reference whose order was placed before it, and each chunk checks it again as it runs, recording an order placed before it as a failed **order sync** with reason `before_floor_date` instead of posting it. A failed **order sync** already holding `outcome_unknown` keeps that reason, with a message naming the floor refusal, as a marker to check QuickBooks by hand that no request can retry.

**Run labels**:
The DocNumber prefix (`quickbooks.doc_number_prefix`) and customer-name suffix (`quickbooks.customer_name_suffix`) that keep one verify run's sandbox documents apart from another's; blank by default.

**Catch-up run**:
The hourly sync run, with trigger `schedule`, over every live order placed between 48 hours and one hour ago (never earlier than the **backfill floor date**) that has no `synced` or `failed` **order sync**, bar an `item_missing` failure.
_Avoid_: nightly sync, auto-retry (the only failed **order sync** a catch-up run retries is an `item_missing` one)

## Relationships (QuickBooks order sync)

- A ShopWired order **reference** has at most one **order sync** per QBO company
- A **catch-up run** waits out an unfinished earlier **catch-up run**, but runs alongside staff runs
- An **order sync** records at most one posted document (an unrecorded post can repeat: ADR-0019)
- One trigger yields exactly one **sync outcome** per **reference** it was asked about (an unknown reference has no **order sync** but still gets one)

## Flagged ambiguities

- "label" can mean (1) a **ShopWired custom_label_N** field, or (2) the **string value** written to it. Disambiguate in conversation by saying "the `custom_label_1` field" vs "the `1 - Low margin` label value".
- "processing" meant both "a worker holds this action" and "waiting out a retry delay" — resolved (COR-235): `processing` is only an **action claim**; a waiting action is a **retry-due action** in `pending`.
- "skipped" is a **sync outcome**, never a stored **order sync** status: a `failed` row passed over without `force_retry` yields `skipped` (`previously_failed`) but stays `failed`, and a cancelled order gets `skipped` with no row written.
- "dashboard" was used for both the **Admin Dashboard** application and individual widget APIs — resolved: **Admin Dashboard** names the application; widgets are features within it.
- "stand-in" was used for both the ADR-0015 integration class and objects migrations create to imitate Supabase's — resolved (COR-291): **Stand-in** keeps the ADR-0015 meaning; the migration objects are **Supabase look-alikes**.
